<?php

namespace App\Enums;

/**
 * One shared lifecycle across every service category (hotel, transport,
 * activity, ...) — no per-category status lists. "Completed" is
 * deliberately absent: execution is tracked at the Booking/Trip level,
 * not per item.
 */
enum BookingItemStatus: string
{
    case Pending = 'pending';
    case Requested = 'requested';

    // A tentative/soft hold on a supplier — consumes capacity for
    // conflict purposes like Requested/Confirmed, but signals the
    // allocation isn't yet committed either way.
    case Held = 'held';

    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Requested => 'Requested',
            self::Held => 'Held',
            self::Confirmed => 'Confirmed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Pending => 'slate',
            self::Requested => 'amber',
            self::Held => 'amber',
            self::Confirmed => 'green',
            self::Cancelled => 'red',
        };
    }

    /**
     * Statuses that mean we are using the supplier: everything except
     * Cancelled. Pending included deliberately: an
     * unconfirmed item with a supplier/dates already set still represents
     * a real scheduling intent until it's cancelled or reassigned.
     */
    public static function activeForConflicts(): array
    {
        return [self::Pending, self::Requested, self::Held, self::Confirmed];
    }
}
