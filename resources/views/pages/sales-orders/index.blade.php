<?php

use App\Models\SalesCompany;
use App\Models\SalesOrder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Sales Confirmation Orders (TR)')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $company = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'company'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, SalesOrder>
     */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        return SalesOrder::query()
            ->with(['company', 'salesPerson', 'outlet'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->company !== '', fn ($q) => $q->where('sales_company_id', (int) $this->company))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('tr_no', "%{$this->search}%")
                ->orWhereLike('customer_name', "%{$this->search}%")
                ->orWhereLike('quotation_ref', "%{$this->search}%")))
            ->latest('id')
            ->paginate(25);
    }

    /**
     * @return Collection<int, SalesCompany>
     */
    #[Computed]
    public function companies(): Collection
    {
        return SalesCompany::query()->orderBy('id')->get();
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Sales Confirmation Orders (TR)') }}</flux:heading>
            <flux:text class="mt-1">{{ __('TR forms for outlet bookings.') }}</flux:text>
        </div>
        @can('sales.manage')
            <flux:button variant="primary" icon="plus" :href="route('sales-orders.create')" wire:navigate>{{ __('New Sales Confirmation Order (TR)') }}</flux:button>
        @endcan
    </div>

    <div class="grid gap-3 md:grid-cols-4">
        <div class="md:col-span-2">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search TR no., customer or quotation ref.')" />
        </div>
        <flux:select wire:model.live="company">
            <flux:select.option value="">{{ __('All brands') }}</flux:select.option>
            @foreach ($this->companies as $c)
                <flux:select.option :value="(string) $c->id">{{ $c->booking_label }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (\App\Enums\SalesOrderStatus::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->orders">
        <flux:table.columns>
            <flux:table.column>{{ __('TR no.') }}</flux:table.column>
            <flux:table.column>{{ __('Date') }}</flux:table.column>
            <flux:table.column>{{ __('Brand') }}</flux:table.column>
            <flux:table.column>{{ __('Customer') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Grand total') }}</flux:table.column>
            <flux:table.column>{{ __('Sales person') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->orders as $order)
                <flux:table.row :key="$order->id">
                    <flux:table.cell>
                        <flux:link :href="route('sales-orders.show', $order)" wire:navigate class="font-medium">{{ $order->displayNo() }}</flux:link>
                        @if ($order->outlet)
                            <flux:text size="sm">{{ $order->outlet->code }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $order->order_date->format('d M Y') }}</flux:table.cell>
                    <flux:table.cell>{{ $order->company->booking_label }}</flux:table.cell>
                    <flux:table.cell>{{ $order->customer_name }}</flux:table.cell>
                    <flux:table.cell align="end">{{ \App\Models\SalesOrder::money($order->grand_total) }}</flux:table.cell>
                    <flux:table.cell>{{ $order->salesPerson->name ?? '—' }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$order->status->color()">{{ $order->status->label() }}</flux:badge></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7"><flux:text>{{ __('No TR forms yet.') }}</flux:text></flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
