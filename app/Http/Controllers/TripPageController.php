<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Http\Requests\ShareOnWhatsAppRequest;
use App\Models\Booking;
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The customer's own page for a booked trip: day plan, vouchers and payments
 * on one link, always as they are now. Never a cost, a supplier payment, a
 * staff note or a document number.
 */
class TripPageController extends Controller
{
    private const NEEDED = [
        'company', 'customer', 'trip', 'trip.travellers', 'trip.itinerary', 'trip.itinerary.days', 'trip.itinerary.days.items',
        'items', 'items.supplier', 'payments', 'refunds', 'instalments', 'invoices',
    ];

    /** What the customer will see, before anything is sent. */
    public function preview(Booking $booking): View
    {
        $this->authorize('view', $booking);

        return view('trip_page.show', ['booking' => $booking->load(self::NEEDED), 'back' => route('bookings.show', $booking)]);
    }

    public function store(ShareOnWhatsAppRequest $request, Booking $booking): RedirectResponse
    {
        $this->authorize('update', $booking);

        if ($booking->status !== BookingStatus::Confirmed) {
            return redirect()->route('bookings.show', $booking)
                ->withErrors(['share' => 'Only a confirmed booking can be sent to the customer.']);
        }

        if (! $booking->trip_token) {
            $booking->forceFill(['trip_token' => Str::random(40)])->save();
        }

        activity()->performedOn($booking)->causedBy($request->user())->log('Trip page shared by WhatsApp.');

        return $request->openWhatsApp(route('trip-page.public', $booking->trip_token));
    }

    public function destroy(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('update', $booking);

        $booking->forceFill(['trip_token' => null])->save();

        activity()->performedOn($booking)->causedBy($request->user())->log('Trip page link turned off.');

        return redirect()->route('bookings.show', $booking)
            ->with('status', 'Trip page link turned off. Anyone who has it can no longer open it.');
    }

    /** Public page: no login, found only by its token, whoever is signed in. */
    public function show(string $token): Response
    {
        $anyCompany = fn ($query) => $query->withoutGlobalScope(CompanyScope::class);

        $booking = Booking::withoutGlobalScope(CompanyScope::class)
            ->where('trip_token', $token)
            ->with(array_fill_keys(self::NEEDED, $anyCompany))
            ->firstOrFail();

        abort_unless($booking->company?->is_active && $booking->customer && $booking->trip, 404);

        return response()
            ->view('trip_page.show', ['booking' => $booking, 'back' => null])
            // The address is the key, so keep it out of search and referrers.
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }
}
