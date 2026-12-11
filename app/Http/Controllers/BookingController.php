<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\QuotationVersionStatus;
use App\Http\Requests\Booking\CancelBookingRequest;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\QuotationVersion;
use App\Models\Supplier;
use App\Models\Trip;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Booking::class);

        $bookings = Booking::query()
            // items/payments eager-loaded — Booking::totalSellPrice()/
            // totalPaid()/amountRemaining() sum already-loaded collections,
            // not queries, so the row loop below would otherwise N+1.
            ->with(['customer', 'trip', 'items', 'payments'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($query) use ($search) {
                    $query->where('id', is_numeric($search->value()) ? (int) $search->value() : -1)
                        ->orWhereHas('customer', fn ($q) => $q
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%"))
                        ->orWhereHas('trip', fn ($q) => $q->where('destination', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('balance'), function ($query) use ($request) {
                if ($request->string('balance')->value() === 'outstanding') {
                    $query->whereRaw($this->outstandingBalanceSql());
                }
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $statusCounts = Booking::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $totalBookings = $statusCounts->sum();
        $confirmedCount = (int) ($statusCounts[BookingStatus::Confirmed->value] ?? 0);

        $outstandingBalanceTotal = (float) (Booking::query()
            ->selectRaw('coalesce(sum('.$this->outstandingPerBookingSql().'), 0) as total')
            ->value('total') ?? 0);
        $outstandingBalanceCount = Booking::query()->whereRaw($this->outstandingBalanceSql())->count();

        $pendingSupplierItemsCount = \App\Models\BookingItem::query()
            ->whereIn('status', [\App\Enums\BookingItemStatus::Pending, \App\Enums\BookingItemStatus::Requested])
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Confirmed))
            ->count();

        // Needs attention — bounded candidate rows, sorted by outstanding
        // balance in PHP via the existing model method (same house style as
        // DashboardController::bookingsNeedingAttention — never a second,
        // competing SQL sum).
        $attentionItems = Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->with(['customer', 'trip', 'items', 'payments'])
            ->latest('confirmed_at')
            ->limit(100)
            ->get()
            ->filter(fn (Booking $b) => $b->amountRemaining() > 0.0)
            ->sortByDesc(fn (Booking $b) => $b->amountRemaining())
            ->take(8)
            ->values();
        $attentionTotal = $outstandingBalanceCount;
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
            'attentionItems' => $attentionItems,
            'attentionTotal' => $attentionTotal,
            'attentionShown' => $attentionShown,
        ]);
    }

    /**
     * Same arithmetic as Booking::amountRemaining() (totalSellPrice -
     * totalPaid, voided payments excluded) expressed as a correlated SQL
     * subquery — needed for filtering/aggregating in SQL since the model
     * method only operates on already-loaded collections.
     */
    private function outstandingPerBookingSql(): string
    {
        return '(
            (select coalesce(sum(bi.sell_price), 0) from booking_items bi where bi.booking_id = bookings.id)
            - (select coalesce(sum(cp.amount), 0) from customer_payments cp where cp.booking_id = bookings.id and cp.voided_at is null)
        )';
    }

    private function outstandingBalanceSql(): string
    {
        return $this->outstandingPerBookingSql().' > 0';
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Booking::class);

        $customer = $request->filled('customer_id')
            ? Customer::findOrFail($request->integer('customer_id'))
            : null;

        $trip = $request->filled('trip_id')
            ? Trip::findOrFail($request->integer('trip_id'))
            : null;

        return view('bookings.create', compact('customer', 'trip'));
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $trip = Trip::findOrFail($request->integer('trip_id'));

        $booking = $bookings->createDirect($trip);

        activity()->performedOn($booking)->causedBy($request->user())->log('Booking created directly.');

        return redirect()
            ->route('bookings.show', $booking)
            ->with('status', 'Booking created.');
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

    public function show(Booking $booking): View
    {
        $this->authorize('view', $booking);

        $booking->load([
            'customer', 'trip',
            'acceptedQuotationVersion.lineItems',
            'items.supplier', 'items.supplierPayments',
            'checklistItems.doneBy',
            'payments', 'invoices',
        ]);

        $activities = Activity::forSubject($booking)->latest()->limit(20)->get();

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

        return view('bookings.show', compact(
            'booking', 'activities', 'destination',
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

        $booking->load(['customer', 'trip', 'company', 'items.supplier', 'payments']);

        return view('bookings.print', compact('booking'));
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): RedirectResponse
    {
        if ($booking->status !== BookingStatus::Confirmed) {
            abort(422, 'Only a confirmed booking can be cancelled.');
        }

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => $request->string('cancellation_reason')->value() ?: null,
        ]);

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
