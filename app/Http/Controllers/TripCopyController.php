<?php

namespace App\Http\Controllers;

use App\Http\Requests\Trip\CopyTripRequest;
use App\Models\Trip;
use App\Services\FormSuggestionService;
use App\Services\TripCopyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** "Copy this trip": the same journey for another customer or other dates. */
class TripCopyController extends Controller
{
    private const NEEDED = ['itinerary.days.items', 'quotation.versions.lineItems', 'bookings.items'];

    public function create(Request $request, Trip $trip, TripCopyService $copies, FormSuggestionService $suggestions): View
    {
        $this->authorize('view', $trip);
        $this->authorize('create', Trip::class);

        return view('trips.copy', [
            'trip' => $trip->load(['customer', ...self::NEEDED]),
            'services' => $copies->services($trip),
            'customer' => $suggestions->chosenCustomer($request, null),
            'customers' => $suggestions->customers(),
            'destinations' => $suggestions->destinations(),
        ]);
    }

    public function store(CopyTripRequest $request, Trip $trip, TripCopyService $copies): RedirectResponse
    {
        $trip->load(self::NEEDED);

        // One transaction, so a new customer is not left behind if copying fails.
        $copy = DB::transaction(fn () => $copies->copy($trip, [
            ...$request->safe()->only(['destination', 'start_date', 'end_date', 'travellers_count']),
            'customer_id' => $request->resolveCustomerId(),
        ], $request->boolean('copy_plan'), $request->boolean('copy_prices')));

        activity()->performedOn($copy)->causedBy($request->user())
            ->log("Trip to \"{$copy->destination}\" created as a copy of trip #{$trip->number}.");

        return redirect()
            ->route('trips.show', $copy)
            ->with('status', $copy->quotation()->exists()
                ? 'Trip copied. Check the prices in the draft quotation before you send it.'
                : 'Trip copied.');
    }
}
