<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A user role. The built-in roles (is_system) come from config/lbmis.php; the system admin
 * can change their permissions and create new roles on the Roles page.
 *
 * @property string $name
 * @property string|null $label
 * @property string|null $description
 * @property string $outlet_scope all | assigned | owned | none
 * @property bool $is_system
 */
class Role extends SpatieRole
{
    public const ADMIN = 'admin';

    public const FRANCHISE_OWNER = 'franchise-owner';

    /** Outlet scopes a custom role can have. "owned" is only for franchise owners. */
    public const SCOPES = [
        'all' => 'All outlets',
        'assigned' => 'Only outlets assigned to the user',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function displayName(): string
    {
        return $this->label !== null && $this->label !== '' ? $this->label : $this->name;
    }

    /**
     * The system admin always has every permission and sees every outlet.
     */
    public function isLocked(): bool
    {
        return $this->name === self::ADMIN;
    }
}
