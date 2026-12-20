<?php

use App\Models\Customer;
use App\Models\Franchisee;
use App\Models\User;
use App\Services\Customers\CustomerAccounts;
use App\Services\Customers\DocumentStore;
use Flux\Flux;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The customer's own page: their details and IC, and their franchisees (add, edit while pending,
 * upload SSM documents). Staff verify what customers enter here.
 */
new #[Title('My details and companies')] class extends Component {
    use WithFileUploads;

    // My details
    public string $name = '';
    public string $id_type = 'mykad';
    public string $id_number = '';
    public string $phone = '';
    public string $address = '';
    public ?UploadedFile $idFront = null;
    public ?UploadedFile $idBack = null;

    // Franchisee form (shared fields partial)
    public ?int $editingId = null;
    public string $company_name = '';
    public string $entity_type = 'company';
    public string $entity_subtype = 'sdn_bhd';
    public string $registration_no = '';
    public string $contact_name = '';
    public string $email = '';
    public string $franchiseePhone = '';
    public string $franchiseeAddress = '';
    public string $position = 'owner';

    // SSM upload
    public ?int $docFranchiseeId = null;
    public ?UploadedFile $ssmFile = null;

    public function mount(): void
    {
        $customer = $this->customer();
        $this->name = $customer->name;
        $this->id_type = $customer->id_type;
        $this->id_number = (string) $customer->id_number;
        $this->phone = (string) $customer->phone;
        $this->address = (string) $customer->address;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * The signed-in customer's record. A customer login made before customers existed gets one.
     */
    private function customer(): Customer
    {
        $user = $this->user();

        return $user->customer ?? Customer::query()->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => Customer::PENDING,
        ]);
    }

    /**
     * One of this customer's franchisees.
     */
    private function ownFranchisee(int $id): Franchisee
    {
        /** @var Franchisee $franchisee */
        $franchisee = $this->customer()->franchisees()->where('franchisees.id', $id)->firstOrFail();

        return $franchisee;
    }

    public function updated(string $property): void
    {
        if ($property === 'entity_type') {
            $subtypes = array_keys((array) config("lbmis.franchisee_entities.{$this->entity_type}.subtypes", []));
            $this->entity_subtype = (string) ($subtypes[0] ?? '');
        }
    }

    public function saveDetails(): void
    {
        $customer = $this->customer();
        $rules = [
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
        ];
        // Name and IC no. are fixed once staff have verified them.
        if (! $customer->isVerified()) {
            $rules += [
                'name' => ['required', 'string', 'max:255'],
                'id_type' => ['required', Rule::in(array_keys(Customer::ID_TYPES))],
                'id_number' => ['required', 'string', 'max:30', Rule::unique('customers', 'id_number')->ignore($customer->id)],
            ];
        }

        $validated = $this->validate($rules);
        $customer->update(array_map(fn ($v) => $v === '' ? null : $v, $validated));
        $this->user()->update(['phone' => $validated['phone']] + (isset($validated['name']) ? ['name' => $validated['name']] : []));

        Flux::toast(variant: 'success', text: __('Details saved.'));
    }

    public function uploadId(DocumentStore $documents): void
    {
        $this->validate([
            'idFront' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
            'idBack' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
        ]);

        foreach (['id_front' => $this->idFront, 'id_back' => $this->idBack] as $kind => $file) {
            if ($file instanceof UploadedFile) {
                $documents->store($this->customer(), $kind, $file, $this->user());
            }
        }

        $this->reset(['idFront', 'idBack']);
        Flux::toast(variant: 'success', text: __('Uploaded.'));
    }

    public function newFranchisee(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'company_name', 'entity_type', 'entity_subtype', 'registration_no', 'contact_name', 'email', 'franchiseePhone', 'franchiseeAddress', 'position']);
        Flux::modal('franchisee-form')->show();
    }

    public function editFranchisee(int $id): void
    {
        $franchisee = $this->ownFranchisee($id);
        abort_if($franchisee->isVerified(), 403);

        $this->resetValidation();
        $this->editingId = $franchisee->id;
        $this->company_name = $franchisee->company_name;
        $this->entity_type = $franchisee->entity_type;
        $this->entity_subtype = (string) $franchisee->entity_subtype;
        $this->registration_no = (string) $franchisee->registration_no;
        $this->contact_name = (string) $franchisee->contact_name;
        $this->email = (string) $franchisee->email;
        $this->franchiseePhone = (string) $franchisee->phone;
        $this->franchiseeAddress = (string) $franchisee->address;
        $this->position = (string) ($franchisee->getRelationValue('pivot')->position ?? 'owner');
        Flux::modal('franchisee-form')->show();
    }

    public function saveFranchisee(CustomerAccounts $accounts): void
    {
        // The partial's phone and address fields are the franchisee's; map them for validation.
        $rules = Franchisee::formRules($this->editingId, $this->entity_type);
        $validated = $this->validate([
            'company_name' => $rules['company_name'],
            'entity_type' => $rules['entity_type'],
            'entity_subtype' => $rules['entity_subtype'],
            'registration_no' => $rules['registration_no'],
            'contact_name' => $rules['contact_name'],
            'email' => $rules['email'],
            'franchiseePhone' => $rules['phone'],
            'franchiseeAddress' => $rules['address'],
            'position' => ['required', Rule::in(array_keys((array) config('lbmis.customer_positions')))],
        ]);

        $data = [
            'company_name' => $validated['company_name'],
            'entity_type' => $validated['entity_type'],
            'entity_subtype' => $validated['entity_subtype'],
            'registration_no' => $validated['registration_no'],
            'contact_name' => $validated['contact_name'] ?: null,
            'email' => $validated['email'] ?: null,
            'phone' => $validated['franchiseePhone'] ?: null,
            'address' => $validated['franchiseeAddress'] ?: null,
        ];

        DB::transaction(function () use ($data, $validated, $accounts) {
            if ($this->editingId !== null) {
                $franchisee = $this->ownFranchisee($this->editingId);
                abort_if($franchisee->isVerified(), 403);
                $franchisee->update($data);
            } else {
                // Customers' entries wait for staff to check the SSM/SKM document.
                $franchisee = Franchisee::query()->create($data + ['status' => Franchisee::PENDING, 'is_active' => true]);
            }

            $accounts->link($this->customer(), $franchisee, $validated['position'], $this->editingId === null);
        });

        Flux::modal('franchisee-form')->close();
        Flux::toast(variant: 'success', text: __('Saved. Upload its SSM/SKM document so our team can verify it.'));
    }

    public function openSsmUpload(int $id): void
    {
        $this->ownFranchisee($id);
        $this->docFranchiseeId = $id;
        $this->reset('ssmFile');
        Flux::modal('ssm-upload')->show();
    }

    public function uploadSsm(DocumentStore $documents): void
    {
        abort_if($this->docFranchiseeId === null, 404);
        $this->validate(['ssmFile' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf']]);

        /** @var UploadedFile $file */
        $file = $this->ssmFile;
        $documents->store($this->ownFranchisee($this->docFranchiseeId), 'ssm', $file, $this->user());

        Flux::modal('ssm-upload')->close();
        $this->reset(['ssmFile', 'docFranchiseeId']);
        Flux::toast(variant: 'success', text: __('Uploaded.'));
    }

    public function deleteDocument(int $id, DocumentStore $documents): void
    {
        // Customers can remove their own IC files only.
        $documents->delete($this->customer()->documents()->findOrFail($id));
        Flux::toast(variant: 'success', text: __('Deleted.'));
    }

    public function switchTo(int $id): void
    {
        $this->user()->switchFranchisee($id);
        Flux::toast(variant: 'success', text: __('Now working on this company.'));
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    @php
        $customer = auth()->user()->customer?->load(['documents', 'franchisees.documents']);
        $current = auth()->user()->franchisee_id;
    @endphp

    <div>
        <flux:heading size="xl" level="1">{{ __('My details and companies') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Keep your details and your franchisee companies up to date. Our team checks them before your outlets appear.') }}</flux:text>
    </div>

    @if (! $customer || ! $customer->isVerified())
        <flux:callout icon="clock" variant="warning" :heading="__('Waiting for verification')">
            <flux:callout.text>{{ __('Fill in your IC number, upload both sides of your IC and add your company with its SSM/SKM document. Our team will verify you; you\'ll then see your outlets.') }}</flux:callout.text>
        </flux:callout>
    @endif

    <flux:card>
        <form wire:submit="saveDetails" class="space-y-4">
            <flux:heading size="lg">{{ __('My details') }}</flux:heading>
            @php($locked = $customer?->isVerified() ?? false)
            <div class="grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2"><flux:input wire:model="name" :label="__('Full name (as in IC)')" :disabled="$locked" required /></div>
                <flux:select wire:model.live="id_type" :label="__('ID type')" :disabled="$locked">
                    @foreach (\App\Models\Customer::ID_TYPES as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="id_number" :label="__('IC / passport no.')" :disabled="$locked" required />
                <flux:input :value="auth()->user()->email" :label="__('Email (your login)')" disabled :description="__('Change it under Settings → Profile.')" />
                <flux:input wire:model="phone" :label="__('Phone')" required />
                <div class="md:col-span-2"><flux:textarea wire:model="address" rows="2" :label="__('Address')" /></div>
            </div>
            @if ($locked)
                <flux:text size="sm">{{ __('Your name and IC number are verified. Contact us to change them.') }}</flux:text>
            @endif
            <div class="flex justify-end"><flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button></div>
        </form>
    </flux:card>

    <flux:card class="space-y-3">
        <flux:heading size="lg">{{ __('IC / passport') }}</flux:heading>
        @include('partials.document-list', ['documents' => $customer?->documents ?? collect(), 'canDelete' => true])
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
    </flux:card>

    <section class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <flux:heading size="lg">{{ __('My franchisee companies') }}</flux:heading>
            <flux:button icon="plus" wire:click="newFranchisee">{{ __('Add a company') }}</flux:button>
        </div>
        @forelse ($customer?->franchisees ?? [] as $franchisee)
            <flux:card class="space-y-2" wire:key="mf-{{ $franchisee->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="font-medium">{{ $franchisee->company_name }}</div>
                        <flux:text size="sm">{{ $franchisee->entityLabel() }} · {{ $franchisee->idLabel() }} {{ $franchisee->registration_no }} · {{ config('lbmis.customer_positions.'.$franchisee->pivot->position, $franchisee->pivot->position) }}</flux:text>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($franchisee->isVerified())
                            <flux:badge size="sm" color="green">{{ __('Verified') }}</flux:badge>
                            @if ($current === $franchisee->id)
                                <flux:badge size="sm" color="blue">{{ __('Working on this one') }}</flux:badge>
                            @elseif ($customer->isVerified())
                                <flux:button size="sm" variant="ghost" wire:click="switchTo({{ $franchisee->id }})">{{ __('Work on this one') }}</flux:button>
                            @endif
                        @else
                            <flux:badge size="sm" color="amber">{{ __('Waiting for verification') }}</flux:badge>
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editFranchisee({{ $franchisee->id }})">{{ __('Edit') }}</flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" icon="arrow-up-tray" wire:click="openSsmUpload({{ $franchisee->id }})">{{ __('Upload SSM/SKM') }}</flux:button>
                    </div>
                </div>
                @include('partials.document-list', ['documents' => $franchisee->documents, 'canDelete' => false])
            </flux:card>
        @empty
            <flux:text>{{ __('No companies yet. Add your franchisee company and upload its SSM/SKM document.') }}</flux:text>
        @endforelse
    </section>

    <flux:modal name="franchisee-form" class="w-full md:w-[36rem]">
        <form wire:submit="saveFranchisee" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Edit company') : __('Add a company') }}</flux:heading>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2"><flux:input wire:model="company_name" :label="__('Name (as registered)')" required /></div>
                @php($entities = (array) config('lbmis.franchisee_entities'))
                @php($entity = $entities[$entity_type] ?? reset($entities))
                <flux:select wire:model.live="entity_type" :label="__('Type')">
                    @foreach ($entities as $value => $definition)
                        <flux:select.option :value="$value">{{ $definition['label'] }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="entity_subtype" :label="__('Kind')">
                    @foreach (($entity['subtypes'] ?? []) as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="registration_no" :label="$entity['id_label'] ?? __('Registration no.')" required />
                <flux:select wire:model.live="position" :label="__('Your position')">
                    @foreach (config('lbmis.customer_positions') as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="contact_name" :label="__('Contact person')" />
                <flux:input wire:model="franchiseePhone" :label="__('Company phone')" />
                <div class="md:col-span-2"><flux:input wire:model="email" type="email" :label="__('Company email')" /></div>
                <div class="md:col-span-2"><flux:textarea wire:model="franchiseeAddress" :label="__('Business address')" rows="2" /></div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="ssm-upload" class="w-full md:w-[28rem]">
        <form wire:submit="uploadSsm" class="space-y-5">
            <flux:heading size="lg">{{ __('Upload SSM / SKM document') }}</flux:heading>
            <input type="file" wire:model="ssmFile" accept="image/*,.pdf" class="block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm dark:file:bg-zinc-700" />
            @error('ssmFile') <flux:text size="sm" class="text-red-600">{{ $message }}</flux:text> @enderror
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="ssmFile,uploadSsm">{{ __('Upload') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
