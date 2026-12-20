<?php

use App\Models\Customer;
use App\Models\Document;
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

new #[Title('Franchisee')] class extends Component {
    use WithFileUploads;

    public Franchisee $franchisee;

    // Add a person
    public string $customerSearch = '';
    public string $customer_id = '';
    public string $position = 'director';
    public bool $is_primary = false;

    // Upload a document
    public string $docKind = 'ssm';
    public ?UploadedFile $docFile = null;

    public function mount(Franchisee $franchisee): void
    {
        Gate::authorize('franchisees.view');
        $this->franchisee = $franchisee;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return Collection<int, Customer>
     */
    #[Computed]
    public function people(): Collection
    {
        return $this->franchisee->customers()->orderByDesc('customer_franchisee.is_primary')->orderBy('name')->get();
    }

    /**
     * Customers matching the search, not yet linked.
     *
     * @return Collection<int, Customer>
     */
    #[Computed]
    public function matches(): Collection
    {
        if (mb_strlen(trim($this->customerSearch)) < 2) {
            return new Collection;
        }

        $term = trim($this->customerSearch);

        return Customer::query()
            ->whereNotIn('id', $this->people->pluck('id'))
            ->where(fn ($q) => $q->whereLike('name', "%{$term}%")->orWhereLike('email', "%{$term}%")
                ->orWhereLike('id_number', "%{$term}%")->orWhereLike('phone', "%{$term}%"))
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    public function pick(int $id): void
    {
        $this->customer_id = (string) $id;
        $this->customerSearch = (string) Customer::query()->whereKey($id)->value('name');
        unset($this->matches);
    }

    public function addPerson(CustomerAccounts $accounts): void
    {
        Gate::authorize('franchisees.manage');
        $this->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'position' => ['required', Rule::in(array_keys((array) config('lbmis.customer_positions')))],
            'is_primary' => ['boolean'],
        ], ['customer_id.required' => __('Search and pick a customer first.')]);

        $accounts->link(Customer::query()->findOrFail((int) $this->customer_id), $this->franchisee, $this->position, $this->is_primary);

        $this->reset(['customerSearch', 'customer_id', 'position', 'is_primary']);
        unset($this->people);
        Flux::toast(variant: 'success', text: __('Person added.'));
    }

    public function removePerson(int $customerId, CustomerAccounts $accounts): void
    {
        Gate::authorize('franchisees.manage');
        $accounts->unlink(Customer::query()->findOrFail($customerId), $this->franchisee);
        unset($this->people);
        Flux::toast(variant: 'success', text: __('Person removed.'));
    }

    public function verify(CustomerAccounts $accounts): void
    {
        Gate::authorize('franchisees.manage');
        $accounts->verifyFranchisee($this->franchisee, $this->user());
        $this->franchisee->refresh();
        Flux::toast(variant: 'success', text: __('Franchisee verified.'));
    }

    public function upload(DocumentStore $documents): void
    {
        Gate::authorize('franchisees.manage');
        $this->validate([
            'docKind' => ['required', Rule::in(['ssm', 'license', 'other'])],
            'docFile' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
        ]);

        try {
            /** @var UploadedFile $file */
            $file = $this->docFile;
            $documents->store($this->franchisee, $this->docKind, $file, $this->user());
        } catch (CustomerException $e) {
            $this->addError('docFile', $e->getMessage());

            return;
        }

        $this->reset(['docFile']);
        Flux::toast(variant: 'success', text: __('Uploaded.'));
    }

    public function deleteDocument(int $id, DocumentStore $documents): void
    {
        Gate::authorize('franchisees.manage');
        $documents->delete($this->franchisee->documents()->findOrFail($id));
        Flux::toast(variant: 'success', text: __('Deleted.'));
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    @php($f = $franchisee->loadMissing(['documents', 'outlets']))
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:link :href="route('admin.franchisees')" wire:navigate class="text-sm">{{ __('Franchisees') }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-1">{{ $f->company_name }}</flux:heading>
            <flux:text class="mt-1">{{ $f->entityLabel() }} · {{ $f->idLabel() }} {{ $f->registration_no ?? '—' }}</flux:text>
        </div>
        <div class="flex items-center gap-2">
            @if ($f->isVerified())
                <flux:badge color="green">{{ __('Verified') }}</flux:badge>
            @else
                <flux:badge color="amber">{{ __('Waiting for verification') }}</flux:badge>
                @can('franchisees.manage')
                    <flux:button variant="primary" icon="check-badge" wire:click="verify" wire:confirm="{{ __('Checked the SSM/SKM document? Verify this franchisee?') }}">{{ __('Verify') }}</flux:button>
                @endcan
            @endif
        </div>
    </div>

    <flux:card class="grid gap-2 md:grid-cols-3">
        <flux:text>{{ __('Contact') }}: {{ $f->contact_name ?? '—' }}</flux:text>
        <flux:text>{{ __('Phone') }}: {{ $f->phone ?? '—' }}</flux:text>
        <flux:text>{{ __('Email') }}: {{ $f->email ?? '—' }}</flux:text>
        <flux:text class="md:col-span-3 whitespace-pre-line">{{ __('Address') }}: {{ $f->address ?? '—' }}</flux:text>
    </flux:card>

    <section class="flex flex-col gap-2">
        <flux:heading size="lg">{{ __('People') }}</flux:heading>
        <flux:text size="sm">{{ __('Owners, directors and partners. Each is a customer and can sign in to see this franchisee\'s outlets once verified.') }}</flux:text>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Position') }}</flux:table.column>
                <flux:table.column>{{ __('Contact') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->people as $person)
                    <flux:table.row :key="'p'.$person->id">
                        <flux:table.cell>
                            @can('customers.view')
                                <flux:link :href="route('admin.customers.show', $person)" wire:navigate>{{ $person->name }}</flux:link>
                            @else
                                {{ $person->name }}
                            @endcan
                            @if ($person->pivot->is_primary) <flux:badge size="sm" class="ms-1">{{ __('Main contact') }}</flux:badge> @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ config('lbmis.customer_positions.'.$person->pivot->position, $person->pivot->position) }}</flux:table.cell>
                        <flux:table.cell>{{ $person->email ?? '—' }}<flux:text size="sm">{{ $person->phone }}</flux:text></flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$person->isVerified() ? 'green' : 'amber'">{{ $person->isVerified() ? __('Verified') : __('Pending') }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="text-end">
                            @can('franchisees.manage')
                                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removePerson({{ $person->id }})" wire:confirm="{{ __('Remove :name from this franchisee?', ['name' => $person->name]) }}">{{ __('Remove') }}</flux:button>
                            @endcan
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5"><flux:text>{{ __('Nobody linked yet.') }}</flux:text></flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        @can('franchisees.manage')
            <flux:card class="space-y-3">
                <flux:heading size="sm">{{ __('Add a person') }}</flux:heading>
                <div class="grid gap-3 md:grid-cols-4">
                    <div class="relative md:col-span-2">
                        <flux:input wire:model.live.debounce.300ms="customerSearch" icon="magnifying-glass" :placeholder="__('Search customer name, email, IC or phone')" />
                        @if ($this->matches->isNotEmpty() && $customer_id === '')
                            <div class="absolute z-10 mt-1 w-full rounded-lg border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
                                @foreach ($this->matches as $match)
                                    <button type="button" wire:click="pick({{ $match->id }})" class="block w-full px-3 py-2 text-start text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700">
                                        {{ $match->name }} <span class="text-zinc-500">{{ $match->email ?? $match->id_number }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                        @error('customer_id') <flux:text size="sm" class="mt-1 text-red-600">{{ $message }}</flux:text> @enderror
                    </div>
                    <flux:select wire:model.live="position">
                        @foreach (config('lbmis.customer_positions') as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button variant="primary" icon="plus" wire:click="addPerson">{{ __('Add') }}</flux:button>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:checkbox wire:model="is_primary" :label="__('Main contact')" />
                    @can('customers.manage')
                        <flux:link :href="route('admin.customers')" wire:navigate class="text-sm">{{ __('Customer not in the list? Create them on the Customers page.') }}</flux:link>
                    @endcan
                </div>
            </flux:card>
        @endcan
    </section>

    <section class="flex flex-col gap-2">
        <flux:heading size="lg">{{ __('SSM / SKM documents and licences') }}</flux:heading>
        @include('partials.document-list', ['documents' => $f->documents, 'canDelete' => auth()->user()->can('franchisees.manage')])
        @can('franchisees.manage')
            <form wire:submit="upload" class="flex flex-wrap items-center gap-2">
                <flux:select wire:model.live="docKind" class="w-48">
                    <flux:select.option value="ssm">{{ __('SSM / SKM document') }}</flux:select.option>
                    <flux:select.option value="license">{{ __('Licence') }}</flux:select.option>
                    <flux:select.option value="other">{{ __('Other') }}</flux:select.option>
                </flux:select>
                <input type="file" wire:model="docFile" accept="image/*,.pdf" class="block text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
                <flux:button size="sm" type="submit" wire:loading.attr="disabled" wire:target="docFile,upload">{{ __('Upload') }}</flux:button>
                @error('docFile') <flux:text size="sm" class="text-red-600">{{ $message }}</flux:text> @enderror
            </form>
        @endcan
    </section>

    <section class="flex flex-col gap-2">
        <flux:heading size="lg">{{ __('Outlets') }}</flux:heading>
        @forelse ($f->outlets as $outlet)
            <flux:text>{{ $outlet->code }} · {{ $outlet->name }} · {{ $outlet->stage->label() }}</flux:text>
        @empty
            <flux:text>{{ __('No outlets yet.') }}</flux:text>
        @endforelse
    </section>
</div>
