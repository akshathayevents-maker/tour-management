<?php

namespace App\Enums;

enum CommissionStatus: string
{
    case Owed = 'owed';
    case Paid = 'paid';
    case Waived = 'waived';

    public function label(): string
    {
        return match ($this) {
            self::Owed => 'Owed',
            self::Paid => 'Paid',
            self::Waived => 'Waived',
        };
    }

    public function hue(): string
    {
        return match ($this) {
            self::Owed => 'amber',
            self::Paid => 'green',
            self::Waived => 'slate',
        };
    }
}
