<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evidence uploaded for a task: a photo or a document.
 */
#[Fillable(['opening_task_id', 'disk', 'path', 'original_name', 'mime', 'size', 'uploaded_by'])]
class OpeningTaskFile extends Model
{
    /**
     * @return BelongsTo<OpeningTask, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(OpeningTask::class, 'opening_task_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
