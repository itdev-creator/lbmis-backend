<?php

use App\Models\Customer;
use App\Models\Franchisee;
use App\Models\User;
use App\Services\Customers\CustomerAccounts;
use App\Services\Customers\CustomerException;
use App\Services\Customers\DocumentStore;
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

new #[Title('Customer')] class extends Component {
    use WithFileUploads;

    public Customer $customer;

    // Details form
    public string $name = '';
    public string $id_type = 'mykad';
    public string $id_number = '';
    public string $email = '';
    public string $phone = '';
    public string $address = '';
    public string $notes = '';

    // IC uploads
    public ?UploadedFile $idFront = null;
    public ?UploadedFile $idBack = null;

    // Link to a franchisee
    public string $franchisee_id = '';
    public string $position = 'owner';

    public function mount(Customer $customer): void
    {
        Gate::authorize('customers.view');
        $this->customer = $customer;
        $this->fillForm();
    }

    private function fillForm(): void
    {
        foreach (['name', 'id_type', 'id_number', 'email', 'phone', 'address', 'notes'] as $field) {
            $this->{$field} = (string) $this->customer->{$field};
        }
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return Collection<int, Franchisee>
     */
    #[Computed]
    public function linkable(): Collection
    {
        return Franchisee::query()
            ->whereNotIn('id', $this->customer->franchisees()->pluck('franchisees.id'))
            ->orderBy('company_name')
            ->get();
    }

    public function save(): void
    {
        Gate::authorize('customers.manage');
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'id_type' => ['required', Rule::in(array_keys(Customer::ID_TYPES))],
            'id_number' => ['nullable', 'string', 'max:30', Rule::unique('customers', 'id_number')->ignore($this->customer->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('customers', 'email')->ignore($this->customer->id),
                Rule::unique('users', 'email')->ignore($this->customer->user_id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data = array_map(fn ($v) => $v === '' ? null : $v, $validated);
        $this->customer->update($data);

        // Keep the login's name, email and phone the same as the customer's.
        $this->customer->user?->update(array_filter([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
        ], fn ($v) => $v !== null));

        Flux::toast(variant: 'success', text: __('Customer saved.'));
    }

    public function verify(CustomerAccounts $accounts): void
    {
        Gate::authorize('customers.manage');
        $accounts->verify($this->customer, $this->user());
        $this->customer->refresh();
        Flux::toast(variant: 'success', text: __('Customer verified.'));
    }

    public function sendLogin(CustomerAccounts $accounts): void
    {
        Gate::authorize('customers.manage');

        try {
            $user = $accounts->invite($this->customer);
        } catch (CustomerException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->customer->refresh();
        Flux::toast(variant: 'success', text: __('Login link sent to :email.', ['email' => $user->email]));
    }

    public function uploadId(DocumentStore $documents): void
    {
        Gate::authorize('customers.manage');
        $this->validate([
            'idFront' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
            'idBack' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
        ]);

        foreach (['id_front' => $this->idFront, 'id_back' => $this->idBack] as $kind => $file) {
            if ($file instanceof UploadedFile) {
                $documents->store($this->customer, $kind, $file, $this->user());
            }
        }

        $this->reset(['idFront', 'idBack']);
        Flux::toast(variant: 'success', text: __('Uploaded.'));
    }

    public function deleteDocument(int $id, DocumentStore $documents): void
    {
        Gate::authorize('customers.manage');
        $documents->delete($this->customer->documents()->findOrFail($id));
        Flux::toast(variant: 'success', text: __('Deleted.'));
    }

    public function link(CustomerAccounts $accounts): void
    {
        Gate::authorize('customers.manage');
        $this->validate([
            'franchisee_id' => ['required', 'integer', 'exists:franchisees,id'],
            'position' => ['required', Rule::in(array_keys((array) config('lbmis.customer_positions')))],
        ]);

        $accounts->link($this->customer, Franchisee::query()->findOrFail((int) $this->franchisee_id), $this->position);
        $this->reset(['franchisee_id', 'position']);
        unset($this->linkable);
        Flux::toast(variant: 'success', text: __('Linked.'));
    }

    public function unlink(int $franchiseeId, CustomerAccounts $accounts): void
    {
        Gate::authorize('customers.manage');
        $accounts->unlink($this->customer, Franchisee::query()->findOrFail($franchiseeId));
        unset($this->linkable);
        Flux::toast(variant: 'success', text: __('Removed.'));
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    @php($c = $customer->load(['franchisees', 'documents', 'user']))
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:link :href="route('admin.customers')" wire:navigate class="text-sm">{{ __('Customers') }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-1">{{ $c->name }}</flux:heading>
            <flux:text class="mt-1">{{ $c->user ? __('Signs in as :email', ['email' => $c->user->email]) : __('No login yet') }}</flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($c->isVerified())
                <flux:badge color="green">{{ __('Verified') }}</flux:badge>
            @else
                <flux:badge color="amber">{{ __('Waiting for verification') }}</flux:badge>
            @endif
            @can('customers.manage')
                @unless ($c->isVerified())
                    <flux:button variant="primary" icon="check-badge" wire:click="verify" wire:confirm="{{ __('Checked their IC? Verify this customer?') }}">{{ __('Verify') }}</flux:button>
                @endunless
                <flux:button icon="envelope" wire:click="sendLogin" wire:confirm="{{ __('Email a link to set their password?') }}">{{ $c->user ? __('Resend login link') : __('Create login and send link') }}</flux:button>
            @endcan
        </div>
    </div>

    <flux:card>
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ __('Details') }}</flux:heading>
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
                <div class="md:col-span-2"><flux:textarea wire:model="notes" rows="2" :label="__('Notes (staff only)')" /></div>
            </div>
            @can('customers.manage')
                <div class="flex justify-end"><flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button></div>
            @endcan
        </form>
    </flux:card>

    <flux:card class="space-y-3">
        <flux:heading size="lg">{{ __('IC / passport') }}</flux:heading>
        @include('partials.document-list', ['documents' => $c->documents, 'canDelete' => auth()->user()->can('customers.manage')])
        @can('customers.manage')
            <form wire:submit="uploadId" class="grid gap-3 md:grid-cols-3">
                <label class="text-sm">{{ __('Front') }}
                    <input type="file" wire:model="idFront" accept="image/*,.pdf" class="mt-1 block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
                </label>
                <label class="text-sm">{{ __('Back') }}
                    <input type="file" wire:model="idBack" accept="image/*,.pdf" class="mt-1 block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
                </label>
                <div class="flex items-end"><flux:button type="submit" wire:loading.attr="disabled" wire:target="idFront,idBack,uploadId">{{ __('Upload') }}</flux:button></div>
                @error('idFront') <flux:text size="sm" class="text-red-600">{{ $message }}</flux:text> @enderror
                @error('idBack') <flux:text size="sm" class="text-red-600">{{ $message }}</flux:text> @enderror
            </form>
        @endcan
    </flux:card>

    <flux:card class="space-y-3">
        <flux:heading size="lg">{{ __('Franchisees') }}</flux:heading>
        @forelse ($c->franchisees as $franchisee)
            <div class="flex items-center justify-between gap-2" wire:key="f-{{ $franchisee->id }}">
                <div>
                    @can('franchisees.view')
                        <flux:link :href="route('admin.franchisees.show', $franchisee)" wire:navigate>{{ $franchisee->company_name }}</flux:link>
                    @else
                        {{ $franchisee->company_name }}
                    @endcan
                    <flux:text size="sm" class="inline">· {{ config('lbmis.customer_positions.'.$franchisee->pivot->position, $franchisee->pivot->position) }}</flux:text>
                    @unless ($franchisee->isVerified()) <flux:badge size="sm" color="amber">{{ __('Pending') }}</flux:badge> @endunless
                </div>
                @can('customers.manage')
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="unlink({{ $franchisee->id }})" wire:confirm="{{ __('Remove this link?') }}">{{ __('Remove') }}</flux:button>
                @endcan
            </div>
        @empty
            <flux:text>{{ __('Not linked to any franchisee yet.') }}</flux:text>
        @endforelse

        @can('customers.manage')
            <div class="grid gap-3 border-t border-zinc-200 pt-3 md:grid-cols-4 dark:border-zinc-700">
                <div class="md:col-span-2">
                    <flux:select wire:model.live="franchisee_id" :placeholder="__('Choose franchisee...')">
                        @foreach ($this->linkable as $franchisee)
                            <flux:select.option :value="(string) $franchisee->id">{{ $franchisee->company_name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @error('franchisee_id') <flux:text size="sm" class="mt-1 text-red-600">{{ $message }}</flux:text> @enderror
                </div>
                <flux:select wire:model.live="position">
                    @foreach (config('lbmis.customer_positions') as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button icon="link" wire:click="link">{{ __('Link') }}</flux:button>
            </div>
        @endcan
    </flux:card>
</div>
