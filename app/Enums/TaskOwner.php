<?php

namespace App\Enums;

enum TaskOwner: string
{
    case Department = 'department';
    case FranchiseOwner = 'franchise_owner'; // the owner submits; the task's department accepts or rejects

    public function label(): string
    {
        return match ($this) {
            self::Department => 'Department',
            self::FranchiseOwner => 'Franchise owner',
        };
    }
}
