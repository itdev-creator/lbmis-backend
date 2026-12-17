<?php

use App\Enums\OutletStage;
use App\Models\Franchisee;
use App\Models\Outlet;
use App\Models\SalesCompany;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Sales\SalesOrderException;
use App\Services\Sales\SalesOrders;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('TR form')] class extends Component {
    public ?SalesOrder $salesOrder = null;

    // All values are kept as text, the way the browser sends them; they are converted on save.
    public string $sales_company_id = '';
    public string $order_date = '';
    public string $received_from = '';
    public string $payment_method = '';
    public string $payment_reference = '';
    public string $amount_received = '';
    public string $quotation_ref = '';
    public string $sst_rate = '';

    public string $customer_name = '';
    public string $ic_number = '';
    public string $contact_no = '';
    public string $email = '';
    public string $outlet_address = '';
    public string $franchisee_id = '';
    public string $outlet_id = '';
    public string $sales_person_id = '';
    public string $notes = '';

    /** @var list<array{description: string, details: string, quantity: string, unit_price: string, standard: bool}> */
    public array $items = [];

    public function mount(?SalesOrder $salesOrder = null): void
    {
        Gate::authorize('sales.manage');

        if ($salesOrder !== null && $salesOrder->exists) {
            abort_unless($salesOrder->isEditable(), 403, __('Only a draft can be changed.'));
            $this->fillFrom($salesOrder);

            return;
        }

        $this->order_date = today()->toDateString();
        $this->sst_rate = number_format((float) config('lbmis.sales.sst_rate', 0), 2, '.', '');
        $this->sales_person_id = (string) Auth::id();
        $this->sales_company_id = (string) (SalesCompany::query()->where('is_active', true)->orderBy('id')->value('id') ?? '');
        $this->items = $this->standardRows([]);
    }

    private function fillFrom(SalesOrder $order): void
    {
        $this->salesOrder = $order;

        foreach ([
            'received_from', 'payment_method', 'payment_reference', 'quotation_ref', 'customer_name',
            'ic_number', 'contact_no', 'email', 'outlet_address', 'notes',
        ] as $field) {
            $this->{$field} = (string) $order->{$field};
        }

        $this->sales_company_id = (string) $order->sales_company_id;
        $this->order_date = $order->order_date->toDateString();
        $this->amount_received = (float) $order->amount_received > 0 ? $order->amount_received : '';
        $this->sst_rate = $order->sst_rate;
        $this->franchisee_id = (string) $order->franchisee_id;
        $this->outlet_id = (string) $order->outlet_id;
        $this->sales_person_id = (string) $order->sales_person_id;

        $saved = $order->items->map(fn ($item) => [
            'description' => $item->description,
            'details' => (string) $item->details,
            'quantity' => (string) $item->quantity,
            'unit_price' => $item->unit_price,
            'standard' => false,
        ])->all();

        $this->items = $this->standardRows(array_values($saved));
    }

    /**
     * The paper form's printed rows, filled from saved items where they match, then the
     * other saved rows, then one empty "Other" row.
     *
     * @param  list<array{description: string, details: string, quantity: string, unit_price: string, standard: bool}>  $saved
     * @return list<array{description: string, details: string, quantity: string, unit_price: string, standard: bool}>
     */
    private function standardRows(array $saved): array
    {
        $rows = [];
        foreach ((array) config('lbmis.sales.standard_items', []) as $description) {
            $match = null;
            foreach ($saved as $i => $row) {
                if ($row['description'] === $description) {
                    $match = $row;
                    unset($saved[$i]);
                    break;
                }
            }

            $rows[] = [
                'description' => (string) $description,
                'details' => $match['details'] ?? '',
                'quantity' => $match['quantity'] ?? '',
                'unit_price' => $match['unit_price'] ?? '',
                'standard' => true,
            ];
        }

        foreach ($saved as $row) {
            $rows[] = ['standard' => false] + $row;
        }

        $rows[] = ['description' => '', 'details' => '', 'quantity' => '', 'unit_price' => '', 'standard' => false];

        return $rows;
    }

    public function addRow(): void
    {
        $this->items[] = ['description' => '', 'details' => '', 'quantity' => '', 'unit_price' => '', 'standard' => false];
    }

    public function removeRow(int $index): void
    {
        if (isset($this->items[$index]) && ! $this->items[$index]['standard']) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
        }
    }

    /**
     * @return array{gross_total: string, sst_rate: string, sst_amount: string, grand_total: string}
     */
    #[Computed]
    public function totals(): array
    {
        $rows = [];
        foreach ($this->items as $item) {
            $quantity = is_numeric($item['quantity']) ? (int) $item['quantity'] : 0;
            $price = is_numeric($item['unit_price']) ? $item['unit_price'] : 0;
            $rows[] = ['total' => SalesOrders::fromSen(SalesOrders::toSen($price) * max($quantity, 0))];
        }

        return SalesOrders::totals($rows, is_numeric($this->sst_rate) ? (float) $this->sst_rate : 0.0);
    }

    /**
     * @return Collection<int, SalesCompany>
     */
    #[Computed]
    public function companies(): Collection
    {
        return SalesCompany::query()->where('is_active', true)->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Franchisee>
     */
    #[Computed]
    public function franchisees(): Collection
    {
        return Franchisee::query()->where('is_active', true)->orderBy('company_name')->get();
    }

    /**
     * Outlets not open yet: a TR form books a new outlet.
     *
     * @return Collection<int, Outlet>
     */
    #[Computed]
    public function outlets(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return Outlet::query()
            ->visibleTo($user)
            ->whereIn('stage', [OutletStage::Pipeline, OutletStage::Opening])
            ->when($this->franchisee_id !== '', fn ($q) => $q->where('franchisee_id', (int) $this->franchisee_id))
            ->orderBy('code')
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function salesPeople(): Collection
    {
        return User::query()->where('is_active', true)->whereNull('franchisee_id')->orderBy('name')->get();
    }

    public function save(SalesOrders $orders, bool $submit = false): void
    {
        Gate::authorize('sales.manage');

        $validated = $this->validate([
            'sales_company_id' => ['required', 'integer', Rule::exists('sales_companies', 'id')->where('is_active', true)],
            'order_date' => ['required', 'date'],
            'received_from' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['nullable', Rule::in(array_keys(SalesOrder::PAYMENT_METHODS))],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'amount_received' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'quotation_ref' => ['nullable', 'string', 'max:60'],
            'sst_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'customer_name' => ['required', 'string', 'max:255'],
            'ic_number' => ['nullable', 'string', 'max:30'],
            'contact_no' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'outlet_address' => ['nullable', 'string', 'max:1000'],
            'franchisee_id' => ['nullable', 'integer', 'exists:franchisees,id'],
            'outlet_id' => ['nullable', 'integer', 'exists:outlets,id'],
            'sales_person_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('franchisee_id')],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['array', 'max:60'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.details' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
        ], [
            'items.*.quantity.integer' => __('Quantity must be a whole number.'),
            'items.*.unit_price.numeric' => __('Unit price must be a number.'),
        ]);

        $nullable = fn (string $key) => ($validated[$key] ?? '') === '' ? null : $validated[$key];
        $id = fn (string $key) => ($validated[$key] ?? '') === '' ? null : (int) $validated[$key];

        $data = [
            'sales_company_id' => (int) $validated['sales_company_id'],
            'order_date' => $validated['order_date'],
            'received_from' => $nullable('received_from'),
            'payment_method' => $nullable('payment_method'),
            'payment_reference' => $nullable('payment_reference'),
            'amount_received' => $nullable('amount_received') ?? 0,
            'quotation_ref' => $nullable('quotation_ref'),
            'sst_rate' => $validated['sst_rate'],
            'customer_name' => $validated['customer_name'],
            'ic_number' => $nullable('ic_number'),
            'contact_no' => $nullable('contact_no'),
            'email' => $nullable('email'),
            'outlet_address' => $nullable('outlet_address'),
            'franchisee_id' => $id('franchisee_id'),
            'outlet_id' => $id('outlet_id'),
            'sales_person_id' => $id('sales_person_id'),
            'notes' => $nullable('notes'),
        ];

        $items = array_map(fn (array $item) => [
            'description' => (string) ($item['description'] ?? ''),
            'details' => $item['details'] ?? null,
            'quantity' => (int) ($item['quantity'] ?? 0),
            'unit_price' => is_numeric($item['unit_price'] ?? null) ? $item['unit_price'] : 0,
        ], $this->items);

        /** @var User $user */
        $user = Auth::user();

        try {
            $order = $orders->saveDraft($this->salesOrder, $data, array_values($items), $user);
            if ($submit) {
                $orders->submit($order, $user);
            }
        } catch (SalesOrderException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        session()->flash('status', $submit ? __('Submitted as :no. Waiting for the sales manager.', ['no' => $order->tr_no]) : __('Draft saved.'));
        $this->redirectRoute('sales-orders.show', ['salesOrder' => $order->id], navigate: true);
    }

    public function saveAndSubmit(SalesOrders $orders): void
    {
        $this->save($orders, true);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    @php($totals = $this->totals)
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:link :href="route('sales-orders.index')" wire:navigate class="text-sm">{{ __('TR forms') }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-1">
                {{ $salesOrder ? __('Edit :no', ['no' => $salesOrder->displayNo()]) : __('New TR form') }}
            </flux:heading>
            <flux:text class="mt-1">{{ __('Sales Confirmation Order. Save it as a draft, then submit it for the sales manager to approve.') }}</flux:text>
        </div>
    </div>

    @if ($salesOrder?->return_reason)
        <flux:callout icon="arrow-uturn-left" variant="warning" :heading="__('Sent back by the sales manager')">
            <flux:callout.text>{{ $salesOrder->return_reason }}</flux:callout.text>
        </flux:callout>
    @endif

    @error('form')
        <flux:callout icon="exclamation-triangle" variant="danger">
            <flux:callout.text>{{ $message }}</flux:callout.text>
        </flux:callout>
    @enderror

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Booking') }}</flux:heading>
            <div class="grid gap-4 md:grid-cols-3">
                <flux:select wire:model.live="sales_company_id" :label="__('Brand booked (issuing company)')">
                    @foreach ($this->companies as $company)
                        <flux:select.option :value="(string) $company->id">{{ $company->booking_label }} — {{ $company->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="order_date" type="date" :label="__('Date')" required />
                <flux:input wire:model="quotation_ref" :label="__('Quotation ref.')" />
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Payment received') }}</flux:heading>
            <div class="grid gap-4 md:grid-cols-2">
                <flux:input wire:model="received_from" :label="__('Received from')" />
                <flux:input wire:model="amount_received" type="number" step="0.01" min="0" :label="__('Amount (RM)')" />
                <flux:select wire:model.live="payment_method" :label="__('Payment by')" :placeholder="__('Choose...')">
                    @foreach (\App\Models\SalesOrder::PAYMENT_METHODS as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="payment_reference" :label="__('Cheque no. or payment reference')" />
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Being payment of deposit for the following') }}</flux:heading>
                <flux:text size="sm">{{ __('Fill in quantity and unit price for each item ordered. Rows left empty are not saved.') }}</flux:text>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[44rem] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-start dark:border-zinc-700">
                            <th class="py-2 pe-2 text-start font-medium">{{ __('Description') }}</th>
                            <th class="px-2 py-2 text-start font-medium">{{ __('Details of order') }}</th>
                            <th class="w-24 px-2 py-2 text-end font-medium">{{ __('Quantity') }}</th>
                            <th class="w-36 px-2 py-2 text-end font-medium">{{ __('Unit price (RM)') }}</th>
                            <th class="w-32 px-2 py-2 text-end font-medium">{{ __('Total (RM)') }}</th>
                            <th class="w-8"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $i => $item)
                            @php($lineTotal = (is_numeric($item['quantity']) ? (int) $item['quantity'] : 0) * (is_numeric($item['unit_price']) ? (float) $item['unit_price'] : 0))
                            <tr class="border-b border-zinc-100 dark:border-zinc-800" wire:key="item-{{ $i }}">
                                <td class="py-1 pe-2">
                                    @if ($item['standard'])
                                        <span>{{ $item['description'] }}</span>
                                    @else
                                        <flux:input size="sm" wire:model="items.{{ $i }}.description" :placeholder="__('Other item')" />
                                    @endif
                                </td>
                                <td class="px-2 py-1"><flux:input size="sm" wire:model="items.{{ $i }}.details" /></td>
                                <td class="px-2 py-1"><flux:input size="sm" type="number" min="0" step="1" class="text-end" wire:model.live.blur="items.{{ $i }}.quantity" /></td>
                                <td class="px-2 py-1"><flux:input size="sm" type="number" min="0" step="0.01" class="text-end" wire:model.live.blur="items.{{ $i }}.unit_price" /></td>
                                <td class="px-2 py-1 text-end tabular-nums">{{ $lineTotal > 0 ? number_format($lineTotal, 2) : '' }}</td>
                                <td class="py-1 text-end">
                                    @unless ($item['standard'])
                                        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeRow({{ $i }})" />
                                    @endunless
                                </td>
                            </tr>
                            @error("items.$i.quantity") <tr><td colspan="6" class="pb-1 text-xs text-red-600">{{ $message }}</td></tr> @enderror
                            @error("items.$i.unit_price") <tr><td colspan="6" class="pb-1 text-xs text-red-600">{{ $message }}</td></tr> @enderror
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6" class="pt-2"><flux:button size="sm" variant="ghost" icon="plus" wire:click="addRow">{{ __('Add another item') }}</flux:button></td>
                        </tr>
                        <tr>
                            <td colspan="3"></td>
                            <td class="px-2 py-1 text-end font-medium">{{ __('Gross total') }}</td>
                            <td class="px-2 py-1 text-end tabular-nums">{{ number_format((float) $totals['gross_total'], 2) }}</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="3"></td>
                            <td class="px-2 py-1 text-end">
                                <div class="flex items-center justify-end gap-1">
                                    <span class="font-medium">{{ __('SST') }}</span>
                                    <flux:input size="sm" type="number" min="0" max="100" step="0.01" class="w-20 text-end" wire:model.live.blur="sst_rate" />
                                    <span>%</span>
                                </div>
                            </td>
                            <td class="px-2 py-1 text-end tabular-nums">{{ number_format((float) $totals['sst_amount'], 2) }}</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="3"></td>
                            <td class="px-2 py-1 text-end font-semibold">{{ __('Grand total') }}</td>
                            <td class="px-2 py-1 text-end font-semibold tabular-nums">{{ number_format((float) $totals['grand_total'], 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Customer\'s details') }}</flux:heading>
            <div class="grid gap-4 md:grid-cols-2">
                <flux:input wire:model="customer_name" :label="__('Name')" required />
                <flux:input wire:model="ic_number" :label="__('IC number')" />
                <flux:input wire:model="contact_no" :label="__('Contact no.')" />
                <flux:input wire:model="email" type="email" :label="__('Email')" />
                <div class="md:col-span-2">
                    <flux:textarea wire:model="outlet_address" rows="2" :label="__('Outlet address')" />
                </div>
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Link and sign-off') }}</flux:heading>
                <flux:text size="sm">{{ __('Link the outlet so the opening\'s "Record the TR form" task completes itself when this is approved.') }}</flux:text>
            </div>
            <div class="grid gap-4 md:grid-cols-3">
                <flux:select wire:model.live="franchisee_id" :label="__('Franchisee company (optional)')" :placeholder="__('Not linked yet')">
                    <flux:select.option value="">{{ __('Not linked yet') }}</flux:select.option>
                    @foreach ($this->franchisees as $franchisee)
                        <flux:select.option :value="(string) $franchisee->id">{{ $franchisee->company_name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="outlet_id" :label="__('Outlet (optional)')" :placeholder="__('Not linked yet')">
                    <flux:select.option value="">{{ __('Not linked yet') }}</flux:select.option>
                    @foreach ($this->outlets as $outlet)
                        <flux:select.option :value="(string) $outlet->id">{{ $outlet->code }} · {{ $outlet->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="sales_person_id" :label="__('Order taken by (sales person)')">
                    @foreach ($this->salesPeople as $person)
                        <flux:select.option :value="(string) $person->id">{{ $person->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="md:col-span-3">
                    <flux:textarea wire:model="notes" rows="2" :label="__('Notes')" />
                </div>
            </div>
        </flux:card>

        <div class="flex flex-wrap justify-end gap-2">
            <flux:button :href="$salesOrder ? route('sales-orders.show', $salesOrder) : route('sales-orders.index')" wire:navigate variant="ghost">{{ __('Cancel') }}</flux:button>
            <flux:button type="submit" wire:loading.attr="disabled">{{ __('Save draft') }}</flux:button>
            <flux:button variant="primary" wire:click="saveAndSubmit" wire:loading.attr="disabled" wire:confirm="{{ __('Submit for approval? It gets its TR no. and can no longer be changed unless the sales manager sends it back.') }}">{{ __('Save and submit') }}</flux:button>
        </div>
    </form>
</div>
