<?php

use App\Enums\OutletStage;
use App\Models\Opening;
use App\Models\Outlet;
use App\Models\User;
use App\Services\Openings\OpeningException;
use App\Services\Openings\OpeningWorkflow;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Openings')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'in_progress';

    // Start-opening form
    public ?string $target_open_date = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return LengthAwarePaginator<int, Opening>
     */
    #[Computed]
    public function openings(): LengthAwarePaginator
    {
        return Opening::query()
            ->visibleTo($this->user())
            ->with(['outlet.franchisee', 'tasks.department'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', fn ($q) => $q->whereHas('outlet', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('code', "%{$this->search}%")
                ->orWhereLike('name', "%{$this->search}%"))))
            ->orderByRaw('target_open_date is null')
            ->orderBy('target_open_date')
            ->orderBy('started_at')
            ->paginate(20);
    }

    /**
     * Planned outlets that have not started an opening yet.
     *
     * @return Collection<int, Outlet>
     */
    #[Computed]
    public function plannedOutlets(): Collection
    {
        return Outlet::query()
            ->visibleTo($this->user())
            ->where('stage', OutletStage::Pipeline)
            ->whereDoesntHave('opening')
            ->orderBy('code')
            ->get();
    }

    public function openStartForm(): void
    {
        Gate::authorize('openings.manage');
        $this->resetValidation();
        $this->reset(['target_open_date']);
        Flux::modal('start-opening')->show();
    }

    public function start(int $outletId, OpeningWorkflow $workflow): void
    {
        Gate::authorize('openings.manage');

        $validated = $this->validate([
            'target_open_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $outlet = Outlet::query()->visibleTo($this->user())->findOrFail($outletId);

        try {
            $opening = $workflow->start(
                $outlet,
                $this->user(),
                $validated['target_open_date'] ? CarbonImmutable::parse($validated['target_open_date']) : null,
            );
        } catch (OpeningException $e) {
            $this->addError('start', $e->getMessage());

            return;
        }

        Flux::modal('start-opening')->close();
        $this->redirectRoute('openings.show', ['opening' => $opening->id], navigate: true);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Openings') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Every outlet on its way from Planned to Open.') }}</flux:text>
        </div>
        @can('openings.manage')
            <flux:button variant="primary" icon="plus" wire:click="openStartForm">{{ __('Start an opening') }}</flux:button>
        @endcan
    </div>

    <div class="grid gap-3 md:grid-cols-4">
        <div class="md:col-span-3">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search outlet code or name')" />
        </div>
        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('All openings') }}</flux:select.option>
            @foreach (\App\Enums\OpeningStatus::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->openings">
        <flux:table.columns>
            <flux:table.column>{{ __('Outlet') }}</flux:table.column>
            <flux:table.column>{{ __('Type') }}</flux:table.column>
            <flux:table.column>{{ __('Started') }}</flux:table.column>
            <flux:table.column>{{ __('Target opening') }}</flux:table.column>
            <flux:table.column>{{ __('Progress') }}</flux:table.column>
            <flux:table.column>{{ __('Overdue') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->openings as $opening)
                @php($progress = $opening->progress())
                @php($overdue = $opening->overdueCount())
                <flux:table.row :key="$opening->id">
                    <flux:table.cell>
                        <flux:link :href="route('openings.show', $opening)" wire:navigate class="font-medium">{{ $opening->outlet->code }}</flux:link>
                        <flux:text size="sm">{{ $opening->outlet->name }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $opening->outlet->type->label() }}
                        @if ($opening->outlet->franchisee)
                            <flux:text size="sm">{{ $opening->outlet->franchisee->company_name }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $opening->started_at->format('d M Y') }}</flux:table.cell>
                    <flux:table.cell>{{ $opening->target_open_date?->format('d M Y') ?? '—' }}</flux:table.cell>
                    <flux:table.cell class="min-w-36">
                        <div class="flex items-center gap-2">
                            <div class="h-2 w-24 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                <div class="h-full rounded-full bg-blue-500" style="width: {{ $progress }}%"></div>
                            </div>
                            <span class="text-sm tabular-nums">{{ $progress }}%</span>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($overdue > 0)
                            <flux:badge size="sm" color="red">{{ trans_choice(':count task|:count tasks', $overdue, ['count' => $overdue]) }}</flux:badge>
                        @else
                            <flux:text size="sm">—</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$opening->status->color()">{{ $opening->status->label() }}</flux:badge>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">
                        <flux:text>{{ __('No openings match.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @can('openings.manage')
        <flux:modal name="start-opening" class="w-full md:w-[32rem]">
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Start an opening') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Corporate outlets (Own, JV) get the W1 checklist; franchise and Alacart outlets get W2.') }}</flux:text>
                </div>

                @error('start')
                    <flux:callout icon="exclamation-triangle" variant="danger">
                        <flux:callout.text>{{ $message }}</flux:callout.text>
                    </flux:callout>
                @enderror

                @if ($this->plannedOutlets->isEmpty())
                    <flux:callout icon="information-circle" :heading="__('No planned outlets')">
                        <flux:callout.text>{{ __('Create the outlet on the Outlets page with stage Planned first.') }}</flux:callout.text>
                    </flux:callout>
                @else
                    <flux:input wire:model="target_open_date" type="date" :label="__('Target opening date (optional)')" />

                    <div class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        @foreach ($this->plannedOutlets as $outlet)
                            <div class="flex items-center justify-between gap-3 p-3" wire:key="planned-{{ $outlet->id }}">
                                <div class="min-w-0">
                                    <div class="font-medium">{{ $outlet->code }} · {{ $outlet->name }}</div>
                                    <flux:text size="sm">{{ $outlet->type->label() }}</flux:text>
                                </div>
                                <flux:button size="sm" variant="primary" wire:click="start({{ $outlet->id }})" wire:loading.attr="disabled">{{ __('Start') }}</flux:button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-end">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Close') }}</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        </flux:modal>
    @endcan
</div>
