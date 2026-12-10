<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Waiting = 'waiting';         // tasks it depends on are not finished yet
    case Open = 'open';               // ready to work on
    case InProgress = 'in_progress';
    case Submitted = 'submitted';     // done by a franchise owner, waiting for the department to accept it
    case Done = 'done';
    case Skipped = 'skipped';         // not needed for this outlet

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting',
            self::Open => 'To do',
            self::InProgress => 'In progress',
            self::Submitted => 'To review',
            self::Done => 'Done',
            self::Skipped => 'Not needed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Waiting => 'zinc',
            self::Open => 'blue',
            self::InProgress => 'amber',
            self::Submitted => 'purple',
            self::Done => 'green',
            self::Skipped => 'zinc',
        };
    }

    /**
     * Finished tasks let the tasks that depend on them open.
     */
    public function isFinished(): bool
    {
        return $this === self::Done || $this === self::Skipped;
    }

    /**
     * Someone can act on the task now.
     */
    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::InProgress, self::Submitted], true);
    }
}
