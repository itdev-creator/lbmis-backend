<?php

namespace App\Models;

use App\Enums\TaskEvidence;
use App\Enums\TaskKind;
use App\Enums\TaskOwner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property TaskOwner $owner_type
 * @property TaskKind $kind
 * @property TaskEvidence $evidence
 * @property list<string>|null $depends_on
 */
#[Fillable([
    'opening_template_id', 'code', 'phase', 'sort', 'title', 'description', 'department_id',
    'owner_type', 'kind', 'evidence', 'reference_label', 'duration_days', 'depends_on',
])]
class OpeningTemplateTask extends Model
{
    protected function casts(): array
    {
        return [
            'owner_type' => TaskOwner::class,
            'kind' => TaskKind::class,
            'evidence' => TaskEvidence::class,
            'depends_on' => 'array',
        ];
    }

    /**
     * @return BelongsTo<OpeningTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(OpeningTemplate::class, 'opening_template_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
