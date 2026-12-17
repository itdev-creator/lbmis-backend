<?php

use App\Models\SalesCompany;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Sales companies')] class extends Component {
    public ?int $editingId = null;
    public string $booking_label = '';
    public string $name = '';
    public string $registration_no = '';
    public string $address = '';
    public string $phone = '';
    public string $website = '';
    public string $bank_payee = '';
    public string $bank_accounts = '';
    public string $tr_prefix = '';
    public string $next_tr_number = '1';
    public bool $is_active = true;

    /**
     * @return Collection<int, SalesCompany>
     */
    #[Computed]
    public function companies(): Collection
    {
        return SalesCompany::query()->withCount('salesOrders')->orderBy('id')->get();
    }

    public function edit(int $id): void
    {
        Gate::authorize('sales.settings');
        $company = SalesCompany::query()->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $company->id;
        foreach (['booking_label', 'name', 'registration_no', 'address', 'phone', 'website', 'bank_payee', 'bank_accounts', 'tr_prefix'] as $field) {
            $this->{$field} = (string) $company->{$field};
        }
        $this->next_tr_number = (string) $company->next_tr_number;
        $this->is_active = $company->is_active;

        Flux::modal('company-form')->show();
    }

    public function save(): void
    {
        Gate::authorize('sales.settings');
        abort_if($this->editingId === null, 404);

        $validated = $this->validate([
            'booking_label' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:255'],
            'registration_no' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'string', 'max:255'],
            'bank_payee' => ['nullable', 'string', 'max:255'],
            'bank_accounts' => ['nullable', 'string', 'max:1000'],
            'tr_prefix' => ['required', 'string', 'max:10', 'alpha_num', Rule::unique('sales_companies', 'tr_prefix')->ignore($this->editingId)],
            'next_tr_number' => ['required', 'integer', 'min:1', 'max:999999'],
            'is_active' => ['boolean'],
        ]);

        $data = array_map(fn ($value) => $value === '' ? null : $value, $validated);
        $data['tr_prefix'] = strtoupper((string) $validated['tr_prefix']);
        $data['next_tr_number'] = (int) $validated['next_tr_number'];

        SalesCompany::query()->findOrFail($this->editingId)->update($data);

        Flux::modal('company-form')->close();
        Flux::toast(variant: 'success', text: __('Company saved.'));
        unset($this->companies);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Sales companies') }}</flux:heading>
        <flux:text class="mt-1">{{ __('The company that issues the TR form for each brand, with its bank details and TR numbering.') }}</flux:text>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Brand booked') }}</flux:table.column>
            <flux:table.column>{{ __('Company') }}</flux:table.column>
            <flux:table.column>{{ __('Next TR no.') }}</flux:table.column>
            <flux:table.column>{{ __('Bank details') }}</flux:table.column>
            <flux:table.column>{{ __('TR forms') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($this->companies as $company)
                <flux:table.row :key="$company->id">
                    <flux:table.cell class="font-medium">{{ $company->booking_label }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $company->name }}
                        @if ($company->registration_no) <flux:text size="sm">{{ $company->registration_no }}</flux:text> @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $company->formatTrNo($company->next_tr_number) }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($company->bankAccountLines())
                            {{ count($company->bankAccountLines()) }} {{ __('account(s)') }}
                        @else
                            <flux:badge size="sm" color="amber">{{ __('Not filled in') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $company->sales_orders_count }}</flux:table.cell>
                    <flux:table.cell class="text-end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $company->id }})">{{ __('Edit') }}</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal name="company-form" class="w-full md:w-[40rem]">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ __('Edit company') }}</flux:heading>
            <div class="grid gap-4 md:grid-cols-2">
                <flux:input wire:model="booking_label" :label="__('Brand booked')" required />
                <flux:input wire:model="name" :label="__('Company name')" required />
                <flux:input wire:model="registration_no" :label="__('Registration no.')" />
                <flux:input wire:model="phone" :label="__('Phone')" />
                <div class="md:col-span-2"><flux:textarea wire:model="address" rows="2" :label="__('Address')" /></div>
                <flux:input wire:model="website" :label="__('Website')" />
                <flux:input wire:model="bank_payee" :label="__('Payment payable to')" />
                <div class="md:col-span-2">
                    <flux:textarea wire:model="bank_accounts" rows="2" :label="__('Bank accounts, one per line')" :placeholder="__('e.g. Hong Leong Bank Berhad 1234-5678-90')" />
                </div>
                <flux:input wire:model="tr_prefix" :label="__('TR no. prefix')" required />
                <flux:input wire:model="next_tr_number" type="number" min="1" :label="__('Next TR number')" :description="__('Set this to carry on from the paper forms.')" required />
                <flux:switch wire:model="is_active" :label="__('In use')" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
