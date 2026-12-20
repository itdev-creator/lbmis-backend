<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A machine model of a price item, e.g. BC30 for Washer-14KG, with its own unit price.
 *
 * @property string $unit_price
 * @property bool $is_active
 */
#[Fillable(['price_item_id', 'model', 'unit_price', 'is_active'])]
class PriceItemModel extends Model
{
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PriceItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(PriceItem::class, 'price_item_id');
    }
}
