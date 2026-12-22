<?php

namespace App\Support;

use App\Enums\BookingItemStatus;
use App\Enums\QuotationLineCategory;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Supplier;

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
            "Hello {$booking->customer->name}, a friendly reminder that the payment of {$amount} for your {$booking->trip->destination} trip {$when}.".self::howToPay($booking)
                ."\nIf you have already paid, please ignore this. Thank you, {$booking->company->name}",
        );
    }

    /** For a booking that still owes money but has no agreed due dates. */
    public static function balanceReminder(Booking $booking): ?string
    {
        $due = $booking->amountRemaining();

        if (! $booking->isBillable() || $due <= 0) {
            return null;
        }

        return self::link(
            $booking->customer->whatsapp ?: $booking->customer->phone,
            "Hello {$booking->customer->name}, a friendly reminder that ".number_format($due, 2)." is still to be paid for your {$booking->trip->destination} trip.".self::howToPay($booking)
                ."\nIf you have already paid, please ignore this. Thank you, {$booking->company->name}",
        );
    }

    /** UPI ID and the customer's trip page, where a QR code fills in the amount. */
    private static function howToPay(Booking $booking): string
    {
        $lines = [];

        if (Upi::isValid($booking->company->upi_id)) {
            $lines[] = "You can pay by UPI to {$booking->company->upi_id}.";
        }

        if ($booking->trip_token) {
            $lines[] = 'Your trip page'.(Upi::isValid($booking->company->upi_id) ? ', with a QR code to pay' : '').': '.route('trip-page.public', $booking->trip_token);
        }

        return $lines ? "\n\n".implode("\n", $lines)."\n" : '';
    }

    /**
     * The question staff would otherwise type to a supplier. Prices and the
     * customer's contact details stay out of it; the guest's name is only
     * given once the service is confirmed.
     */
    public static function supplierMessage(BookingItem $item, Booking $booking): string
    {
        $confirmed = $item->status === BookingItemStatus::Confirmed;
        $trip = $booking->trip;
        $start = $item->start_at;
        $end = $item->end_at && $start && ! $item->end_at->isSameDay($start) ? $item->end_at : null;
        $nights = $end && $item->category === QuotationLineCategory::Hotel ? (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) : 0;
        $guest = $confirmed ? ($trip->travellers->firstWhere('is_lead', true)?->name ?? $booking->customer?->name) : null;

        $facts = array_filter([
            'Service' => $item->description,
            'Place' => $trip->destination,
            $end ? 'Dates' : 'Date' => $start
                ? $start->format('D j M Y').($end ? ' to '.$end->format('D j M Y') : '').($nights ? " ({$nights} ".($nights === 1 ? 'night' : 'nights').')' : '')
                : null,
            'Guests' => $trip->travellers_count ?: ($trip->travellers->count() ?: null),
            'Guest name' => $guest,
            'Your confirmation number' => $confirmed ? $item->confirmation_number : null,
            'Our reference' => "Booking #{$booking->number}",
        ]);

        return implode("\n\n", [
            "Hello {$item->supplier->name},",
            $confirmed ? 'Please check that everything is ready for this booking:' : 'Is this available?',
            implode("\n", array_map(fn ($label, $value) => "{$label}: {$value}", array_keys($facts), $facts)),
            $confirmed ? 'Please reply to confirm.' : 'Please reply with your rate and, if you can hold it, a confirmation number.',
            "Thank you,\n{$booking->company->name}",
        ]);
    }

    /** A short account for the supplier: totals and the open services, no customer prices or contacts. */
    public static function supplierStatement(Supplier $supplier, array $statement, Company $company): string
    {
        $open = $statement['rows']->filter(fn (array $row) => ! $row['cancelled'] && ($row['left'] === null || $row['left'] > 0))->take(10);
        $lines = $open->map(fn (array $row) => '- '.collect([
            $row['date']?->format('j M'),
            $row['service'],
            $row['guest'],
            $row['left'] === null ? 'amount to confirm' : number_format($row['left'], 2).' to pay',
        ])->filter()->join(', '))->all();

        return implode("\n\n", array_filter([
            "Hello {$supplier->name},",
            'Our account with you as of '.now()->format('j M Y').':',
            'Charged: '.number_format($statement['charged'], 2)."\nPaid: ".number_format($statement['paid'], 2)."\nStill to pay: ".number_format($statement['left'], 2),
            $lines ? "Still open:\n".implode("\n", $lines).($statement['rows']->count() > count($lines) ? "\n…and more" : '') : null,
            'Please tell us if anything does not match your records.',
            "Thank you,\n{$company->name}",
        ]));
    }

    public static function link(?string $phone, string $message): ?string
    {
        $number = self::number($phone);
        // Browsers send line breaks from a text box as two characters.
        $message = str_replace("\r\n", "\n", $message);

        return $number ? "https://wa.me/{$number}?text=".rawurlencode($message) : null;
    }
}
