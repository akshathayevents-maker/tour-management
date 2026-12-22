<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\QuotationVersionStatus;
use App\Http\Requests\Booking\CancelBookingRequest;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\QuotationVersion;
use App\Models\Trip;
use App\Services\BookingService;
use App\Services\FormSuggestionService;
use App\Services\SalesStageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BookingController extends Controller
{
    /**
     * Bookings are listed with their trips. Old links and bookmarks land on
     * the trips list with the same filter.
     */
    public function index(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', Booking::class);

        return redirect()->route('trips.index', array_filter([
            'q' => $request->query('q'),
            'owner' => $request->query('owner'),
            'show' => match (true) {
                $request->query('balance') === 'outstanding' => 'owes',
                $request->query('services') === 'waiting' => 'to_confirm',
                default => null,
            },
            'status' => match ($request->query('status')) {
                'completed' => 'completed',
                'cancelled' => 'cancelled',
                default => null,
            },
        ], fn ($value) => is_string($value) && $value !== ''));
    }

    public function create(Request $request, FormSuggestionService $suggestions): View
    {
        $this->authorize('create', Booking::class);

        $customer = $request->filled('customer_id')
            ? Customer::findByKey($request->query('customer_id'))
            : null;

        $trip = $request->filled('trip_id')
            ? Trip::findByKey($request->query('trip_id'))
            : Trip::query()->whereKey((int) $request->old('trip_id'))->first();

        $trips = $suggestions->trips(customerId: $customer?->id);

        // One waiting trip for this customer leaves nothing to choose.
        if (! $trip && $customer && $trips['total'] === 1) {
            $trip = Trip::find($trips['items']->first()['id']);
        }

        return view('bookings.create', [
            'trip' => $trip,
            'trips' => $trips,
            'forCustomer' => $customer,
            'customer' => $suggestions->chosenCustomer($request, $customer),
            'customers' => $suggestions->customers(),
            'destinations' => $suggestions->destinations(),
            'mode' => $request->old('trip_mode', $trip || $trips['total'] > 0 ? 'existing' : 'new'),
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $booking = DB::transaction(function () use ($request, $bookings) {
            $trip = $request->wantsNewTrip()
                ? $this->createTrip($request)
                : Trip::findOrFail($request->integer('trip_id'));

            $booking = $bookings->createDirect($trip);

            activity()->performedOn($booking)->causedBy($request->user())->log('Booking created directly.');

            return $booking;
        });

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', 'Trip started. Nothing is confirmed with the hotel or cab yet, and no money is recorded. Follow “Do this next” below.');
    }

    private function createTrip(StoreBookingRequest $request): Trip
    {
        $trip = Trip::create([
            ...$request->safe()->only(['destination', 'start_date', 'end_date', 'travellers_count']),
            'customer_id' => $request->resolveCustomerId(),
        ]);

        activity()->performedOn($trip)->causedBy($request->user())->log("Trip to \"{$trip->destination}\" created.");

        return $trip;
    }

    public function storeFromQuotation(QuotationVersion $quotationVersion, BookingService $bookings): RedirectResponse
    {
        $this->authorize('view', $quotationVersion->quotation);

        if ($quotationVersion->status !== QuotationVersionStatus::Accepted) {
            abort(422, 'Only an accepted quotation version can become a booking.');
        }

        $booking = $bookings->createFromQuotationVersion($quotationVersion);

        activity()->performedOn($booking)->causedBy(request()->user())
            ->log("Booking created from Quotation V{$quotationVersion->version_number}.");

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', 'Booking created from the accepted quotation.');
    }

    /** A booking is arranged on its trip's page. Old links land there. */
    public function show(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorize('view', $booking);
        $request->session()->reflash();

        $live = $booking->trip->bookings()->latest('id')->get()->first(fn (Booking $other) => $other->isBillable());
        $query = $live?->is($booking) ? [] : ['booking' => $booking->getRouteKey()];

        return redirect()->route('trips.show', [$booking->trip, ...$query]);
    }

    /**
     * Print-friendly booking confirmation — same authorization as show(),
     * same financial methods, just a different (chrome-free) view.
     */
    public function print(Booking $booking): View
    {
        $this->authorize('view', $booking);

        $booking->load(['customer', 'trip', 'company', 'items.supplier', 'payments', 'refunds', 'invoices']);

        return view('bookings.print', compact('booking'));
    }

    public function cancel(CancelBookingRequest $request, Booking $booking, SalesStageService $sales): RedirectResponse
    {
        if ($booking->status !== BookingStatus::Confirmed) {
            abort(422, 'Only a confirmed booking can be cancelled.');
        }

        DB::transaction(function () use ($request, $booking, $sales) {
            $booking->update([
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $request->string('cancellation_reason')->value() ?: null,
            ]);

            $sales->bookingChanged($booking->trip);
        });

        activity()->performedOn($booking)->causedBy($request->user())->log('Booking cancelled.');

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', 'Booking cancelled.');
    }

    public function complete(Booking $booking): RedirectResponse
    {
        $this->authorize('update', $booking);

        if ($booking->status !== BookingStatus::Confirmed) {
            abort(422, 'Only a confirmed booking can be marked completed.');
        }

        $booking->update([
            'status' => BookingStatus::Completed,
            'completed_at' => now(),
        ]);

        activity()->performedOn($booking)->causedBy(request()->user())->log('Booking marked completed.');

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', 'Booking marked completed.');
    }
}
