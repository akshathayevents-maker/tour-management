<?php

namespace App\Support;

use App\Models\Booking;

/**
 * Builds wa.me links, which open a ready-typed chat in the staff member's
 * own WhatsApp. Nothing is sent until they press send there.
 */
class WhatsApp
{
    /** The international number wa.me needs, or null when it cannot be one. */
    public static function number(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        $digits = preg_replace('/\D/', '', $phone);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (! str_starts_with($phone, '+')) {
            $digits = ltrim($digits, '0');

            // Saved without a country code, as most local numbers are.
            if (strlen($digits) >= 7 && strlen($digits) <= 10) {
                $digits = config('services.whatsapp.dial_code').$digits;
            }
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }

    /** A polite reminder for one open row of Booking::paymentPlan(). */
    public static function paymentReminder(Booking $booking, array $row): ?string
    {
        $date = $row['instalment']->due_on;
        $when = match ($row['state']) {
            'late' => "was due on {$date->format('j M Y')}",
            'today' => 'is due today',
            default => "is due on {$date->format('j M Y')}",
        };
        $amount = number_format($row['open'], 2);

        return self::link(
            $booking->customer->whatsapp ?: $booking->customer->phone,
            "Hello {$booking->customer->name}, a friendly reminder that the payment of {$amount} for your {$booking->trip->destination} trip {$when}. If you have already paid, please ignore this. Thank you, {$booking->company->name}",
        );
    }

    public static function link(?string $phone, string $message): ?string
    {
        $number = self::number($phone);

        return $number ? "https://wa.me/{$number}?text=".rawurlencode($message) : null;
    }
}
