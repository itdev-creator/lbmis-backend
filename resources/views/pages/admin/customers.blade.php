<?php

use App\Models\Customer;
use App\Services\Customers\CustomerAccounts;
use App\Services\Customers\CustomerException;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Customers')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    // New customer form
    public string $name = '';
    public string $id_type = 'mykad';
    public string $id_number = '';
    public string $email = '';
    public string $phone = '';
    public string $address = '';
    public bool $sendLogin = true;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    #[Computed]
    public function customers(): LengthAwarePaginator
    {
        return Customer::query()
            ->with(['franchisees', 'user'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$this->search}%")
                ->orWhereLike('email', "%{$this->search}%")
                ->orWhereLike('id_number', "%{$this->search}%")
                ->orWhereLike('phone', "%{$this->search}%")))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderBy('name')
            ->paginate(25);
    }

    public function create(): void
    {
        Gate::authorize('customers.manage');
        $this->resetValidation();
        $this->reset(['name', 'id_type', 'id_number', 'email', 'phone', 'address', 'sendLogin']);
        Flux::modal('customer-form')->show();
    }

    public function save(CustomerAccounts $accounts): void
    {
        Gate::authorize('customers.manage');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'id_type' => ['required', Rule::in(array_keys(Customer::ID_TYPES))],
            'id_number' => ['nullable', 'string', 'max:30', 'unique:customers,id_number'],
            'email' => [$this->sendLogin ? 'required' : 'nullable', 'email', 'max:255', 'unique:customers,email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);

        // Customers created by staff are verified.
        $customer = Customer::query()->create(array_map(fn ($v) => $v === '' ? null : $v, $validated) + [
            'status' => Customer::VERIFIED,
            'verified_by' => Auth::id(),
            'verified_at' => now(),
            'created_by' => Auth::id(),
        ]);

        if ($this->sendLogin) {
            try {
                $accounts->invite($customer);
            } catch (CustomerException $e) {
                Flux::toast(variant: 'warning', text: $e->getMessage());
            }
        }

        Flux::modal('customer-form')->close();
        $this->redirectRoute('admin.customers.show', ['customer' => $customer->id], navigate: true);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Customers') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Franchise owners, directors and partners. Customers sign in to LBMIS; one customer can belong to several franchisees.') }}</flux:text>
        </div>
        @can('customers.manage')
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New customer') }}</flux:button>
        @endcan
    </div>

    <div class="grid gap-3 md:grid-cols-4">
        <div class="md:col-span-3">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name, email, IC or phone')" />
        </div>
        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('All') }}</flux:select.option>
            <flux:select.option value="pending">{{ __('Waiting for verification') }}</flux:select.option>
            <flux:select.option value="verified">{{ __('Verified') }}</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->customers">
        <flux:table.columns>
            <flux:table.column>{{ __('Customer') }}</flux:table.column>
            <flux:table.column>{{ __('Contact') }}</flux:table.column>
            <flux:table.column>{{ __('Franchisees') }}</flux:table.column>
            <flux:table.column>{{ __('Login') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->customers as $customer)
                <flux:table.row :key="$customer->id">
                    <flux:table.cell>
                        <flux:link :href="route('admin.customers.show', $customer)" wire:navigate class="font-medium">{{ $customer->name }}</flux:link>
                        <flux:text size="sm">{{ $customer->id_number ?? '—' }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell>{{ $customer->email ?? '—' }}<flux:text size="sm">{{ $customer->phone }}</flux:text></flux:table.cell>
                    <flux:table.cell>{{ $customer->franchisees->pluck('company_name')->join(', ') ?: '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $customer->user ? __('Yes') : __('No') }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$customer->isVerified() ? 'green' : 'amber'">{{ $customer->isVerified() ? __('Verified') : __('Pending') }}</flux:badge>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5"><flux:text>{{ __('No customers yet.') }}</flux:text></flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @can('customers.manage')
        <flux:modal name="customer-form" class="w-full md:w-[36rem]">
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ __('New customer') }}</flux:heading>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="md:col-span-2"><flux:input wire:model="name" :label="__('Full name (as in IC)')" required /></div>
                    <flux:select wire:model.live="id_type" :label="__('ID type')">
                        @foreach (\App\Models\Customer::ID_TYPES as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="id_number" :label="__('IC / passport no.')" />
                    <flux:input wire:model="email" type="email" :label="__('Email (their login)')" />
                    <flux:input wire:model="phone" :label="__('Phone')" />
                    <div class="md:col-span-2"><flux:textarea wire:model="address" rows="2" :label="__('Address')" /></div>
                    <div class="md:col-span-2"><flux:switch wire:model.live="sendLogin" :label="__('Email them a link to set their password')" /></div>
                </div>
                <flux:text size="sm">{{ __('Upload their IC on the next page, then link them to their franchisees.') }}</flux:text>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
