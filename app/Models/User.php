<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'username', 'password', 'phone', 'department_id', 'franchisee_id', 'is_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The franchisee company a franchise owner belongs to.
     *
     * @return BelongsTo<Franchisee, $this>
     */
    public function franchisee(): BelongsTo
    {
        return $this->belongsTo(Franchisee::class);
    }

    /**
     * Outlets a staff member is assigned to.
     *
     * @return BelongsToMany<Outlet, $this>
     */
    public function assignedOutlets(): BelongsToMany
    {
        return $this->belongsToMany(Outlet::class)->withTimestamps();
    }

    /**
     * The user's single role name (each user has exactly one role).
     */
    public function roleName(): ?string
    {
        $name = $this->getRoleNames()->first();

        return is_string($name) ? $name : null;
    }

    /**
     * The user's role record, with its label and outlet scope.
     */
    public function primaryRole(): ?Role
    {
        $role = $this->roles->first();

        return $role instanceof Role ? $role : null;
    }

    public function roleLabel(): string
    {
        return $this->primaryRole()?->displayName() ?? 'No role';
    }

    /**
     * Which outlets the user may see: all, assigned or owned (set per role on the Roles page).
     * A user with no role sees none.
     */
    public function outletScope(): string
    {
        return $this->primaryRole()->outlet_scope ?? 'none';
    }

    /**
     * Turns an SSM number into the login ID form: capitals and digits only, so
     * "202301012345 (1234567-A)" and "2023 0101 2345 (1234567A)" are the same login.
     */
    public static function loginIdFromSsm(?string $ssm): ?string
    {
        $id = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $ssm));

        return $id === null || $id === '' ? null : $id;
    }

    public function isFranchiseOwner(): bool
    {
        return $this->hasRole(Role::FRANCHISE_OWNER);
    }

    /**
     * Franchise owners need an active plan that includes a paid module.
     * Internal staff are limited by their permissions only, not by plans.
     */
    public function canUseModule(string $module): bool
    {
        $definition = config("lbmis.modules.{$module}");

        if (! is_array($definition)) {
            return false;
        }

        if (! $this->isFranchiseOwner() || empty($definition['subscription'])) {
            return true;
        }

        return $this->franchisee?->hasModule($module) ?? false;
    }
}
