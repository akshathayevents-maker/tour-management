<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Company;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * UPI payment links and QR codes. Any UPI app (GPay, PhonePe, Paytm, a
 * bank app) opens the link or scans the code with the payee and amount
 * already filled in; the customer still confirms it in their own app.
 */
class Upi
{
    public const PATTERN = '/^[A-Za-z0-9.\-_]{2,256}@[A-Za-z][A-Za-z0-9]{1,63}$/';

    public static function isValid(?string $id): bool
    {
        return is_string($id) && preg_match(self::PATTERN, $id) === 1;
    }

    /** upi://pay?… for this company, or null when it has no UPI ID or nothing is due. */
    public static function link(Company $company, float $amount, string $note): ?string
    {
        if (! self::isValid($company->upi_id) || $amount < 1) {
            return null;
        }

        $query = http_build_query([
            'pa' => $company->upi_id,
            'pn' => mb_substr($company->name, 0, 50),
            'am' => number_format($amount, 2, '.', ''),
            'cu' => 'INR',
            'tn' => mb_substr($note, 0, 70),
        ], '', '&', PHP_QUERY_RFC3986);

        return 'upi://pay?'.$query;
    }

    /** The amount still due on a live booking, with the trip in the note. */
    public static function forBooking(Booking $booking, ?float $amount = null): ?string
    {
        if (! $booking->isBillable()) {
            return null;
        }

        $amount ??= $booking->amountRemaining();

        return self::link($booking->company, $amount, "{$booking->trip->destination} trip, booking {$booking->number}");
    }

    /** An inline SVG QR code. Safe to print with {!! !!}: it is built here, never from user markup. */
    public static function qr(string $link, int $size = 200): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($link);

        // Drop the XML prolog so the SVG can sit inside HTML.
        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }
}
