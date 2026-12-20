{{-- Franchisee form fields, shared by the staff Franchisees page and the customer portal.
     The component needs: company_name, entity_type, entity_subtype, registration_no,
     contact_name, email, phone, address. --}}
@php
    $entities = (array) config('lbmis.franchisee_entities', []);
    $entity = $entities[$entity_type] ?? reset($entities);
@endphp
<div class="grid gap-4 md:grid-cols-2">
    <div class="md:col-span-2"><flux:input wire:model="company_name" :label="__('Name (as registered)')" required /></div>
    <flux:select wire:model.live="entity_type" :label="__('Type')">
        @foreach ($entities as $value => $definition)
            <flux:select.option :value="$value">{{ $definition['label'] }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:select wire:model.live="entity_subtype" :label="__('Kind of :type', ['type' => strtolower($entity['label'] ?? '')])">
        @foreach (($entity['subtypes'] ?? []) as $value => $label)
            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:input wire:model="registration_no" :label="$entity['id_label'] ?? __('Registration no.')" required />
    <flux:input wire:model="contact_name" :label="__('Contact person')" />
    <flux:input wire:model="phone" :label="__('Phone')" />
    <flux:input wire:model="email" type="email" :label="__('Email')" />
    <div class="md:col-span-2"><flux:textarea wire:model="address" :label="__('Business address')" rows="2" /></div>
</div>
