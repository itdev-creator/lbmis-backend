<?php

namespace App\Enums;

enum OpeningStatus: string
{
    case InProgress = 'in_progress';
    case Live = 'live';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'In progress',
            self::Live => 'Live',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::InProgress => 'blue',
            self::Live => 'green',
            self::Cancelled => 'zinc',
        };
    }
}
