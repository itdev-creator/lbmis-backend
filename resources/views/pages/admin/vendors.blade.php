<?php

use App\Models\Vendor;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Vendors')] class extends Component {
    public ?int $editingId = null;
    public string $name = '';
    public string $trade = '';
    public bool $is_internal = false;
    public string $contact_name = '';
    public string $phone = '';
    public string $email = '';
    public bool $is_active = true;

    /**
     * @return Collection<int, Vendor>
     */
    #[Computed]
    public function vendors(): Collection
    {
        return Vendor::query()->orderByDesc('is_active')->orderBy('name')->get();
    }

    public function create(): void
    {
        Gate::authorize('vendors.manage');
        $this->resetForm();
        Flux::modal('vendor-form')->show();
    }

    public function edit(int $id): void
    {
        Gate::authorize('vendors.manage');
        $vendor = Vendor::query()->findOrFail($id);

        $this->resetForm();
        $this->editingId = $vendor->id;
        $this->name = $vendor->name;
        $this->trade = (string) $vendor->trade;
        $this->is_internal = $vendor->is_internal;
        $this->contact_name = (string) $vendor->contact_name;
        $this->phone = (string) $vendor->phone;
        $this->email = (string) $vendor->email;
        $this->is_active = $vendor->is_active;

        Flux::modal('vendor-form')->show();
    }

    public function save(): void
    {
        Gate::authorize('vendors.manage');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'trade' => ['nullable', 'string', 'max:100'],
            'is_internal' => ['boolean'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $data = [
            'name' => $validated['name'],
            'trade' => $validated['trade'] ?: null,
            'is_internal' => $validated['is_internal'],
            'contact_name' => $validated['contact_name'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'email' => $validated['email'] ?: null,
            'is_active' => $validated['is_active'],
        ];

        if ($this->editingId !== null) {
            Vendor::query()->findOrFail($this->editingId)->update($data);
        } else {
            Vendor::query()->create($data);
        }

        Flux::modal('vendor-form')->close();
        Flux::toast(variant: 'success', text: __('Vendor saved.'));
        $this->resetForm();
        unset($this->vendors);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'trade', 'is_internal', 'contact_name', 'phone', 'email', 'is_active']);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Vendors') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Contractors and in-house teams that opening jobs can be given to.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New vendor') }}</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Trade') }}</flux:table.column>
            <flux:table.column>{{ __('Kind') }}</flux:table.column>
            <flux:table.column>{{ __('Contact') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->vendors as $vendor)
                <flux:table.row :key="$vendor->id">
                    <flux:table.cell class="font-medium">{{ $vendor->name }}</flux:table.cell>
                    <flux:table.cell>{{ $vendor->trade ?? '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $vendor->is_internal ? __('In-house team') : __('Contractor') }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $vendor->contact_name ?? '—' }}
                        @if ($vendor->phone)
                            <flux:text size="sm">{{ $vendor->phone }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$vendor->is_active ? 'green' : 'zinc'">{{ $vendor->is_active ? __('Active') : __('Inactive') }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell class="text-end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $vendor->id }})">{{ __('Edit') }}</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">
                        <flux:text>{{ __('No vendors yet.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="vendor-form" class="w-full md:w-[36rem]">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Edit vendor') : __('New vendor') }}</flux:heading>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2">
                    <flux:input wire:model="name" :label="__('Name')" required />
                </div>
                <flux:input wire:model="trade" :label="__('Trade')" :placeholder="__('e.g. Renovation, CCTV')" />
                <flux:input wire:model="contact_name" :label="__('Contact person')" />
                <flux:input wire:model="phone" :label="__('Phone')" />
                <flux:input wire:model="email" type="email" :label="__('Email')" />
                <flux:switch wire:model="is_internal" :label="__('In-house team')" />
                <flux:switch wire:model="is_active" :label="__('Active')" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
