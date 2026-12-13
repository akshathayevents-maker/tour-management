<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Enums\SupplierType;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Models\BookingItem;
use App\Models\Supplier;
use App\Services\FormSuggestionService;
use App\Services\SupplierAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function __construct(private SupplierAvailabilityService $availability) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Supplier::class);

        // Two dates turn the list into a call sheet for a customer's trip.
        // Nobody is hidden: suppliers who said no go last, with their reason.
        $checking = $request->filled('available_from');
        $from = $checking ? Carbon::parse($request->input('available_from'))->startOfDay() : today();
        $to = $checking && $request->filled('available_to') ? Carbon::parse($request->input('available_to'))->startOfDay()->max($from) : $from->copy();

        $suppliers = Supplier::query()
            ->when($request->filled('q'), fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', "%{$request->string('q')}%")
                ->orWhereLike('phone', "%{$request->string('q')}%")))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->when($request->filled('location'), function ($query) use ($request) {
                $location = $request->string('location')->toString();

                if ($location === '__unspecified__') {
                    $query->whereNull('operating_location');
                } else {
                    $query->where('operating_location', $location);
                }
            })
            ->when($checking, fn ($query) => $query
                ->withExists(['availabilities as said_no' => fn ($q) => $q->notAvailable($from, $to)])
                ->orderBy('said_no'))
            ->with(['bookingItems.booking'])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $locations = Supplier::query()
            ->whereNotNull('operating_location')
            ->distinct()
            ->orderBy('operating_location')
            ->pluck('operating_location');

        return view('suppliers.index', [
            'suppliers' => $suppliers,
            'onDates' => $this->availability->onDates($suppliers->getCollection(), $from, $to),
            'types' => SupplierType::cases(),
            'locations' => $locations,
            'checking' => $checking,
            'from' => $from,
            'to' => $to,
            'totalSuppliers' => Supplier::count(),
            'typeCounts' => Supplier::query()
                ->selectRaw('type, count(*) as aggregate')
                ->groupBy('type')
                ->toBase()
                ->pluck('aggregate', 'type'),
            ...$this->counts($from, $to),
        ]);
    }

    /**
     * Whole-company counts for the page header and the summary bar. The three
     * groups use the same order as SupplierAvailabilityService (a recorded
     * "no" first, then our own bookings) and add up to the active total.
     */
    private function counts(Carbon $from, Carbon $to): array
    {
        $active = fn () => Supplier::query()->where('is_active', true);

        $total = $active()->count();
        $notAvailable = $active()->whereHas('availabilities', fn ($q) => $q->notAvailable($from, $to))->count();
        $booked = $active()
            ->whereDoesntHave('availabilities', fn ($q) => $q->notAvailable($from, $to))
            ->whereHas('bookingItems', fn ($q) => $q->onDates($from, $to))
            ->count();

        return [
            'activeSuppliers' => $total,
            'notAvailableCount' => $notAvailable,
            'bookedCount' => $booked,
            'openCount' => $total - $notAvailable - $booked,
            'upcomingCommitments' => Supplier::query()
                ->whereHas('bookingItems', fn ($q) => $q
                    ->whereIn('status', BookingItemStatus::activeForConflicts())
                    ->where('start_at', '>', now()))
                ->count(),
        ];
    }

    public function create(FormSuggestionService $suggestions): View
    {
        $this->authorize('create', Supplier::class);

        return view('suppliers.create', ['locations' => $suggestions->values(Supplier::class, 'operating_location')]);
    }

    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::create($request->validated());

        if ($request->query('then') === 'another') {
            // Suppliers are usually added a place at a time.
            return redirect()
                ->route('suppliers.create', array_filter([
                    'type' => $supplier->type?->value,
                    'operating_location' => $supplier->operating_location,
                ]))
                ->with('status', "Supplier \"{$supplier->name}\" created. Ready for the next one.");
        }

        return redirect()
            ->route('suppliers.show', $supplier)
            ->with('status', "Supplier \"{$supplier->name}\" added.");
    }

    public function show(Supplier $supplier): View
    {
        $this->authorize('view', $supplier);

        $supplier->load([
            'bookingItems.booking.customer', 'bookingItems.booking.trip', 'bookingItems.supplierPayments',
        ]);

        // Dates that have passed no longer matter to anyone calling them.
        $notes = $supplier->availabilities()->whereDate('ends_on', '>=', today());
        $noteTotal = (clone $notes)->count();
        $notes = $notes->with('createdBy')->orderBy('starts_on')->orderBy('id')->limit(20)->get();
        $today = $this->availability->onDates(collect([$supplier]), today(), today())[$supplier->id];

        // Aggregated by summing each item's own existing calculation
        // methods (BookingItem::totalPaidToSupplier() / amountPayable())
        // — same approach already established on the Booking detail hero
        // and the Money page's SQL equivalent — never a second, competing
        // formula.
        $totalCost = (float) $supplier->bookingItems->sum('cost');
        $totalPaid = (float) $supplier->bookingItems->sum(fn (BookingItem $item) => $item->totalPaidToSupplier());
        $totalPayable = (float) $supplier->bookingItems->sum(fn (BookingItem $item) => max(0, $item->amountPayable() ?? 0));

        $recentPayments = $supplier->bookingItems
            ->flatMap(fn (BookingItem $item) => $item->supplierPayments->map(fn ($payment) => tap($payment, fn ($p) => $p->setRelation('bookingItem', $item))))
            ->sortByDesc('paid_at')
            ->take(10)
            ->values();

        return view('suppliers.show', compact('supplier', 'totalCost', 'totalPaid', 'totalPayable', 'recentPayments', 'notes', 'noteTotal', 'today'));
    }

    public function edit(Supplier $supplier): View
    {
        $this->authorize('update', $supplier);

        $locations = Supplier::query()->whereNotNull('operating_location')->distinct()->orderBy('operating_location')->pluck('operating_location');

        return view('suppliers.edit', compact('supplier', 'locations'));
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return redirect()
            ->route('suppliers.show', $supplier)
            ->with('status', 'Supplier updated.');
    }
}
