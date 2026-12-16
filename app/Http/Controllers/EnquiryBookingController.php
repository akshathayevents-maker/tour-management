<?php

namespace App\Http\Controllers;

use App\Enums\QuotationVersionStatus;
use App\Enums\TripStatus;
use App\Http\Requests\Booking\BookEnquiryRequest;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Services\BookingService;
use App\Services\FormSuggestionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** From an enquiry straight to a booking: no day plan or quotation needed. */
class EnquiryBookingController extends Controller
{
    public function create(Request $request, Enquiry $enquiry, FormSuggestionService $suggestions): View|RedirectResponse
    {
        $this->authorize('update', $enquiry);
        $this->authorize('create', Booking::class);

        if ($elsewhere = $this->notFromHere($enquiry)) {
            return $elsewhere;
        }

        // A trip that was planned already knows better than the enquiry.
        $journey = $enquiry->trip ?? $enquiry;
        $asked = $suggestions->askedHotels($enquiry, $journey->start_date, $journey->end_date);

        return view('enquiries.book', [
            'enquiry' => $enquiry->load('customer'),
            'journey' => $journey,
            'travellers' => $enquiry->trip?->travellers_count ?? (($enquiry->adults + $enquiry->children) ?: null),
            'destinations' => $suggestions->destinations(),
            'asked' => $asked,
            // Ticked for them only when there is nothing to decide: one hotel, and nobody said no.
            'chosen' => match (true) {
                $request->session()->hasOldInput() => $suggestions->chosenHotels($request),
                $asked->count() === 1 && $asked->first()['free'] => $asked,
                default => collect(),
            },
        ]);
    }

    public function store(BookEnquiryRequest $request, Enquiry $enquiry, BookingService $bookings): RedirectResponse
    {
        if ($elsewhere = $this->notFromHere($enquiry)) {
            return $elsewhere;
        }

        $booking = $bookings->createFromEnquiry($enquiry, $request->validated(), $request->hotelIds() ?? []);
        $response = redirect()->route('bookings.show', $booking);

        if (! $booking->wasRecentlyCreated) {
            return $response->with('status', 'This enquiry is already a trip. Here it is.');
        }

        $warned = $booking->items()->whereNotNull('conflict_overridden_at')->with('supplier')->get();

        if ($warned->isNotEmpty()) {
            $response->with('warning', $warned->pluck('supplier.name')->join(', ', ' and ').' '.($warned->count() === 1 ? 'is' : 'are')
                .' marked not available on these dates. Check with them, or use “Change hotel” below.');
        }

        return $response->with('status', 'Trip started. Nothing is confirmed with the hotel or cab yet, and no money is recorded. Follow “Do this next” below.');
    }

    /** Where to go when this enquiry should not be booked from its own page. */
    private function notFromHere(Enquiry $enquiry): ?RedirectResponse
    {
        $trip = $enquiry->trip;

        if ($booking = $trip?->bookings()->billable()->first()) {
            return redirect()->route('bookings.show', $booking)->with('status', 'This enquiry is already a trip. Here it is.');
        }

        if (in_array($trip?->status, [TripStatus::Cancelled, TripStatus::Completed], true)) {
            return redirect()->route('trips.show', $trip)->with('warning', 'This trip is '.mb_strtolower($trip->status->label()).'. Change its status first if they want to book again.');
        }

        $accepted = $trip?->quotation?->versions()->where('status', QuotationVersionStatus::Accepted)->first();

        return $accepted
            ? redirect()->route('quotation-versions.show', $accepted)->with('warning', 'They accepted this quotation. Create the booking from here, so the agreed prices come with it.')
            : null;
    }
}
