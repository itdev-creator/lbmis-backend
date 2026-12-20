<?php

use App\Enums\MachineCategory;
use App\Enums\TaskKind;
use App\Enums\TaskOwner;
use App\Enums\TaskStatus;
use App\Models\Machine;
use App\Models\Opening;
use App\Models\OpeningTask;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Openings\OpeningException;
use App\Services\Openings\OpeningWorkflow;
use App\Services\Openings\TaskPermissions;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Opening')] class extends Component {
    use WithFileUploads;

    public Opening $opening;

    // The task a modal is open for, and what the modal does: complete | submit | audit | approve
    public ?int $taskId = null;
    public string $mode = 'complete';
    public string $notes = '';
    public string $reference = '';
    public string $reason = '';
    public string $auditResult = 'pass';
    /** @var list<int> */
    public array $reopen = [];
    /** @var list<UploadedFile> */
    public array $files = [];
    // Dropdown values arrive as text; empty means none.
    public string $assignee_id = '';
    public string $vendor_id = '';

    // Machine form
    public ?int $machineId = null;
    public string $category = 'washer';
    public string $model = '';
    public string $brand = '';
    public string $capacity_kg = ''; // form value as text
    public string $serial_no = '';
    public bool $is_stacked = false;
    public ?string $installed_at = null;
    public bool $is_active = true;

    public function mount(Opening $opening): void
    {
        abort_unless($this->user()->can('openings.view') && $opening->outlet->isVisibleTo($this->user()), 404);

        $this->opening = $opening;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    private function permissions(): TaskPermissions
    {
        return app(TaskPermissions::class);
    }

    /**
     * @return Collection<int, OpeningTask>
     */
    #[Computed]
    public function tasks(): Collection
    {
        $tasks = $this->opening->tasks()->with(['department', 'assignee', 'vendor', 'files'])->get();
        $tasks->each(fn (OpeningTask $task) => $task->setRelation('opening', $this->opening));

        return $tasks;
    }

    /**
     * @return Collection<int, Machine>
     */
    #[Computed]
    public function machines(): Collection
    {
        return $this->opening->outlet->machines()->orderBy('category')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Vendor>
     */
    #[Computed]
    public function vendors(): Collection
    {
        return Vendor::query()->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * People who can be given the selected task: staff of its department.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function assignableUsers(): Collection
    {
        $task = $this->taskId !== null ? $this->tasks->firstWhere('id', $this->taskId) : null;

        return User::query()
            ->where('is_active', true)
            ->staff()
            ->when($task?->department_id, fn ($q, $departmentId) => $q->where('department_id', $departmentId))
            ->orderBy('name')
            ->get();
    }

    private function task(int $id): OpeningTask
    {
        $task = $this->opening->tasks()->whereKey($id)->firstOrFail();
        $task->setRelation('opening', $this->opening);

        return $task;
    }

    private function selectedTask(): OpeningTask
    {
        abort_if($this->taskId === null, 404);

        return $this->task($this->taskId);
    }

    private function resetTaskForm(): void
    {
        $this->resetValidation();
        $this->reset(['notes', 'reference', 'reason', 'auditResult', 'reopen', 'files', 'assignee_id', 'vendor_id']);
    }

    private function done(string $message, string $modal): void
    {
        Flux::modal($modal)->close();
        Flux::toast(variant: 'success', text: $message);
        $this->resetTaskForm();
        $this->opening->refresh();
        unset($this->tasks);
    }

    // ---- Department work -------------------------------------------------------------

    public function startWork(int $id, OpeningWorkflow $workflow): void
    {
        $task = $this->task($id);
        abort_unless($this->permissions()->canWork($this->user(), $task), 403);

        try {
            $workflow->startWork($task);
        } catch (OpeningException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        unset($this->tasks);
    }

    public function openFinish(int $id): void
    {
        $task = $this->task($id);
        $user = $this->user();

        $this->mode = match (true) {
            $task->kind === TaskKind::Audit => 'audit',
            $task->kind === TaskKind::Approval => 'approve',
            $task->owner_type === TaskOwner::FranchiseOwner => 'submit',
            default => 'complete',
        };

        $allowed = match ($this->mode) {
            'approve' => $this->permissions()->canApprove($user, $task),
            'submit' => $this->permissions()->canSubmit($user, $task) || $this->permissions()->canWork($user, $task),
            default => $this->permissions()->canWork($user, $task),
        };
        abort_unless($allowed, 403);

        $this->resetTaskForm();
        $this->taskId = $task->id;
        $this->reference = (string) $task->reference;
        Flux::modal('task-finish')->show();
    }

    public function finish(OpeningWorkflow $workflow): void
    {
        $task = $this->selectedTask();
        $user = $this->user();

        $this->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'reference' => ['nullable', 'string', 'max:100'],
            'files' => ['array', 'max:10'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf,doc,docx,xls,xlsx'],
            'auditResult' => ['in:pass,fail'],
            'reopen' => ['array'],
            'reopen.*' => ['integer'],
        ]);

        $notes = trim($this->notes) !== '' ? trim($this->notes) : null;
        $reference = trim($this->reference) !== '' ? trim($this->reference) : null;
        $files = array_values($this->files);

        try {
            switch ($this->mode) {
                case 'approve':
                    abort_unless($this->permissions()->canApprove($user, $task), 403);
                    $workflow->approve($task, $user, $notes);
                    $message = $task->code === 'go-live' ? __('Approved. The outlet is now Open.') : __('Approved.');
                    break;
                case 'audit':
                    abort_unless($this->permissions()->canWork($user, $task), 403);
                    $passed = $this->auditResult === 'pass';
                    $workflow->recordAudit($task, $user, $passed, $notes, array_map('intval', $this->reopen), $files);
                    $message = $passed ? __('Audit passed.') : __('Audit failed. The chosen tasks went back to their departments.');
                    break;
                case 'submit':
                    // Staff may also hand in a document for the owner, e.g. one sent by email.
                    abort_unless($this->permissions()->canSubmit($user, $task) || $this->permissions()->canWork($user, $task), 403);
                    $workflow->submit($task, $user, $notes, $reference, $files);
                    $message = __('Sent to :department to check.', ['department' => $task->department->name ?? __('the office')]);
                    break;
                default:
                    abort_unless($this->permissions()->canWork($user, $task), 403);
                    $workflow->complete($task, $user, $notes, $reference, $files);
                    $message = __('Task done.');
            }
        } catch (OpeningException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        $this->done($message, 'task-finish');
    }

    // ---- Review of franchise owner uploads ----------------------------------------------

    public function accept(int $id, OpeningWorkflow $workflow): void
    {
        $task = $this->task($id);
        abort_unless($this->permissions()->canWork($this->user(), $task), 403);

        try {
            $workflow->accept($task, $this->user());
        } catch (OpeningException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: __('Accepted.'));
        unset($this->tasks);
    }

    public function openReject(int $id): void
    {
        abort_unless($this->permissions()->canWork($this->user(), $this->task($id)), 403);
        $this->resetTaskForm();
        $this->taskId = $id;
        Flux::modal('task-reject')->show();
    }

    public function reject(OpeningWorkflow $workflow): void
    {
        $task = $this->selectedTask();
        abort_unless($this->permissions()->canWork($this->user(), $task), 403);
        $this->validate(['reason' => ['required', 'string', 'max:1000']]);

        try {
            $workflow->reject($task, trim($this->reason));
        } catch (OpeningException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }

        $this->done(__('Sent back to the franchise owner.'), 'task-reject');
    }

    // ---- Managing tasks -------------------------------------------------------------

    public function openAssign(int $id): void
    {
        $task = $this->task($id);
        abort_unless($this->permissions()->canManage($this->user(), $task), 403);

        $this->resetTaskForm();
        $this->taskId = $id;
        $this->assignee_id = (string) $task->assignee_id;
        $this->vendor_id = (string) $task->vendor_id;
        unset($this->assignableUsers);
        Flux::modal('task-assign')->show();
    }

    public function assign(OpeningWorkflow $workflow): void
    {
        $task = $this->selectedTask();
        abort_unless($this->permissions()->canManage($this->user(), $task), 403);

        $this->validate([
            'assignee_id' => ['nullable', 'integer', Rule::in(User::query()->staff()->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
        ]);

        try {
            $workflow->assign(
                $task,
                $this->assignee_id !== '' ? User::query()->find((int) $this->assignee_id) : null,
                $this->vendor_id !== '' ? Vendor::query()->find((int) $this->vendor_id) : null,
            );
        } catch (OpeningException $e) {
            $this->addError('assignee_id', $e->getMessage());

            return;
        }

        $this->done(__('Assigned.'), 'task-assign');
    }

    public function openSkip(int $id): void
    {
        abort_unless($this->permissions()->canManage($this->user(), $this->task($id)), 403);
        $this->resetTaskForm();
        $this->taskId = $id;
        Flux::modal('task-skip')->show();
    }

    public function skip(OpeningWorkflow $workflow): void
    {
        $task = $this->selectedTask();
        abort_unless($this->permissions()->canManage($this->user(), $task), 403);
        $this->validate(['reason' => ['required', 'string', 'max:1000']]);

        try {
            $workflow->skip($task, $this->user(), trim($this->reason));
        } catch (OpeningException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }

        $this->done(__('Marked not needed.'), 'task-skip');
    }

    // ---- Machines ------------------------------------------------------------------

    private function authorizeMachines(): void
    {
        Gate::authorize('machines.manage');
        abort_unless($this->opening->outlet->isVisibleTo($this->user()), 404);
    }

    public function openMachine(?int $id = null): void
    {
        $this->authorizeMachines();
        $this->resetValidation();
        $this->reset(['machineId', 'category', 'model', 'brand', 'capacity_kg', 'serial_no', 'is_stacked', 'installed_at', 'is_active']);

        if ($id !== null) {
            $machine = $this->opening->outlet->machines()->findOrFail($id);
            $this->machineId = $machine->id;
            $this->category = $machine->category->value;
            $this->model = (string) $machine->model;
            $this->brand = (string) $machine->brand;
            $this->capacity_kg = (string) $machine->capacity_kg;
            $this->serial_no = (string) $machine->serial_no;
            $this->is_stacked = $machine->is_stacked;
            $this->installed_at = $machine->installed_at?->toDateString();
            $this->is_active = $machine->is_active;
        }

        Flux::modal('machine-form')->show();
    }

    public function saveMachine(): void
    {
        $this->authorizeMachines();

        $validated = $this->validate([
            'category' => ['required', Rule::enum(MachineCategory::class)],
            'model' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'capacity_kg' => ['nullable', 'integer', 'min:1', 'max:200'],
            'serial_no' => ['nullable', 'string', 'max:100', Rule::unique('machines', 'serial_no')->ignore($this->machineId)],
            'is_stacked' => ['boolean'],
            'installed_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ]);

        $data = [
            'category' => $validated['category'],
            'model' => $validated['model'] ?: null,
            'brand' => $validated['brand'] ?: null,
            'capacity_kg' => $validated['capacity_kg'] ? (int) $validated['capacity_kg'] : null,
            'serial_no' => $validated['serial_no'] !== '' ? strtoupper(trim($validated['serial_no'])) : null,
            'is_stacked' => $validated['is_stacked'],
            'installed_at' => $validated['installed_at'] ?: null,
            'is_active' => $validated['is_active'],
        ];

        if ($this->machineId !== null) {
            $this->opening->outlet->machines()->findOrFail($this->machineId)->update($data);
        } else {
            $this->opening->outlet->machines()->create($data);
        }

        Flux::modal('machine-form')->close();
        Flux::toast(variant: 'success', text: __('Machine saved.'));
        unset($this->machines);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    @php
        $perm = app(\App\Services\Openings\TaskPermissions::class);
        $me = auth()->user();
        $outlet = $opening->outlet;
        $phases = config('lbmis.opening_phases');
        $progress = $opening->progress();
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:link :href="route('openings.index')" wire:navigate class="text-sm">{{ __('Openings') }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-1">{{ $outlet->code }} · {{ $outlet->name }}</flux:heading>
            <flux:text class="mt-1">
                {{ $outlet->type->label() }}
                @if ($outlet->franchisee) · {{ $outlet->franchisee->company_name }} @endif
                · {{ $opening->template->name }}
            </flux:text>
        </div>
        <div class="flex items-center gap-2">
            <flux:badge :color="$outlet->stage->color()">{{ $outlet->stage->label() }}</flux:badge>
            <flux:badge :color="$opening->status->color()">{{ $opening->status->label() }}</flux:badge>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-4">
        <flux:card>
            <flux:text size="sm">{{ __('Progress') }}</flux:text>
            <div class="mt-2 flex items-center gap-3">
                <div class="h-2 flex-1 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                    <div class="h-full rounded-full bg-blue-500" style="width: {{ $progress }}%"></div>
                </div>
                <span class="font-medium tabular-nums">{{ $progress }}%</span>
            </div>
        </flux:card>
        <flux:card>
            <flux:text size="sm">{{ __('Overdue tasks') }}</flux:text>
            <flux:heading size="lg" class="mt-1">{{ $opening->overdueCount() }}</flux:heading>
        </flux:card>
        <flux:card>
            <flux:text size="sm">{{ __('Started') }}</flux:text>
            <flux:heading size="lg" class="mt-1">{{ $opening->started_at->format('d M Y') }}</flux:heading>
        </flux:card>
        <flux:card>
            <flux:text size="sm">{{ $opening->went_live_at ? __('Went live') : __('Target opening') }}</flux:text>
            <flux:heading size="lg" class="mt-1">{{ ($opening->went_live_at ?? $opening->target_open_date)?->format('d M Y') ?? '—' }}</flux:heading>
        </flux:card>
    </div>

    @foreach ($this->tasks->groupBy('phase') as $phase => $tasks)
        <section class="flex flex-col gap-2">
            <flux:heading size="lg">{{ $phase }}. {{ $phases[$phase] ?? __('Other') }}</flux:heading>

            <div class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($tasks as $task)
                    @php
                        $canWork = $perm->canWork($me, $task);
                        $canManage = $perm->canManage($me, $task);
                        $isOwnerTask = $task->owner_type === \App\Enums\TaskOwner::FranchiseOwner;
                        $canFinish = $task->status->isActive() && $task->status !== \App\Enums\TaskStatus::Submitted && match ($task->kind) {
                            \App\Enums\TaskKind::Approval => $perm->canApprove($me, $task),
                            default => $isOwnerTask ? ($perm->canSubmit($me, $task) || $canWork) : $canWork,
                        };
                    @endphp
                    <div class="flex flex-col gap-3 p-4 md:flex-row md:items-start md:justify-between" wire:key="task-{{ $task->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:badge size="sm" :color="$task->status->color()">{{ $task->status->label() }}</flux:badge>
                                <span class="font-medium {{ $task->status === \App\Enums\TaskStatus::Skipped ? 'line-through opacity-60' : '' }}">{{ $task->title }}</span>
                                @if ($task->kind !== \App\Enums\TaskKind::Task)
                                    <flux:badge size="sm" color="zinc">{{ $task->kind->label() }}</flux:badge>
                                @endif
                                @if ($task->audit_result === 'fail' && ! $task->status->isFinished())
                                    <flux:badge size="sm" color="red">{{ __('Last audit failed') }}</flux:badge>
                                @endif
                            </div>

                            <flux:text size="sm" class="mt-1">
                                {{ $task->ownerLabel() }}
                                @if ($isOwnerTask && $task->department) · {{ __('checked by :dept', ['dept' => $task->department->name]) }} @endif
                                @if ($task->assignee) · {{ $task->assignee->name }} @endif
                                @if ($task->vendor) · {{ $task->vendor->displayName() }} @endif
                                @if ($task->due_date && ! $task->status->isFinished())
                                    · <span class="{{ $task->isOverdue() ? 'font-medium text-red-600 dark:text-red-400' : '' }}">{{ __('due :date', ['date' => $task->due_date->format('d M Y')]) }}</span>
                                @elseif ($task->status === \App\Enums\TaskStatus::Waiting)
                                    · {{ __(':days days once it opens', ['days' => $task->duration_days]) }}
                                @endif
                                @if ($task->completed_at) · {{ __('finished :date', ['date' => $task->completed_at->format('d M Y')]) }}@if ($task->completer) {{ __('by :name', ['name' => $task->completer->name]) }}@endif @endif
                            </flux:text>

                            @if ($task->description)
                                <flux:text size="sm" class="mt-1">{{ $task->description }}</flux:text>
                            @endif
                            @if ($task->reference)
                                <flux:text size="sm" class="mt-1">{{ $task->reference_label ?? __('Reference') }}: <span class="font-medium">{{ $task->reference }}</span></flux:text>
                            @endif
                            @if ($task->notes)
                                <flux:text size="sm" class="mt-1 whitespace-pre-line">{{ $task->notes }}</flux:text>
                            @endif
                            @if ($task->return_reason && ! $task->status->isFinished())
                                <flux:callout icon="arrow-uturn-left" variant="warning" class="mt-2">
                                    <flux:callout.text>{{ $task->return_reason }}</flux:callout.text>
                                </flux:callout>
                            @endif
                            @if ($task->files->isNotEmpty())
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($task->files as $file)
                                        <a href="{{ route('openings.files.show', $file) }}" target="_blank" class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2 py-1 text-xs hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-700">
                                            @if ($file->isImage())
                                                <flux:icon.photo class="size-4" />
                                            @else
                                                <flux:icon.document class="size-4" />
                                            @endif
                                            {{ \Illuminate\Support\Str::limit($file->original_name, 32) }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="flex shrink-0 flex-wrap gap-2">
                            @if ($task->status === \App\Enums\TaskStatus::Open && $task->kind === \App\Enums\TaskKind::Task && ! $isOwnerTask && $canWork)
                                <flux:button size="sm" variant="ghost" wire:click="startWork({{ $task->id }})">{{ __('Start') }}</flux:button>
                            @endif
                            @if ($canFinish)
                                <flux:button size="sm" variant="primary" wire:click="openFinish({{ $task->id }})">
                                    @switch ($task->kind)
                                        @case (\App\Enums\TaskKind::Approval) {{ __('Approve') }} @break
                                        @case (\App\Enums\TaskKind::Audit) {{ __('Record audit') }} @break
                                        @default {{ $isOwnerTask ? __('Upload') : __('Complete') }}
                                    @endswitch
                                </flux:button>
                            @endif
                            @if ($task->status === \App\Enums\TaskStatus::Submitted && $canWork)
                                <flux:button size="sm" variant="primary" wire:click="accept({{ $task->id }})">{{ __('Accept') }}</flux:button>
                                <flux:button size="sm" variant="ghost" wire:click="openReject({{ $task->id }})">{{ __('Reject') }}</flux:button>
                            @endif
                            @if ($canManage && ! $task->status->isFinished())
                                <flux:tooltip :content="__('Assign')">
                                    <flux:button size="sm" variant="ghost" icon="user-plus" wire:click="openAssign({{ $task->id }})" />
                                </flux:tooltip>
                                @if ($task->kind === \App\Enums\TaskKind::Task)
                                    <flux:tooltip :content="__('Not needed')">
                                        <flux:button size="sm" variant="ghost" icon="no-symbol" wire:click="openSkip({{ $task->id }})" />
                                    </flux:tooltip>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    <section class="flex flex-col gap-2">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <flux:heading size="lg">{{ __('Machines') }}</flux:heading>
                <flux:text size="sm">{{ __('Branding fee count: :units (a stacked unit counts as 2).', ['units' => $outlet->brandingUnits()]) }}</flux:text>
            </div>
            @can('machines.manage')
                <flux:button size="sm" icon="plus" wire:click="openMachine">{{ __('Add machine') }}</flux:button>
            @endcan
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Machine') }}</flux:table.column>
                <flux:table.column>{{ __('Brand') }}</flux:table.column>
                <flux:table.column>{{ __('Serial no.') }}</flux:table.column>
                <flux:table.column>{{ __('Stacked') }}</flux:table.column>
                <flux:table.column>{{ __('Installed') }}</flux:table.column>
                @can('machines.manage')
                    <flux:table.column></flux:table.column>
                @endcan
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->machines as $machine)
                    <flux:table.row :key="'m'.$machine->id">
                        <flux:table.cell>
                            <span class="{{ $machine->is_active ? '' : 'line-through opacity-60' }}">{{ $machine->category->label() }}</span>
                            @if ($machine->model)
                                <flux:text size="sm">{{ $machine->model }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $machine->brand ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $machine->serial_no ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $machine->is_stacked ? __('Yes') : __('No') }}</flux:table.cell>
                        <flux:table.cell>{{ $machine->installed_at?->format('d M Y') ?? '—' }}</flux:table.cell>
                        @can('machines.manage')
                            <flux:table.cell class="text-end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openMachine({{ $machine->id }})">{{ __('Edit') }}</flux:button>
                            </flux:table.cell>
                        @endcan
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6">
                            <flux:text>{{ __('No machines recorded yet. Project records them when installing.') }}</flux:text>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </section>

    {{-- Complete / upload / audit / approve --}}
    <flux:modal name="task-finish" class="w-full md:w-[36rem]">
        @php($selected = $taskId ? $this->tasks->firstWhere('id', $taskId) : null)
        <form wire:submit="finish" class="space-y-5">
            <div>
                <flux:heading size="lg">
                    @switch ($mode)
                        @case ('approve') {{ __('Approve') }} @break
                        @case ('audit') {{ __('Record the audit') }} @break
                        @case ('submit') {{ __('Upload document') }} @break
                        @default {{ __('Complete task') }}
                    @endswitch
                </flux:heading>
                @if ($selected)
                    <flux:text class="mt-1">{{ $selected->title }}</flux:text>
                @endif
            </div>

            @error('form')
                <flux:callout icon="exclamation-triangle" variant="danger">
                    <flux:callout.text>{{ $message }}</flux:callout.text>
                </flux:callout>
            @enderror

            @if ($mode === 'approve' && $selected?->code === 'go-live')
                <flux:callout icon="information-circle">
                    <flux:callout.text>{{ __('Approving go-live moves the outlet to Open.') }}</flux:callout.text>
                </flux:callout>
            @endif

            @if ($mode === 'audit')
                <flux:radio.group wire:model.live="auditResult" :label="__('Result')">
                    <flux:radio value="pass" :label="__('Pass')" />
                    <flux:radio value="fail" :label="__('Fail')" />
                </flux:radio.group>

                @if ($auditResult === 'fail')
                    <flux:checkbox.group wire:model="reopen" :label="__('Send these tasks back to their department')">
                        @foreach ($this->tasks->filter(fn ($t) => $t->kind === \App\Enums\TaskKind::Task && $t->status === \App\Enums\TaskStatus::Done) as $doneTask)
                            <flux:checkbox :value="$doneTask->id" :label="$doneTask->title.' ('.$doneTask->ownerLabel().')'" />
                        @endforeach
                    </flux:checkbox.group>
                @endif
            @endif

            @if ($selected?->reference_label && in_array($mode, ['complete', 'submit'], true))
                <flux:input wire:model="reference" :label="$selected->reference_label" required />
            @endif

            @if ($mode !== 'approve')
                <div>
                    <flux:text size="sm" class="mb-1 font-medium">
                        {{ $selected && $selected->evidence->isRequired() && $selected->files->isEmpty()
                            ? __(':evidence (required)', ['evidence' => $selected->evidence->label()])
                            : __('Photos or documents') }}
                    </flux:text>
                    <input type="file" wire:model="files" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx"
                        class="block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
                    <div wire:loading wire:target="files" class="mt-1 text-sm text-zinc-500">{{ __('Uploading...') }}</div>
                    @error('files.*') <flux:text size="sm" class="mt-1 text-red-600">{{ $message }}</flux:text> @enderror
                </div>
            @endif

            <flux:textarea wire:model="notes" rows="3" :label="$mode === 'audit' && $auditResult === 'fail' ? __('What failed') : __('Notes')" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="files,finish">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="task-reject" class="w-full md:w-[32rem]">
        <form wire:submit="reject" class="space-y-5">
            <flux:heading size="lg">{{ __('Send back to the franchise owner') }}</flux:heading>
            <flux:textarea wire:model="reason" rows="3" :label="__('What needs fixing')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Send back') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="task-skip" class="w-full md:w-[32rem]">
        <form wire:submit="skip" class="space-y-5">
            <flux:heading size="lg">{{ __('Mark not needed') }}</flux:heading>
            <flux:textarea wire:model="reason" rows="3" :label="__('Why this outlet doesn\'t need it')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Mark not needed') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="task-assign" class="w-full md:w-[32rem]">
        <form wire:submit="assign" class="space-y-5">
            <flux:heading size="lg">{{ __('Assign') }}</flux:heading>
            <flux:select wire:model.live="assignee_id" :label="__('Person')" :placeholder="__('Nobody yet')">
                <flux:select.option value="">{{ __('Nobody yet') }}</flux:select.option>
                @foreach ($this->assignableUsers as $person)
                    <flux:select.option :value="$person->id">{{ $person->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="vendor_id" :label="__('Vendor or in-house team')" :placeholder="__('None')">
                <flux:select.option value="">{{ __('None') }}</flux:select.option>
                @foreach ($this->vendors as $vendor)
                    <flux:select.option :value="$vendor->id">{{ $vendor->displayName() }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @can('machines.manage')
        <flux:modal name="machine-form" class="w-full md:w-[36rem]">
            <form wire:submit="saveMachine" class="space-y-5">
                <flux:heading size="lg">{{ $machineId ? __('Edit machine') : __('Add machine') }}</flux:heading>
                <div class="grid gap-4 md:grid-cols-2">
                    <flux:select wire:model="category" :label="__('Type')">
                        @foreach (\App\Enums\MachineCategory::options() as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="model" :label="__('Model')" :placeholder="__('e.g. Washer 14KG (drum 9:1) Euro std')" />
                    <flux:input wire:model="brand" :label="__('Brand')" />
                    <flux:input wire:model="capacity_kg" type="number" min="1" :label="__('Capacity (kg)')" />
                    <flux:input wire:model="serial_no" :label="__('Serial no.')" />
                    <flux:input wire:model="installed_at" type="date" :label="__('Installed on')" />
                    <flux:switch wire:model="is_stacked" :label="__('Stacked unit (counts as 2)')" />
                    <flux:switch wire:model="is_active" :label="__('In use')" />
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
