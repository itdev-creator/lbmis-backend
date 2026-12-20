<?php

namespace App\Models;

use App\Enums\OutletStage;
use App\Enums\OutletType;
use Carbon\CarbonImmutable;
use Database\Factories\OutletFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property OutletType $type
 * @property OutletStage $stage
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $closed_at
 */
#[Fillable([
    'code', 'debtor_code', 'name', 'brand_id', 'type', 'franchisee_id', 'stage',
    'address', 'state', 'latitude', 'longitude', 'opened_at', 'closed_at',
])]
class Outlet extends Model
{
    /** @use HasFactory<OutletFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => OutletType::class,
            'stage' => OutletStage::class,
            'opened_at' => 'date',
            'closed_at' => 'date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Franchisee, $this>
     */
    public function franchisee(): BelongsTo
    {
        return $this->belongsTo(Franchisee::class);
    }

    /**
     * Staff assigned to this outlet.
     *
     * @return BelongsToMany<User, $this>
     */
    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * @return HasMany<Machine, $this>
     */
    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }

    /**
     * The opening project that took (or is taking) this outlet from Planned to Open.
     *
     * @return HasOne<Opening, $this>
     */
    public function opening(): HasOne
    {
        return $this->hasOne(Opening::class);
    }

    /**
     * Machines counted for the branding fee: active laundry machines, a stacked unit counting as 2.
     */
    public function brandingUnits(): int
    {
        $machines = $this->relationLoaded('machines') ? $this->machines : $this->machines()->get();

        return (int) $machines->sum(fn (Machine $machine) => $machine->brandingUnits());
    }

    /**
     * Only the outlets this user may see, based on their role's outlet scope.
     *
     * @param  Builder<Outlet>  $query
     * @return Builder<Outlet>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->outletScope()) {
            'all' => $query,
            'assigned' => $query->whereHas('assignedUsers', fn ($q) => $q->whereKey($user->getKey())),
            // Customers: outlets of every verified franchisee they belong to.
            'owned' => ($ids = $user->franchiseeIds()) === []
                ? $query->whereRaw('1 = 0')
                : $query->whereIn('franchisee_id', $ids),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function isVisibleTo(User $user): bool
    {
        return static::query()->visibleTo($user)->whereKey($this->getKey())->exists();
    }
}
