<?php

use App\Models\Role;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\PermissionRegistrar;

new #[Title('Roles')] class extends Component {
    public ?int $editingId = null;
    public string $label = '';
    public string $description = '';
    public string $outlet_scope = 'assigned';
    /** @var list<string> */
    public array $granted = [];

    /**
     * @return Collection<int, Role>
     */
    #[Computed]
    public function roles(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->withCount(['users', 'permissions'])
            ->orderByDesc('is_system')
            ->orderBy('label')
            ->get();
    }

    /**
     * Permissions grouped by area ("openings.work" is in "openings"), with their descriptions.
     *
     * @return array<string, array<string, string>>
     */
    #[Computed]
    public function permissionGroups(): array
    {
        $groups = [];
        foreach ((array) config('lbmis.permissions', []) as $name => $description) {
            $groups[Str::before((string) $name, '.')][(string) $name] = (string) $description;
        }

        return $groups;
    }

    #[Computed]
    public function editingRole(): ?Role
    {
        return $this->editingId !== null ? $this->roles->firstWhere('id', $this->editingId) : null;
    }

    public function create(): void
    {
        Gate::authorize('roles.manage');
        $this->resetValidation();
        $this->reset(['editingId', 'label', 'description', 'outlet_scope', 'granted']);
        Flux::modal('role-form')->show();
    }

    public function edit(int $id): void
    {
        Gate::authorize('roles.manage');
        $role = Role::query()->with('permissions')->findOrFail($id);
        abort_if($role->isLocked(), 403);

        $this->resetValidation();
        $this->editingId = $role->id;
        $this->label = $role->displayName();
        $this->description = (string) $role->description;
        $this->outlet_scope = $role->outlet_scope;
        $this->granted = $role->permissions->pluck('name')->values()->all();

        Flux::modal('role-form')->show();
    }

    public function save(): void
    {
        Gate::authorize('roles.manage');
        $role = $this->editingId !== null ? Role::query()->findOrFail($this->editingId) : null;
        abort_if($role?->isLocked() ?? false, 403);

        // The franchise owner role always sees its own company's outlets.
        $fixedScope = $role?->name === Role::FRANCHISE_OWNER;

        $validated = $this->validate([
            'label' => ['required', 'string', 'max:60', Rule::unique('roles', 'label')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:500'],
            'outlet_scope' => $fixedScope ? ['nullable'] : ['required', Rule::in(array_keys(Role::SCOPES))],
            'granted' => ['array'],
            'granted.*' => ['string', Rule::in(array_keys((array) config('lbmis.permissions', [])))],
        ]);

        DB::transaction(function () use ($role, $validated, $fixedScope) {
            if ($role === null) {
                $role = new Role(['guard_name' => 'web', 'is_system' => false]);
                $role->name = $this->uniqueName($validated['label']);
            }

            $role->label = $validated['label'];
            $role->description = $validated['description'] ?: null;
            if (! $fixedScope) {
                $role->outlet_scope = $validated['outlet_scope'];
            }
            $role->save();
            $role->syncPermissions(array_values($validated['granted']));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Flux::modal('role-form')->close();
        Flux::toast(variant: 'success', text: __('Role saved.'));
        unset($this->roles);
    }

    public function delete(int $id): void
    {
        Gate::authorize('roles.manage');
        $role = Role::query()->withCount('users')->findOrFail($id);

        if ($role->is_system) {
            Flux::toast(variant: 'danger', text: __('Built-in roles can\'t be deleted.'));

            return;
        }

        if ($role->users_count > 0) {
            Flux::toast(variant: 'danger', text: __('Move its :count users to another role first.', ['count' => $role->users_count]));

            return;
        }

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Flux::toast(variant: 'success', text: __('Role deleted.'));
        unset($this->roles);
    }

    /**
     * The role's stored name, made from its label: "Area manager" becomes "area-manager".
     */
    private function uniqueName(string $label): string
    {
        $base = Str::slug($label) ?: 'role';
        $name = $base;

        for ($i = 2; Role::query()->where('name', $name)->exists(); $i++) {
            $name = "{$base}-{$i}";
        }

        return $name;
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Roles') }}</flux:heading>
            <flux:text class="mt-1">{{ __('What each role can do and which outlets it sees. Give users a role on the Users page.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New role') }}</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Role') }}</flux:table.column>
            <flux:table.column>{{ __('Outlets it sees') }}</flux:table.column>
            <flux:table.column>{{ __('Permissions') }}</flux:table.column>
            <flux:table.column>{{ __('Users') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($this->roles as $role)
                <flux:table.row :key="$role->id">
                    <flux:table.cell>
                        <div class="font-medium">{{ $role->displayName() }}</div>
                        <flux:text size="sm">
                            {{ $role->is_system ? __('Built-in') : __('Custom') }}@if ($role->description) · {{ $role->description }}@endif
                        </flux:text>
                    </flux:table.cell>
                    <flux:table.cell>
                        @switch ($role->outlet_scope)
                            @case ('all') {{ __('All outlets') }} @break
                            @case ('assigned') {{ __('Assigned outlets') }} @break
                            @case ('owned') {{ __('Own company\'s outlets') }} @break
                            @default {{ __('None') }}
                        @endswitch
                    </flux:table.cell>
                    <flux:table.cell>{{ $role->isLocked() ? __('All') : $role->permissions_count }}</flux:table.cell>
                    <flux:table.cell>{{ $role->users_count }}</flux:table.cell>
                    <flux:table.cell class="text-end">
                        @if ($role->isLocked())
                            <flux:text size="sm">{{ __('Always has full access') }}</flux:text>
                        @else
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $role->id }})">{{ __('Edit') }}</flux:button>
                            @unless ($role->is_system)
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $role->id }})" wire:confirm="{{ __('Delete this role?') }}">{{ __('Delete') }}</flux:button>
                            @endunless
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:modal name="role-form" class="w-full md:w-[44rem]">
        @php($current = $this->editingRole)
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $current ? __('Edit role') : __('New role') }}</flux:heading>

            <div class="grid gap-4 md:grid-cols-2">
                <flux:input wire:model="label" :label="__('Name')" required />
                @if ($current?->name === \App\Models\Role::FRANCHISE_OWNER)
                    <flux:input :value="__('Own company\'s outlets')" :label="__('Outlets it sees')" disabled />
                @else
                    <flux:select wire:model="outlet_scope" :label="__('Outlets it sees')">
                        @foreach (\App\Models\Role::SCOPES as $value => $scopeLabel)
                            <flux:select.option :value="$value">{{ $scopeLabel }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <div class="md:col-span-2">
                    <flux:input wire:model="description" :label="__('Description (optional)')" />
                </div>
            </div>

            <div class="space-y-4">
                <flux:heading size="sm">{{ __('Permissions') }}</flux:heading>
                @foreach ($this->permissionGroups as $group => $permissions)
                    <div>
                        <flux:text size="sm" class="mb-1 font-medium uppercase tracking-wide">{{ str_replace('-', ' ', $group) }}</flux:text>
                        <div class="space-y-1">
                            @foreach ($permissions as $name => $permissionDescription)
                                <label class="flex items-start gap-2 text-sm" wire:key="perm-{{ $name }}">
                                    <input type="checkbox" wire:model="granted" value="{{ $name }}" class="mt-0.5 rounded border-zinc-300 dark:border-zinc-600" />
                                    <span>{{ $permissionDescription }} <span class="text-zinc-400">({{ $name }})</span></span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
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
