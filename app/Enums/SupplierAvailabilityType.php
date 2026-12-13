<?php

namespace App\Enums;

enum SupplierAvailabilityType: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Unavailable => 'Not available',
        };
    }
}
