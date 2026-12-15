<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Http\Requests\ShareOnWhatsAppRequest;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Service vouchers the customer hands to hotels, drivers and guides. Only
 * confirmed services appear, always as they are now, and never a price.
 */
class VoucherController extends Controller
{
    /** Staff preview and print, for the whole booking or one service. */
    public function print(Request $request, Booking $booking): View
    {
        $this->authorize('view', $booking);

        $booking->load(['company', 'customer', 'trip.travellers', 'items.supplier']);
        $vouchers = $booking->voucherItems()
            ->when($request->filled('service'), fn ($items) => $items->where('id', BookingItem::idFromKey($request->query('service'))));

        abort_if($request->filled('service') && $vouchers->isEmpty(), 404);

        return view('vouchers.show', ['booking' => $booking, 'vouchers' => $vouchers, 'back' => route('bookings.show', $booking)]);
    }

    public function store(ShareOnWhatsAppRequest $request, Booking $booking): RedirectResponse
    {
        $this->authorize('update', $booking);

        if ($booking->status !== BookingStatus::Confirmed || $booking->voucherItems()->isEmpty()) {
            return redirect()->route('bookings.show', $booking)
                ->withErrors(['share' => 'Confirm at least one service on this booking before sending vouchers.']);
        }

        if (! $booking->voucher_token) {
            $booking->forceFill(['voucher_token' => Str::random(40)])->save();
        }

        activity()->performedOn($booking)->causedBy($request->user())->log('Vouchers shared by WhatsApp.');

        return $request->openWhatsApp(route('vouchers.public', $booking->voucher_token));
    }

    public function destroy(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('update', $booking);

        $booking->forceFill(['voucher_token' => null])->save();

        activity()->performedOn($booking)->causedBy($request->user())->log('Voucher link turned off.');

        return redirect()->route('bookings.show', $booking)
            ->with('status', 'Voucher link turned off. Anyone who has it can no longer open it.');
    }

    /** Public page: no login, found only by its token, whoever is signed in. */
    public function show(string $token): Response
    {
        $anyCompany = fn ($query) => $query->withoutGlobalScope(CompanyScope::class);

        $booking = Booking::withoutGlobalScope(CompanyScope::class)
            ->where('voucher_token', $token)
            ->with([
                'company',
                'customer' => $anyCompany,
                'trip' => $anyCompany,
                'trip.travellers' => $anyCompany,
                'items' => $anyCompany,
                'items.supplier' => $anyCompany,
            ])
            ->firstOrFail();

        abort_unless($booking->company?->is_active && $booking->customer && $booking->trip, 404);

        return response()
            ->view('vouchers.show', [
                'booking' => $booking,
                'vouchers' => $booking->status === BookingStatus::Cancelled ? collect() : $booking->voucherItems(),
                'back' => null,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }
}
