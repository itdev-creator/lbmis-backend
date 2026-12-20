<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A file about a customer or franchisee: IC front or back, SSM document, licence.
 */
#[Fillable(['documentable_type', 'documentable_id', 'kind', 'disk', 'path', 'original_name', 'mime', 'size', 'uploaded_by'])]
class Document extends Model
{
    public const KINDS = [
        'id_front' => 'IC / passport (front)',
        'id_back' => 'IC / passport (back)',
        'ssm' => 'SSM / SKM document',
        'license' => 'Licence',
        'other' => 'Other',
    ];

    /**
     * @return MorphTo<Model, $this>
     */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
