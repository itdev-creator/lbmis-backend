<?php

use App\Enums\OpeningStatus;
use App\Enums\TaskOwner;
use App\Enums\TaskStatus;
use App\Models\OpeningTask;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('My tasks')] class extends Component {
    use WithPagination;

    /** mine = assigned to me or my department; all = every open task I can see (managers) */
    #[Url]
    public string $show = 'mine';

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * Opening tasks waiting for this user: assigned to them, or to their department and not
     * assigned to anyone else; uploads to check for their department; a franchise owner's own uploads.
     *
     * @return LengthAwarePaginator<int, OpeningTask>
     */
    #[Computed]
    public function tasks(): LengthAwarePaginator
    {
        $user = $this->user();

        return OpeningTask::query()
            ->with(['opening.outlet', 'department', 'assignee'])
            ->whereIn('status', [TaskStatus::Open, TaskStatus::InProgress, TaskStatus::Submitted])
            ->whereHas('opening', fn (Builder $q) => $q
                ->where('status', '!=', OpeningStatus::Cancelled)
                ->whereHas('outlet', fn (Builder $q) => $q->visibleTo($user)))
            ->when($this->show !== 'all' || ! $user->can('openings.manage'), fn (Builder $q) => $this->onlyMine($q, $user))
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->paginate(25);
    }

    /**
     * @param  Builder<OpeningTask>  $query
     * @return Builder<OpeningTask>
     */
    private function onlyMine(Builder $query, User $user): Builder
    {
        if ($user->isFranchiseOwner()) {
            return $query->where('owner_type', TaskOwner::FranchiseOwner)
                ->where('status', '!=', TaskStatus::Submitted);
        }

        return $query->where(fn (Builder $q) => $q
            ->where('assignee_id', $user->id)
            ->orWhere(fn (Builder $q) => $q
                ->whereNull('assignee_id')
                ->where('department_id', $user->department_id ?? 0)
                // Owner uploads come to the department only once handed in.
                ->where(fn (Builder $q) => $q
                    ->where('owner_type', TaskOwner::Department)
                    ->orWhere('status', TaskStatus::Submitted))));
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('My tasks') }}</flux:heading>
            <flux:text class="mt-1">
                @if (auth()->user()->isFranchiseOwner())
                    {{ __('Documents to upload for your outlets\' openings.') }}
                @else
                    {{ __('Opening tasks for you and your department, soonest due first.') }}
                @endif
            </flux:text>
        </div>
        @can('openings.manage')
            <flux:select wire:model.live="show" class="w-56">
                <flux:select.option value="mine">{{ __('Mine and my department') }}</flux:select.option>
                <flux:select.option value="all">{{ __('All open tasks') }}</flux:select.option>
            </flux:select>
        @endcan
    </div>

    <flux:table :paginate="$this->tasks">
        <flux:table.columns>
            <flux:table.column>{{ __('Due') }}</flux:table.column>
            <flux:table.column>{{ __('Outlet') }}</flux:table.column>
            <flux:table.column>{{ __('Task') }}</flux:table.column>
            <flux:table.column>{{ __('Department') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->tasks as $task)
                <flux:table.row :key="$task->id">
                    <flux:table.cell class="whitespace-nowrap {{ $task->isOverdue() ? 'font-medium text-red-600 dark:text-red-400' : '' }}">
                        {{ $task->due_date?->format('d M Y') ?? '—' }}
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:link :href="route('openings.show', $task->opening_id)" wire:navigate class="font-medium">{{ $task->opening->outlet->code }}</flux:link>
                        <flux:text size="sm">{{ $task->opening->outlet->name }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $task->title }}
                        @if ($task->assignee)
                            <flux:text size="sm">{{ $task->assignee->name }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $task->ownerLabel() }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$task->status->color()">{{ $task->status->label() }}</flux:badge>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5">
                        <flux:text>{{ __('Nothing waiting for you.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
