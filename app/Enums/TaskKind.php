<?php

namespace App\Enums;

enum TaskKind: string
{
    case Task = 'task';
    case Audit = 'audit';         // pass or fail; a fail sends chosen tasks back to their department
    case Approval = 'approval';   // Management sign-off; the last one is go-live

    public function label(): string
    {
        return match ($this) {
            self::Task => 'Task',
            self::Audit => 'Audit',
            self::Approval => 'Approval',
        };
    }
}
