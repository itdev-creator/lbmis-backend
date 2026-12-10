<?php

namespace App\Enums;

enum TaskEvidence: string
{
    case None = 'none';
    case Photo = 'photo';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::None => 'None',
            self::Photo => 'Photo',
            self::Document => 'Document',
        };
    }

    public function isRequired(): bool
    {
        return $this !== self::None;
    }
}
