<?php

namespace App\Models;

use App\Enums\MachineCategory;
use Carbon\CarbonImmutable;
use Database\Factories\MachineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property MachineCategory $category
 * @property bool $is_stacked
 * @property bool $is_active
 * @property CarbonImmutable|null $installed_at
 */
#[Fillable([
    'outlet_id', 'category', 'model', 'brand', 'capacity_kg', 'serial_no',
    'is_stacked', 'installed_at', 'is_active', 'notes',
])]
class Machine extends Model
{
    /** @use HasFactory<MachineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'category' => MachineCategory::class,
            'is_stacked' => 'boolean',
            'is_active' => 'boolean',
            'installed_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Outlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /**
     * How many machines this counts as for the branding fee: a stacked unit counts as 2,
     * and only active laundry machines count.
     */
    public function brandingUnits(): int
    {
        if (! $this->is_active || ! $this->category->isLaundryMachine()) {
            return 0;
        }

        return $this->is_stacked ? 2 : 1;
    }
}
