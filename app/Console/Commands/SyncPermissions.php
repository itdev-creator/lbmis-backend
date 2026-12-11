<?php

namespace App\Console\Commands;

use App\Models\Role;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Keeps permissions and the built-in roles in step with config/lbmis.php. Every deploy runs it.
 *
 * The permission list always matches the config, because the code checks those names.
 * Roles belong to the system admin once they exist: a built-in role is created from the config
 * the first time, and after that it only receives permissions that are new in this run. Changes
 * made on the Roles page are kept. The system admin role always has every permission.
 */
class SyncPermissions extends Command
{
    protected $signature = 'lbmis:sync-permissions';

    protected $description = 'Create permissions and built-in roles from config/lbmis.php';

    public function handle(PermissionRegistrar $registrar): int
    {
        /** @var array<string, string> $permissions */
        $permissions = config('lbmis.permissions', []);
        /** @var array<string, array{label: string, outlet_scope: string, permissions: list<string>}> $roles */
        $roles = config('lbmis.roles', []);

        $registrar->forgetCachedPermissions();

        $names = array_keys($permissions);
        $existing = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        $new = array_values(array_diff($names, $existing));

        foreach ($names as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // Permissions removed from the config are deleted, so no role keeps them by accident.
        Permission::query()->where('guard_name', 'web')->whereNotIn('name', $names)->delete();

        foreach ($roles as $roleName => $definition) {
            $granted = $definition['permissions'] === ['*'] ? $names : $definition['permissions'];

            $unknown = array_diff($granted, $names);
            if ($unknown !== []) {
                $this->error("Role [{$roleName}] lists unknown permissions: ".implode(', ', $unknown));

                return self::FAILURE;
            }

            /** @var Role|null $role */
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role === null) {
                $role = Role::query()->create([
                    'name' => $roleName,
                    'guard_name' => 'web',
                    'label' => $definition['label'],
                    'outlet_scope' => $definition['outlet_scope'],
                    'is_system' => true,
                ]);
                $role->syncPermissions($granted);
                $this->line(sprintf('  %-16s created with %d permissions', $roleName, count($granted)));

                continue;
            }

            $role->is_system = true;
            $role->label ??= $definition['label'];
            if ($role->isLocked() || $roleName === Role::FRANCHISE_OWNER) {
                // These scopes are part of how the system works, so they can't drift.
                $role->outlet_scope = $definition['outlet_scope'];
            }
            $role->save();

            if ($role->isLocked()) {
                $role->syncPermissions($names);
            } elseif (($added = array_values(array_intersect($granted, $new))) !== []) {
                $role->givePermissionTo($added);
            }

            $this->line(sprintf('  %-16s %d permissions', $roleName, $role->permissions()->count()));
        }

        $registrar->forgetCachedPermissions();
        $this->info('Permissions and built-in roles are up to date.');

        return self::SUCCESS;
    }
}
