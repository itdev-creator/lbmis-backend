<?php

namespace App\Enums;

enum SalesOrderStatus: string
{
    case Draft = 'draft';           // Sales is still filling it in
    case Submitted = 'submitted';   // has its TR no., waiting for the sales manager
    case Approved = 'approved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Waiting for approval',
            self::Approved => 'Approved',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Submitted => 'amber',
            self::Approved => 'green',
            self::Cancelled => 'red',
        };
    }
}
