<?php

namespace App\Http\Controllers;

use App\Enums\TripStatus;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Trip;
use App\Services\CustomerHistoryService;
use App\Services\FormSuggestionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    /** Timeline rows shown before "Show all". */
    private const HISTORY_ROWS = 30;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Customer::class);

        $query = Customer::query()
            ->ownedBy($request->string('owner')->value())
            ->withCount('bookings')
            ->with([
                'owner',
                'enquiries' => fn ($q) => $q->latest()->limit(1),
                'trips' => fn ($q) => $q->latest('start_date'),
                // Bounded to this page's 20 customers (not every booking in
                // the table) — items/payments loaded once so the card's
                // financial summary can reuse Booking::totalCharged() /
                // totalPaid() / amountRemaining() instead of re-deriving
                // the arithmetic in the view.
                'bookings.items', 'bookings.payments', 'bookings.refunds', 'bookings.invoices',
            ])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($query) use ($search) {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('phone', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%");
                });
            });

        match ($request->string('filter')->value()) {
            'with_bookings' => $query->whereHas('bookings'),
            'upcoming_trips' => $query->whereHas('trips', fn ($q) => $q
                ->where('status', '!=', TripStatus::Cancelled)
                ->where('start_date', '>=', now()->toDateString())),
            'with_balance' => $query->whereHas('bookings', fn ($q) => $q->billable()->withBalanceDue()),
            'recent' => $query->where('created_at', '>=', now()->startOfMonth()),
            default => null,
        };

        $customers = $query->latest()->paginate(20)->withQueryString();

        // Per-card financial/travel summary, computed once here from the
        // already-eager-loaded collections (same reasoning as the
        // Customer 360 profile) so the view never re-derives this math.
        $customers->getCollection()->transform(function (Customer $customer) {
            // Cancelled bookings are left out, as on the Money page.
            $billable = $customer->bookings->filter->isBillable();
            $customer->billableCount = $billable->count();
            $customer->totalBookingValue = $billable->sum(fn ($b) => $b->totalCharged());
            $customer->totalCollected = $billable->sum(fn ($b) => $b->totalPaid());
            $customer->outstandingBalance = $billable->sum(fn ($b) => max(0, $b->amountRemaining()));
            // Trips arrive latest first, so the nearest one is the last match.
            $customer->upcomingTrip = $customer->trips->last(fn ($t) => $t->status !== TripStatus::Cancelled
                && $t->start_date !== null
                && $t->start_date->gte(today()));

            return $customer;
        });

        $total = Customer::count();
        $withBookings = Customer::whereHas('bookings')->count();

        $stats = [
            'total' => $total,
            'withBookings' => $withBookings,
            'withBookingsPct' => $total > 0 ? (int) round($withBookings / $total * 100) : 0,
            'upcomingTrips' => Customer::whereHas('trips', fn ($q) => $q
                ->where('status', '!=', TripStatus::Cancelled)
                ->where('start_date', '>=', now()->toDateString()))->count(),
            'nextTravelDate' => Trip::query()
                ->where('status', '!=', TripStatus::Cancelled)
                ->where('start_date', '>=', now()->toDateString())
                ->orderBy('start_date')
                ->value('start_date'),
            'addedThisMonth' => Customer::where('created_at', '>=', now()->startOfMonth())->count(),
            'withBalance' => Customer::whereHas('bookings', fn ($q) => $q->billable()->withBalanceDue())->count(),
            'outstandingTotal' => (float) Booking::query()->billable()->withBalanceDue()->toBase()->sum(Booking::balanceDueExpression()),
        ];

        return view('customers.index', compact('customers', 'stats'));
    }

    public function create(FormSuggestionService $suggestions): View
    {
        $this->authorize('create', Customer::class);

        return view('customers.create', [
            'cities' => $suggestions->values(Customer::class, 'city'),
            'countries' => $suggestions->values(Customer::class, 'country'),
        ]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $customer = Customer::create($request->validated());

        activity()->performedOn($customer)->causedBy(request()->user())
            ->log("Customer \"{$customer->name}\" created.");

        if ($request->query('then') === 'another') {
            return redirect()
                ->route('customers.create')
                ->with('status', "Customer \"{$customer->name}\" created. Ready for the next one.");
        }

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', "Customer \"{$customer->name}\" created.");
    }

    public function show(Request $request, Customer $customer, CustomerHistoryService $history): View
    {
        $this->authorize('view', $customer);

        $customer->load([
            'enquiries' => fn ($query) => $query->latest(),
            'leads' => fn ($query) => $query->latest(),
        ]);

        $trips = $history->trips($customer);
        $stages = $history->byStage($trips);
        $bookings = $trips->flatMap->bookings;

        // A cancelled booking has no value and nothing left to collect. Money
        // already received on one is real, so it stays in the collected total
        // and is named separately: it may have to be refunded.
        [$billable, $cancelled] = $bookings->partition->isBillable();

        $timeline = $history->timeline($customer, $trips);
        $allHistory = $request->query('history') === 'all';
        $followUps = $history->followUps($customer)->pending();

        return view('customers.show', [
            'customer' => $customer,
            'stages' => $stages,
            'tripTotal' => $trips->count(),
            'places' => $stages->only(['now', 'taken'])->flatten(1)->countBy('destination'),
            'totalBookingValue' => $billable->sum(fn ($booking) => $booking->totalCharged()),
            'totalCollected' => $bookings->sum(fn ($booking) => $booking->totalPaid()),
            'collectedOnCancelled' => $cancelled->sum(fn ($booking) => $booking->totalPaid()),
            'outstandingBalance' => $billable->sum(fn ($booking) => max(0, $booking->amountRemaining())),
            'customerPayments' => $bookings->flatMap->payments->sortByDesc('paid_at')->values(),
            // Nothing is asked for twice: a lead that became an enquiry shows as the enquiry.
            'openLeads' => $customer->leads->whereNotIn('id', $customer->enquiries->pluck('lead_id')->filter()),
            'tripByEnquiryId' => $trips->whereNotNull('enquiry_id')->keyBy('enquiry_id'),
            'quotations' => $trips->pluck('quotation')->filter()->values(),
            'followUpTotal' => (clone $followUps)->count(),
            'followUps' => $followUps->with('followupable')->orderBy('due_at')->limit(10)->get(),
            'timelineTotal' => $timeline->count(),
            'timeline' => $allHistory ? $timeline : $timeline->take(self::HISTORY_ROWS),
        ]);
    }

    public function edit(Customer $customer, FormSuggestionService $suggestions): View
    {
        $this->authorize('update', $customer);

        return view('customers.edit', [
            'customer' => $customer,
            'cities' => $suggestions->values(Customer::class, 'city'),
            'countries' => $suggestions->values(Customer::class, 'country'),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->validated());

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', 'Customer updated.');
    }
}
