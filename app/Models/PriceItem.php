<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A row of the TR form, e.g. "Washer-14KG (drum 9:1) Euro std". If it has models
 * (BC30, IA135), Sales picks one and its price fills in; otherwise unit_price is used.
 *
 * @property string $unit_price
 * @property bool $is_active
 */
#[Fillable(['description', 'unit_price', 'sort', 'is_active'])]
class PriceItem extends Model
{
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PriceItemModel, $this>
     */
    public function models(): HasMany
    {
        return $this->hasMany(PriceItemModel::class)->orderBy('model');
    }
}
