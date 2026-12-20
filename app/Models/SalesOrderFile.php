<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A signed copy or payment receipt attached to a TR form.
 */
#[Fillable(['sales_order_id', 'kind', 'disk', 'path', 'original_name', 'mime', 'size', 'uploaded_by'])]
class SalesOrderFile extends Model
{
    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function kindLabel(): string
    {
        return SalesOrder::FILE_KINDS[$this->kind] ?? $this->kind;
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
