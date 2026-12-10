<?php

namespace App\Models;

use App\Enums\TaskEvidence;
use App\Enums\TaskKind;
use App\Enums\TaskOwner;
use App\Enums\TaskStatus;
use Carbon\CarbonImmutable;
use Database\Factories\OpeningTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property TaskOwner $owner_type
 * @property TaskKind $kind
 * @property TaskEvidence $evidence
 * @property TaskStatus $status
 * @property list<string>|null $depends_on
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $due_date
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $completed_at
 */
#[Fillable([
    'opening_id', 'code', 'phase', 'sort', 'title', 'description', 'department_id', 'owner_type',
    'kind', 'evidence', 'reference_label', 'duration_days', 'depends_on', 'status', 'assignee_id',
    'vendor_id', 'opened_at', 'due_date', 'submitted_at', 'completed_at', 'completed_by',
    'reference', 'audit_result', 'notes', 'return_reason',
])]
class OpeningTask extends Model
{
    /** @use HasFactory<OpeningTaskFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'owner_type' => TaskOwner::class,
            'kind' => TaskKind::class,
            'evidence' => TaskEvidence::class,
            'status' => TaskStatus::class,
            'depends_on' => 'array',
            'opened_at' => 'date',
            'due_date' => 'date',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Opening, $this>
     */
    public function opening(): BelongsTo
    {
        return $this->belongsTo(Opening::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * @return HasMany<OpeningTaskFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(OpeningTaskFile::class);
    }

    /**
     * @return list<string>
     */
    public function dependencyCodes(): array
    {
        return array_values(array_filter($this->depends_on ?? [], 'is_string'));
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && ! $this->status->isFinished()
            && $this->status !== TaskStatus::Waiting
            && $this->due_date->lt(today());
    }

    public function ownerLabel(): string
    {
        return $this->owner_type === TaskOwner::FranchiseOwner
            ? 'Franchise owner'
            : ($this->department->name ?? 'Unassigned');
    }
}
