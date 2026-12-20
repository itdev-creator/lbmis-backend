<?php

use App\Enums\OutletStage;
use App\Models\Customer;
use App\Models\Franchisee;
use App\Models\Outlet;
use App\Models\PriceItem;
use App\Models\SalesCompany;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Sales\SalesOrderException;
use App\Services\Sales\SalesOrders;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Sales Confirmation Order (TR)')] class extends Component {
    use WithFileUploads;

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

    // Customer: picked from the customer database, then editable
    public string $customer_id = '';
    public string $customerSearch = '';
    public string $customer_name = '';
    public string $ic_number = '';
    public string $contact_no = '';
    public string $email = '';
    public string $outlet_address = '';

    public string $franchisee_id = '';
    public string $outlet_id = '';
    public string $sales_person_id = '';
    public string $notes = '';

    /** @var list<UploadedFile> */
    public array $receipts = [];

    /** @var list<UploadedFile> */
    public array $quotations = [];

    /** @var list<array{description: string, model: string, details: string, quantity: string, unit_price: string, standard: bool}> */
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
        $this->customer_id = (string) $order->customer_id;
        $this->customerSearch = (string) $order->customer?->name;
        $this->franchisee_id = (string) $order->franchisee_id;
        $this->outlet_id = (string) $order->outlet_id;
        $this->sales_person_id = (string) $order->sales_person_id;

        $saved = $order->items->map(fn ($item) => [
            'description' => $item->description,
            'model' => (string) $item->model,
            'details' => (string) $item->details,
            'quantity' => (string) $item->quantity,
            'unit_price' => $item->unit_price,
            'standard' => false,
        ])->all();

        $this->items = $this->standardRows(array_values($saved));
    }

    /**
     * The price list's rows, filled from saved items where they match, then the other saved
     * rows, then one empty "Other" row.
     *
     * @param  list<array{description: string, model: string, details: string, quantity: string, unit_price: string, standard: bool}>  $saved
     * @return list<array{description: string, model: string, details: string, quantity: string, unit_price: string, standard: bool}>
     */
    private function standardRows(array $saved): array
    {
        $rows = [];
        foreach ($this->priceItems as $priceItem) {
            $match = null;
            foreach ($saved as $i => $row) {
                if ($row['description'] === $priceItem->description) {
                    $match = $row;
                    unset($saved[$i]);
                    break;
                }
            }

            $rows[] = [
                'description' => $priceItem->description,
                'model' => $match['model'] ?? '',
                'details' => $match['details'] ?? '',
                'quantity' => $match['quantity'] ?? '',
                'unit_price' => $match['unit_price'] ?? '',
                'standard' => true,
            ];
        }

        foreach ($saved as $row) {
            $rows[] = ['standard' => false] + $row;
        }

        $rows[] = $this->blankRow();

        return $rows;
    }

    /**
     * @return array{description: string, model: string, details: string, quantity: string, unit_price: string, standard: bool}
     */
    private function blankRow(): array
    {
        return ['description' => '', 'model' => '', 'details' => '', 'quantity' => '', 'unit_price' => '', 'standard' => false];
    }

    /**
     * Active price list rows with their active models.
     *
     * @return Collection<int, PriceItem>
     */
    #[Computed]
    public function priceItems(): Collection
    {
        return PriceItem::query()
            ->where('is_active', true)
            ->with(['models' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * When a model or a standard row's quantity is chosen, its price comes from the price list.
     */
    public function updatedItems(mixed $value, string $key): void
    {
        [$index, $field] = array_pad(explode('.', $key, 2), 2, '');
        $row = $this->items[(int) $index] ?? null;
        if ($row === null || ! $row['standard']) {
            return;
        }

        $priceItem = $this->priceItems->firstWhere('description', $row['description']);
        if ($priceItem === null) {
            return;
        }

        if ($field === 'model') {
            $model = $priceItem->models->firstWhere('model', (string) $value);
            $this->items[(int) $index]['unit_price'] = $model?->unit_price ?? '';
        } elseif ($field === 'quantity' && $row['unit_price'] === '' && $priceItem->models->isEmpty() && (float) $priceItem->unit_price > 0) {
            $this->items[(int) $index]['unit_price'] = $priceItem->unit_price;
        }
    }

    public function addRow(): void
    {
        $this->items[] = $this->blankRow();
    }

    public function removeRow(int $index): void
    {
        if (isset($this->items[$index]) && ! $this->items[$index]['standard']) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
        }
    }

    // ---- Customer ----------------------------------------------------------------------

    /**
     * @return Collection<int, Customer>
     */
    #[Computed]
    public function customerMatches(): Collection
    {
        $term = trim($this->customerSearch);
        if (mb_strlen($term) < 2 || $this->customer_id !== '') {
            return new Collection;
        }

        return Customer::query()
            ->where(fn ($q) => $q->whereLike('name', "%{$term}%")->orWhereLike('id_number', "%{$term}%")
                ->orWhereLike('phone', "%{$term}%")->orWhereLike('email', "%{$term}%"))
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    public function updatedCustomerSearch(): void
    {
        // Typing again starts a new search.
        $this->customer_id = '';
    }

    /**
     * Fills the payment and customer details from the customer database.
     */
    public function pickCustomer(int $id): void
    {
        $customer = Customer::query()->findOrFail($id);

        $this->customer_id = (string) $customer->id;
        $this->customerSearch = $customer->name;
        $this->received_from = $customer->name;
        $this->customer_name = $customer->name;
        $this->ic_number = (string) $customer->id_number;
        $this->contact_no = (string) $customer->phone;
        $this->email = (string) $customer->email;

        // A customer with one company: link it straight away.
        $companies = $customer->franchisees()->pluck('franchisees.id');
        if ($companies->count() === 1) {
            $this->franchisee_id = (string) $companies->first();
        }

        unset($this->customerMatches, $this->franchisees, $this->outlets);
    }

    public function clearCustomer(): void
    {
        $this->reset(['customer_id', 'customerSearch']);
    }

    // ---- Lists -------------------------------------------------------------------------

    /**
     * @return Collection<int, SalesCompany>
     */
    #[Computed]
    public function companies(): Collection
    {
        return SalesCompany::query()->where('is_active', true)->orderBy('id')->get();
    }

    /**
     * The picked customer's franchisees, or all of them.
     *
     * @return Collection<int, Franchisee>
     */
    #[Computed]
    public function franchisees(): Collection
    {
        return Franchisee::query()
            ->where('is_active', true)
            ->when($this->customer_id !== '', fn ($q) => $q->whereHas('customers', fn ($q) => $q->where('customers.id', (int) $this->customer_id)))
            ->orderBy('company_name')
            ->get();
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
        return User::query()->where('is_active', true)->staff()->orderBy('name')->get();
    }

    #[Computed]
    public function salesPerson(): ?User
    {
        return $this->sales_person_id !== '' ? $this->salesPeople->firstWhere('id', (int) $this->sales_person_id) : null;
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

    // ---- Save --------------------------------------------------------------------------

    public function save(SalesOrders $orders, bool $submit = false): void
    {
        Gate::authorize('sales.manage');

        $staffIds = User::query()->staff()->pluck('id')->map(fn ($id) => (string) $id)->all();

        $validated = $this->validate([
            'sales_company_id' => ['required', 'integer', Rule::exists('sales_companies', 'id')->where('is_active', true)],
            'order_date' => ['required', 'date'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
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
            'sales_person_id' => ['nullable', Rule::in($staffIds)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receipts' => ['array', 'max:10'],
            'receipts.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
            'quotations' => ['array', 'max:5'],
            'quotations.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf,doc,docx,xls,xlsx'],
            'items' => ['array', 'max:80'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.model' => ['nullable', 'string', 'max:50'],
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
            'customer_id' => $id('customer_id'),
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
            'model' => $item['model'] ?? null,
            'details' => $item['details'] ?? null,
            'quantity' => (int) ($item['quantity'] ?? 0),
            'unit_price' => is_numeric($item['unit_price'] ?? null) ? $item['unit_price'] : 0,
        ], $this->items);

        /** @var User $user */
        $user = Auth::user();

        try {
            $order = $orders->saveDraft($this->salesOrder, $data, array_values($items), $user);
            $orders->attach($order, array_values($this->receipts), $user, 'receipt');
            $orders->attach($order, array_values($this->quotations), $user, 'quotation');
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
    @php
        $totals = $this->totals;
        $models = $this->priceItems->mapWithKeys(fn ($p) => [$p->description => $p->models])->all();
    @endphp
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:link :href="route('sales-orders.index')" wire:navigate class="text-sm">{{ __('Sales Confirmation Orders') }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-1">
                {{ $salesOrder ? __('Edit :no', ['no' => $salesOrder->displayNo()]) : __('Sales Confirmation Order (TR)') }}
            </flux:heading>
            <flux:text class="mt-1">{{ __('Save it as a draft, then submit it for the sales manager to approve.') }}</flux:text>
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
            <div>
                <flux:text size="sm" class="mb-1 font-medium">{{ __('Quotation document (reference)') }}</flux:text>
                <input type="file" wire:model="quotations" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx" class="block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
                @error('quotations.*') <flux:text size="sm" class="mt-1 text-red-600">{{ $message }}</flux:text> @enderror
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Deposit payment received') }}</flux:heading>
            <div class="relative">
                <flux:input wire:model.live.debounce.300ms="customerSearch" icon="magnifying-glass" :label="__('Received from (customer)')" :placeholder="__('Search customer by name, IC, phone or email')" />
                @if ($customer_id !== '')
                    <div class="mt-1 flex items-center gap-2 text-sm">
                        <flux:badge size="sm" color="green">{{ __('Customer picked') }}</flux:badge>
                        <flux:button size="xs" variant="ghost" wire:click="clearCustomer">{{ __('Change') }}</flux:button>
                    </div>
                @elseif ($this->customerMatches->isNotEmpty())
                    <div class="absolute z-10 mt-1 w-full rounded-lg border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
                        @foreach ($this->customerMatches as $match)
                            <button type="button" wire:click="pickCustomer({{ $match->id }})" class="block w-full px-3 py-2 text-start text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700">
                                {{ $match->name }} <span class="text-zinc-500">{{ $match->id_number ?? $match->phone }}</span>
                            </button>
                        @endforeach
                    </div>
                @elseif (mb_strlen(trim($customerSearch)) >= 2)
                    <flux:text size="sm" class="mt-1">
                        {{ __('No customer found.') }}
                        @can('customers.manage')
                            <flux:link :href="route('admin.customers')" target="_blank">{{ __('Add them on the Customers page') }}</flux:link>
                        @endcan
                    </flux:text>
                @endif
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <flux:input wire:model="received_from" :label="__('Name on the payment')" />
                <flux:input wire:model="amount_received" type="number" step="0.01" min="0" :label="__('Amount (RM)')" />
                <flux:select wire:model.live="payment_method" :label="__('Payment by')" :placeholder="__('Choose...')">
                    @foreach (\App\Models\SalesOrder::PAYMENT_METHODS as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="payment_reference" :label="__('Cheque no. or payment reference')" />
            </div>
            <div>
                <flux:text size="sm" class="mb-1 font-medium">{{ __('Payment receipt') }}</flux:text>
                <input type="file" wire:model="receipts" multiple accept="image/*,.pdf" class="block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
                <div wire:loading wire:target="receipts,quotations" class="mt-1 text-sm text-zinc-500">{{ __('Uploading...') }}</div>
                @error('receipts.*') <flux:text size="sm" class="mt-1 text-red-600">{{ $message }}</flux:text> @enderror
            </div>
        </flux:card>

        <flux:card class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Being payment of deposit for the following') }}</flux:heading>
                <flux:text size="sm">{{ __('Pick the model where there is one: its price fills in. Fill in the quantity for each item ordered; rows left empty are not saved.') }}</flux:text>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[48rem] text-sm">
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
                            @php
                                $lineTotal = (is_numeric($item['quantity']) ? (int) $item['quantity'] : 0) * (is_numeric($item['unit_price']) ? (float) $item['unit_price'] : 0);
                                $rowModels = $item['standard'] ? ($models[$item['description']] ?? collect()) : collect();
                            @endphp
                            <tr class="border-b border-zinc-100 dark:border-zinc-800" wire:key="item-{{ $i }}">
                                <td class="py-1 pe-2">
                                    @if ($item['standard'])
                                        <span>{{ $item['description'] }}</span>
                                    @else
                                        <flux:input size="sm" wire:model="items.{{ $i }}.description" :placeholder="__('Other item')" />
                                    @endif
                                </td>
                                <td class="px-2 py-1">
                                    <div class="flex gap-2">
                                        @if ($rowModels->isNotEmpty())
                                            <select wire:model.live="items.{{ $i }}.model" class="w-32 rounded-md border border-zinc-200 bg-white px-2 py-1 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                                                <option value="">{{ __('Model...') }}</option>
                                                @foreach ($rowModels as $m)
                                                    <option value="{{ $m->model }}">{{ $m->model }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                        <flux:input size="sm" wire:model="items.{{ $i }}.details" :placeholder="$rowModels->isNotEmpty() ? __('Other details') : ''" />
                                    </div>
                                </td>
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
            <div>
                <flux:heading size="lg">{{ __('Customer\'s details') }}</flux:heading>
                <flux:text size="sm">{{ __('Filled in from the customer picked above; change them here if needed.') }}</flux:text>
            </div>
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
                <flux:select wire:model.live="franchisee_id" :label="__('Franchisee (optional)')" :placeholder="__('Not linked yet')">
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
                <div>
                    <flux:select wire:model.live="sales_person_id" :label="__('Order taken by (sales person)')">
                        @foreach ($this->salesPeople as $person)
                            <flux:select.option :value="(string) $person->id">{{ $person->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @if ($this->salesPerson)
                        <flux:text size="sm" class="mt-1">
                            {{ $this->salesPerson->phone ?? __('No phone') }} · {{ $this->salesPerson->email }}
                            @if ($this->salesPerson->department) · {{ $this->salesPerson->department->name }} @endif
                        </flux:text>
                    @endif
                </div>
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
