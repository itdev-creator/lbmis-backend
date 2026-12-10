<?php

namespace App\Services\Openings;

use App\Enums\TaskKind;
use App\Enums\TaskOwner;
use App\Models\OpeningTask;
use App\Models\User;

/**
 * Who may do what on an opening task. Every check also requires that the user can see the outlet.
 */
class TaskPermissions
{
    /** @var array<string, bool> outlet visibility already looked up in this request */
    private array $visible = [];

    /**
     * Department work: complete a task, review a franchise owner's upload, run the audit.
     * The task's department, the person it is assigned to, and Admin or Manager may do it.
     */
    public function canWork(User $user, OpeningTask $task): bool
    {
        if (! $user->can('openings.work') || ! $this->canSee($user, $task)) {
            return false;
        }

        if ($task->assignee_id !== null && $task->assignee_id === $user->id) {
            return true;
        }

        if ($user->hasAnyRole(['admin', 'manager'])) {
            return true;
        }

        return $task->department_id !== null && $task->department_id === $user->department_id;
    }

    /**
     * Franchise owners submit their own premises documents.
     */
    public function canSubmit(User $user, OpeningTask $task): bool
    {
        return $task->owner_type === TaskOwner::FranchiseOwner
            && $user->isFranchiseOwner()
            && $this->canSee($user, $task);
    }

    /**
     * Management approvals, including go-live.
     */
    public function canApprove(User $user, OpeningTask $task): bool
    {
        return $task->kind === TaskKind::Approval
            && $user->can('openings.approve')
            && $this->canSee($user, $task);
    }

    /**
     * Assign people and vendors, or mark a task not needed.
     */
    public function canManage(User $user, OpeningTask $task): bool
    {
        return $user->can('openings.manage') && $this->canSee($user, $task);
    }

    public function canSee(User $user, OpeningTask $task): bool
    {
        if (! $user->can('openings.view')) {
            return false;
        }

        $outlet = $task->opening->outlet;

        return $this->visible["{$user->id}:{$outlet->id}"] ??= $outlet->isVisibleTo($user);
    }
}
