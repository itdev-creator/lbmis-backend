<?php

use App\Enums\SalesOrderStatus;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Sales\SalesOrderException;
use App\Services\Sales\SalesOrders;
use Flux\Flux;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('TR form')] class extends Component {
    use WithFileUploads;

    public SalesOrder $salesOrder;

    public string $reason = '';
    public string $confirmed_by_name = '';
    public string $confirmed_at = '';
    public string $fileKind = 'signed_copy';
    /** @var list<UploadedFile> */
    public array $files = [];

    public function mount(SalesOrder $salesOrder): void
    {
        Gate::authorize('sales.view');
        $this->salesOrder = $salesOrder;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    private function run(callable $step, string $success, ?string $modal = null): void
    {
        try {
            $step();
        } catch (SalesOrderException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        if ($modal !== null) {
            Flux::modal($modal)->close();
        }

        $this->reset(['reason', 'files']);
        $this->salesOrder->refresh();
        Flux::toast(variant: 'success', text: $success);
    }

    public function submit(SalesOrders $orders): void
    {
        Gate::authorize('sales.manage');
        $this->run(fn () => $orders->submit($this->salesOrder, $this->user()), __('Submitted. Waiting for the sales manager.'));
    }

    public function approve(SalesOrders $orders): void
    {
        Gate::authorize('sales.approve');
        $this->run(fn () => $orders->approve($this->salesOrder, $this->user()), __('Approved.'));
    }

    public function openSendBack(): void
    {
        Gate::authorize('sales.approve');
        $this->reset('reason');
        Flux::modal('send-back')->show();
    }

    public function sendBack(SalesOrders $orders): void
    {
        Gate::authorize('sales.approve');
        $this->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->run(fn () => $orders->sendBack($this->salesOrder, trim($this->reason)), __('Sent back to Sales.'), 'send-back');
    }

    public function openCancel(): void
    {
        Gate::authorize('sales.approve');
        $this->reset('reason');
        Flux::modal('cancel-order')->show();
    }

    public function cancel(SalesOrders $orders): void
    {
        Gate::authorize('sales.approve');
        $this->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->run(fn () => $orders->cancel($this->salesOrder, trim($this->reason)), __('TR form cancelled.'), 'cancel-order');
    }

    public function openConfirmation(): void
    {
        Gate::authorize('sales.manage');
        $this->confirmed_by_name = (string) ($this->salesOrder->confirmed_by_name ?? $this->salesOrder->customer_name);
        $this->confirmed_at = $this->salesOrder->confirmed_at?->toDateString() ?? today()->toDateString();
        Flux::modal('confirmation')->show();
    }

    public function saveConfirmation(SalesOrders $orders): void
    {
        Gate::authorize('sales.manage');
        $this->validate([
            'confirmed_by_name' => ['required', 'string', 'max:255'],
            'confirmed_at' => ['required', 'date'],
        ]);
        $this->run(fn () => $orders->recordConfirmation($this->salesOrder, trim($this->confirmed_by_name), $this->confirmed_at), __('Customer confirmation saved.'), 'confirmation');
    }

    public function upload(SalesOrders $orders): void
    {
        Gate::authorize('sales.manage');
        $this->validate([
            'fileKind' => ['required', 'in:'.implode(',', array_keys(SalesOrder::FILE_KINDS))],
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf,doc,docx,xls,xlsx'],
        ]);
        $this->run(fn () => $orders->attach($this->salesOrder, array_values($this->files), $this->user(), $this->fileKind), __('Uploaded.'));
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    @php
        $order = $salesOrder->loadMissing(['company', 'items', 'files', 'salesPerson', 'approver', 'franchisee', 'customer', 'outlet.opening']);
        $company = $order->company;
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:link :href="route('sales-orders.index')" wire:navigate class="text-sm">{{ __('Sales Confirmation Orders') }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-1">{{ $order->displayNo() }} · {{ $order->customer_name }}</flux:heading>
            <flux:text class="mt-1">{{ $company->booking_label }} — {{ $company->name }} · {{ $order->order_date->format('d M Y') }}</flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:badge :color="$order->status->color()">{{ $order->status->label() }}</flux:badge>
            @if ($order->tr_no)
                <flux:button size="sm" icon="printer" :href="route('sales-orders.print', $order)" target="_blank">{{ __('Print / PDF') }}</flux:button>
            @endif
        </div>
    </div>

    @if (session('status'))
        <flux:callout icon="check-circle" variant="success">
            <flux:callout.text>{{ session('status') }}</flux:callout.text>
        </flux:callout>
    @endif

    @if ($order->return_reason && $order->status === \App\Enums\SalesOrderStatus::Draft)
        <flux:callout icon="arrow-uturn-left" variant="warning" :heading="__('Sent back by the sales manager')">
            <flux:callout.text>{{ $order->return_reason }}</flux:callout.text>
        </flux:callout>
    @endif

    {{-- Next step for whoever is looking --}}
    <div class="flex flex-wrap gap-2">
        @if ($order->status === \App\Enums\SalesOrderStatus::Draft)
            @can('sales.manage')
                <flux:button icon="pencil-square" :href="route('sales-orders.edit', $order)" wire:navigate>{{ __('Edit') }}</flux:button>
                <flux:button variant="primary" wire:click="submit" wire:confirm="{{ __('Submit for approval? It gets its TR no. and can no longer be changed unless sent back.') }}">{{ __('Submit for approval') }}</flux:button>
            @endcan
        @elseif ($order->status === \App\Enums\SalesOrderStatus::Submitted)
            @can('sales.approve')
                <flux:button variant="primary" icon="check" wire:click="approve" wire:confirm="{{ __('Approve this TR form?') }}">{{ __('Approve') }}</flux:button>
                <flux:button icon="arrow-uturn-left" wire:click="openSendBack">{{ __('Send back to Sales') }}</flux:button>
            @else
                <flux:text>{{ __('Waiting for the sales manager to approve.') }}</flux:text>
            @endcan
        @elseif ($order->status === \App\Enums\SalesOrderStatus::Approved)
            @can('sales.manage')
                <flux:button icon="pencil" wire:click="openConfirmation">{{ $order->confirmed_at ? __('Edit customer confirmation') : __('Record customer confirmation') }}</flux:button>
            @endcan
        @endif
        @if (in_array($order->status, [\App\Enums\SalesOrderStatus::Submitted, \App\Enums\SalesOrderStatus::Approved], true))
            @can('sales.approve')
                <flux:button variant="ghost" icon="x-circle" wire:click="openCancel">{{ __('Cancel order') }}</flux:button>
            @endcan
        @endif
    </div>

    <div class="grid gap-4 md:grid-cols-3">
        <flux:card class="space-y-1">
            <flux:heading size="sm">{{ __('Deposit payment received') }}</flux:heading>
            <flux:text>{{ __('From') }}: {{ $order->received_from ?? '—' }}</flux:text>
            <flux:text>{{ __('Amount') }}: {{ \App\Models\SalesOrder::money($order->amount_received) }}</flux:text>
            <flux:text>{{ __('By') }}: {{ \App\Models\SalesOrder::PAYMENT_METHODS[$order->payment_method] ?? '—' }}@if ($order->payment_reference) ({{ $order->payment_reference }})@endif</flux:text>
            <flux:text>{{ __('Quotation ref.') }}: {{ $order->quotation_ref ?? '—' }}</flux:text>
        </flux:card>
        <flux:card class="space-y-1">
            <flux:heading size="sm">{{ __('Customer') }}</flux:heading>
            <flux:text>
                @if ($order->customer && auth()->user()->can('customers.view'))
                    <flux:link :href="route('admin.customers.show', $order->customer)" wire:navigate>{{ $order->customer_name }}</flux:link>
                @else
                    {{ $order->customer_name }}
                @endif
                @if ($order->ic_number) · {{ __('IC') }} {{ $order->ic_number }}@endif
            </flux:text>
            <flux:text>{{ $order->contact_no ?? '—' }}@if ($order->email) · {{ $order->email }}@endif</flux:text>
            <flux:text class="whitespace-pre-line">{{ $order->outlet_address ?? '—' }}</flux:text>
        </flux:card>
        <flux:card class="space-y-1">
            <flux:heading size="sm">{{ __('Sign-off') }}</flux:heading>
            <flux:text>{{ __('Order taken by') }}: {{ $order->salesPerson->name ?? '—' }}@if ($order->salesPerson?->phone) · {{ $order->salesPerson->phone }}@endif</flux:text>
            <flux:text>{{ __('Approved by') }}: {{ $order->approver ? $order->approver->name.' · '.$order->approved_at?->format('d M Y') : '—' }}</flux:text>
            <flux:text>{{ __('Confirmed by customer') }}: {{ $order->confirmed_by_name ? $order->confirmed_by_name.' · '.$order->confirmed_at?->format('d M Y') : '—' }}</flux:text>
            <flux:text>
                {{ __('Outlet') }}:
                @if ($order->outlet)
                    @if ($order->outlet->opening)
                        <flux:link :href="route('openings.show', $order->outlet->opening)" wire:navigate>{{ $order->outlet->code }}</flux:link>
                    @else
                        {{ $order->outlet->code }}
                    @endif
                @else
                    {{ __('not linked') }}
                @endif
                @if ($order->franchisee) · {{ $order->franchisee->company_name }} @endif
            </flux:text>
        </flux:card>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Description') }}</flux:table.column>
            <flux:table.column>{{ __('Details of order') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Quantity') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Unit price (RM)') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Total (RM)') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($order->items as $item)
                <flux:table.row :key="'i'.$item->id">
                    <flux:table.cell>{{ $item->description }}</flux:table.cell>
                    <flux:table.cell>{{ collect([$item->model, $item->details])->filter()->join(' · ') }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $item->quantity }}</flux:table.cell>
                    <flux:table.cell align="end">{{ number_format((float) $item->unit_price, 2) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ number_format((float) $item->total, 2) }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5"><flux:text>{{ __('No items yet.') }}</flux:text></flux:table.cell>
                </flux:table.row>
            @endforelse
            <flux:table.row>
                <flux:table.cell colspan="4" align="end" class="font-medium">{{ __('Gross total') }}</flux:table.cell>
                <flux:table.cell align="end">{{ number_format((float) $order->gross_total, 2) }}</flux:table.cell>
            </flux:table.row>
            <flux:table.row>
                <flux:table.cell colspan="4" align="end" class="font-medium">{{ __('SST (:rate%)', ['rate' => rtrim(rtrim($order->sst_rate, '0'), '.')]) }}</flux:table.cell>
                <flux:table.cell align="end">{{ number_format((float) $order->sst_amount, 2) }}</flux:table.cell>
            </flux:table.row>
            <flux:table.row>
                <flux:table.cell colspan="4" align="end" class="font-semibold">{{ __('Grand total') }}</flux:table.cell>
                <flux:table.cell align="end" class="font-semibold">{{ number_format((float) $order->grand_total, 2) }}</flux:table.cell>
            </flux:table.row>
        </flux:table.rows>
    </flux:table>

    @if ($order->notes)
        <flux:card>
            <flux:heading size="sm">{{ __('Notes') }}</flux:heading>
            <flux:text class="mt-1 whitespace-pre-line">{{ $order->notes }}</flux:text>
        </flux:card>
    @endif

    <flux:card class="space-y-3">
        <flux:heading size="sm">{{ __('Quotation, receipts and signed copy') }}</flux:heading>
        @if ($order->files->isNotEmpty())
            <div class="flex flex-wrap gap-2">
                @foreach ($order->files as $file)
                    <a href="{{ route('sales-orders.files.show', $file) }}" target="_blank" class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2 py-1 text-xs hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-700">
                        @if ($file->isImage())
                            <flux:icon.photo class="size-4" />
                        @else
                            <flux:icon.document class="size-4" />
                        @endif
                        <span class="font-medium">{{ $file->kindLabel() }}</span>
                        {{ \Illuminate\Support\Str::limit($file->original_name, 28) }}
                    </a>
                @endforeach
            </div>
        @else
            <flux:text size="sm">{{ __('Nothing uploaded yet.') }}</flux:text>
        @endif
        @can('sales.manage')
            @if ($order->status !== \App\Enums\SalesOrderStatus::Cancelled)
                <form wire:submit="upload" class="flex flex-wrap items-center gap-2">
                    <flux:select wire:model.live="fileKind" class="w-44">
                        @foreach (\App\Models\SalesOrder::FILE_KINDS as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <input type="file" wire:model="files" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx"
                        class="block text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
                    <flux:button size="sm" type="submit" wire:loading.attr="disabled" wire:target="files,upload">{{ __('Upload') }}</flux:button>
                    @error('files') <flux:text size="sm" class="text-red-600">{{ $message }}</flux:text> @enderror
                    @error('files.*') <flux:text size="sm" class="text-red-600">{{ $message }}</flux:text> @enderror
                </form>
            @endif
        @endcan
    </flux:card>

    <flux:modal name="send-back" class="w-full md:w-[32rem]">
        <form wire:submit="sendBack" class="space-y-5">
            <flux:heading size="lg">{{ __('Send back to Sales') }}</flux:heading>
            <flux:textarea wire:model="reason" rows="3" :label="__('What needs correcting')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Send back') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="cancel-order" class="w-full md:w-[32rem]">
        <form wire:submit="cancel" class="space-y-5">
            <flux:heading size="lg">{{ __('Cancel this order') }}</flux:heading>
            <flux:text>{{ __('The TR no. stays used. A 20% administration fee applies to cancelled orders.') }}</flux:text>
            <flux:textarea wire:model="reason" rows="3" :label="__('Reason')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep it') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Cancel order') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="confirmation" class="w-full md:w-[32rem]">
        <form wire:submit="saveConfirmation" class="space-y-5">
            <flux:heading size="lg">{{ __('Customer confirmation') }}</flux:heading>
            <flux:text>{{ __('Record who signed the form for the customer. Upload the signed copy below.') }}</flux:text>
            <flux:input wire:model="confirmed_by_name" :label="__('Confirmed by')" required />
            <flux:input wire:model="confirmed_at" type="date" :label="__('Date signed')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
