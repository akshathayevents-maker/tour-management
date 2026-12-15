<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\QuotationLineCategory;
use App\Enums\QuotationVersionStatus;
use App\Enums\SupplierType;
use App\Http\Requests\Booking\CancelBookingRequest;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Customer;
use App\Models\QuotationVersion;
use App\Models\Supplier;
use App\Models\Trip;
use App\Services\BookingNextSteps;
use App\Services\BookingService;
use App\Services\FormSuggestionService;
use App\Services\SalesStageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Booking::class);

        // Confirmed bookings still waiting on at least one supplier.
        $awaitingSuppliers = fn ($query) => $query
            ->where('status', BookingStatus::Confirmed)
            ->whereHas('items', fn ($q) => $q->whereIn('status', [BookingItemStatus::Pending, BookingItemStatus::Requested]));

        $bookings = Booking::query()
            // items/payments eager-loaded — Booking::totalSellPrice()/
            // totalPaid()/amountRemaining() sum already-loaded collections,
            // not queries, so the row loop below would otherwise N+1.
            ->with(['customer', 'trip', 'items', 'payments', 'invoices', 'owner'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($query) use ($search) {
                    $query->where('number', preg_match('/^#?\s*(\d{1,9})$/', trim($search), $found) ? (int) $found[1] : -1)
                        ->orWhereHas('customer', fn ($q) => $q
                            ->whereLike('name', "%{$search}%")
                            ->orWhereLike('phone', "%{$search}%"))
                        ->orWhereHas('trip', fn ($q) => $q->whereLike('destination', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->ownedBy($request->string('owner')->value())
            ->when($request->filled('balance'), function ($query) use ($request) {
                if ($request->string('balance')->value() === 'outstanding') {
                    $query->billable()->withBalanceDue();
                }
            })
            ->tap($request->string('services')->value() === 'waiting' ? $awaitingSuppliers : fn () => null)
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $statusCounts = Booking::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $totalBookings = $statusCounts->sum();
        $confirmedCount = (int) ($statusCounts[BookingStatus::Confirmed->value] ?? 0);

        // Only positive balances: an overpaid booking must not hide what
        // other bookings still owe.
        $outstandingBalanceTotal = (float) Booking::query()->billable()->withBalanceDue()->toBase()->sum(Booking::balanceDueExpression());
        $outstandingBalanceCount = Booking::query()->billable()->withBalanceDue()->count();

        $pendingSupplierItemsCount = BookingItem::query()
            ->whereIn('status', [BookingItemStatus::Pending, BookingItemStatus::Requested])
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Confirmed))
            ->count();

        // Needs attention: bookings that still owe money, largest
        // first. Ranked and counted in SQL so no booking is missed however
        // many the company has, and the count describes exactly this list.
        $owing = Booking::query()->billable()->withBalanceDue();
        $attentionTotal = (clone $owing)->count();
        $attentionItems = $owing
            ->with(['customer', 'trip', 'items', 'payments', 'invoices'])
            ->orderByDesc(Booking::balanceDueExpression())
            ->limit(8)
            ->get();
        $attentionShown = $attentionItems->count();

        return view('bookings.index', [
            'bookings' => $bookings,
            'statuses' => BookingStatus::cases(),
            'statusCounts' => $statusCounts,
            'totalBookings' => $totalBookings,
            'confirmedCount' => $confirmedCount,
            'outstandingBalanceTotal' => $outstandingBalanceTotal,
            'outstandingBalanceCount' => $outstandingBalanceCount,
            'pendingSupplierItemsCount' => $pendingSupplierItemsCount,
            'awaitingSuppliersCount' => Booking::query()->tap($awaitingSuppliers)->count(),
            'attentionItems' => $attentionItems,
            'attentionTotal' => $attentionTotal,
            'attentionShown' => $attentionShown,
        ]);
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
            ->with('status', 'Booking created.');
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

    public function show(Booking $booking, BookingNextSteps $nextSteps): View
    {
        $this->authorize('view', $booking);

        $booking->load([
            'customer', 'trip.travellers', 'trip.itinerary.days.items', 'owner',
            'acceptedQuotationVersion.lineItems',
            'items.supplier', 'items.supplierPayments',
            'checklistItems.doneBy',
            'payments', 'instalments', 'invoices', 'company',
        ]);

        $next = $nextSteps->for($booking);
        $activities = Activity::forSubject($booking)->latest()->limit(20)->get();
        $activityTotal = Activity::forSubject($booking)->count();

        // Grouped once here (not per booking-item row, which was the
        // previous behaviour in booking_items/_item.blade.php) so the
        // supplier dropdown can prioritize suppliers whose operating
        // location matches this trip's destination without re-querying
        // Supplier for every item on the page.
        $destination = $booking->trip->destination;
        $allSuppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $matchingSuppliers = $allSuppliers->filter(fn (Supplier $s) => $s->matchesDestination($destination))->values();
        $otherSuppliers = $allSuppliers->filter(fn (Supplier $s) => $s->operating_location !== null && ! $s->matchesDestination($destination))->values();
        $unspecifiedSuppliers = $allSuppliers->filter(fn (Supplier $s) => $s->operating_location === null)->values();

        $hotels = $matchingSuppliers->concat($unspecifiedSuppliers)->concat($otherSuppliers)->where('type', SupplierType::Hotel);

        // A cab is often arranged by the hotel the customer stays at.
        $bookingHotels = $booking->items
            ->where('category', QuotationLineCategory::Hotel)->where('status', '!=', BookingItemStatus::Cancelled)
            ->pluck('supplier')->filter()->unique('id')->values();

        return view('bookings.show', compact(
            'hotels', 'next', 'allSuppliers', 'bookingHotels',
            'booking', 'activities', 'activityTotal', 'destination',
            'matchingSuppliers', 'otherSuppliers', 'unspecifiedSuppliers',
        ));
    }

    /**
     * Print-friendly booking confirmation — same authorization as show(),
     * same financial methods, just a different (chrome-free) view.
     */
    public function print(Booking $booking): View
    {
        $this->authorize('view', $booking);

        $booking->load(['customer', 'trip', 'company', 'items.supplier', 'payments', 'invoices']);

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
