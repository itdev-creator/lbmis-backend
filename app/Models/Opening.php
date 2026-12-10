<?php

namespace App\Models;

use App\Enums\OpeningStatus;
use Carbon\CarbonImmutable;
use Database\Factories\OpeningFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The opening project that takes one outlet from Planned to Open (URS W1, W2).
 *
 * @property OpeningStatus $status
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $target_open_date
 * @property CarbonImmutable|null $went_live_at
 */
#[Fillable([
    'outlet_id', 'opening_template_id', 'status', 'started_at', 'target_open_date',
    'started_by', 'went_live_at', 'approved_by', 'notes',
])]
class Opening extends Model
{
    /** @use HasFactory<OpeningFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => OpeningStatus::class,
            'started_at' => 'date',
            'target_open_date' => 'date',
            'went_live_at' => 'datetime',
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
     * @return BelongsTo<OpeningTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(OpeningTemplate::class, 'opening_template_id');
    }

    /**
     * @return HasMany<OpeningTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(OpeningTask::class)->orderBy('phase')->orderBy('sort');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Openings of outlets this user may see.
     *
     * @param  Builder<Opening>  $query
     * @return Builder<Opening>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('outlet', fn ($q) => $q->visibleTo($user));
    }

    /**
     * Share of tasks finished (done or not needed), 0-100.
     */
    public function progress(): int
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        if ($tasks->isEmpty()) {
            return 0;
        }

        $finished = $tasks->filter(fn (OpeningTask $task) => $task->status->isFinished())->count();

        return (int) floor($finished * 100 / $tasks->count());
    }

    public function overdueCount(): int
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        return $tasks->filter(fn (OpeningTask $task) => $task->isOverdue())->count();
    }
}
