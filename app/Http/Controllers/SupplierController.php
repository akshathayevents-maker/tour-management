<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Enums\SupplierType;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Models\BookingItem;
use App\Models\Supplier;
use App\Rules\NotAlreadyASupplier;
use App\Services\FormSuggestionService;
use App\Services\SupplierAvailabilityService;
use App\Services\SupplierStatementService;
use App\Support\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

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

    /**
     * Add a hotel without leaving the enquiry or booking form. A hotel that
     * is already saved under that name and place is handed back, not copied.
     */
    public function quickHotel(Request $request, FormSuggestionService $suggestions): JsonResponse
    {
        $this->authorize('create', Supplier::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'operating_location' => ['nullable', 'string', 'max:255'],
            'hotel_category' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ], ['name.required' => 'Type the hotel name.']);

        $name = trim($data['name']);
        $location = trim((string) ($data['operating_location'] ?? '')) ?: null;
        $hotel = NotAlreadyASupplier::find($name, SupplierType::Hotel->value, $location);
        $existing = (bool) $hotel;

        if ($hotel) {
            // Saved before without a type: what was just picked fills the gap.
            $hotel->update(['is_active' => true, 'hotel_category' => $hotel->hotel_category ?: ($data['hotel_category'] ?? null)]);
        }

        $hotel ??= Supplier::create([
            'name' => $name,
            'type' => SupplierType::Hotel,
            'hotel_category' => ($data['hotel_category'] ?? null) ?: null,
            'operating_location' => $location,
            'phone' => $data['phone'] ?? null,
        ]);

        $from = isset($data['from']) ? Carbon::createFromFormat('!Y-m-d', $data['from']) : null;
        $to = isset($data['to']) ? Carbon::createFromFormat('!Y-m-d', $data['to']) : null;

        return response()->json([
            'hotel' => $suggestions->hotelsById([$hotel->id], $from, $from && $to?->gte($from) ? $to : $from)->first(),
            'existing' => $existing,
        ], $existing ? 200 : 201);
    }

    /** Services listed at first. "Show all" lists the rest. */
    private const SERVICE_LIMIT = 40;

    public function show(Request $request, Supplier $supplier): View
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

        $stages = $this->servicesByStage($supplier->bookingItems);
        $serviceTotal = $supplier->bookingItems->count();
        $showAll = $request->query('services') === 'all';

        // Each item's own calculation, summed. Cancelled services and
        // cancelled bookings owe nothing, the same rule as the Money page.
        $live = $stages->except('dropped')->flatten(1);
        $totalCost = (float) $live->sum('cost');
        $totalPaid = (float) $live->sum(fn (BookingItem $item) => $item->totalPaidToSupplier());
        $totalPayable = (float) $live->sum(fn (BookingItem $item) => max(0, $item->amountPayable() ?? 0));
        $paidOnCancelled = (float) $stages->get('dropped', collect())->sum(fn (BookingItem $item) => $item->totalPaidToSupplier());

        $payments = $supplier->bookingItems
            ->flatMap(fn (BookingItem $item) => $item->supplierPayments->map(fn ($payment) => tap($payment, fn ($p) => $p->setRelation('bookingItem', $item))))
            ->sortByDesc('paid_at');

        $activities = Activity::forSubject($supplier);

        return view('suppliers.show', [
            ...compact('supplier', 'totalCost', 'totalPaid', 'totalPayable', 'paidOnCancelled', 'notes', 'noteTotal', 'today', 'stages', 'serviceTotal'),
            'bookingCount' => $live->pluck('booking_id')->unique()->count(),
            'withoutCost' => $live->whereNull('cost')->count(),
            'serviceLimit' => $showAll ? $serviceTotal : self::SERVICE_LIMIT,
            'recentPayments' => $payments->take(10)->values(),
            'paymentTotal' => $payments->count(),
            'activityTotal' => (clone $activities)->count(),
            'activities' => $activities->with('causer')->latest()->latest('id')->limit(20)->get(),
        ]);
    }

    /**
     * Services in reading order: running now, next to come, undated, then
     * finished with the latest first, then cancelled. A service without its
     * own date takes the dates of its trip.
     *
     * @return Collection<string, Collection<int, BookingItem>> only stages that have services
     */
    private function servicesByStage(Collection $items): Collection
    {
        $starts = fn (BookingItem $item) => $item->start_at ?? $item->booking->trip?->start_date;
        $ends = fn (BookingItem $item) => $item->start_at ? ($item->end_at ?? $item->start_at) : ($item->booking->trip?->end_date ?? $starts($item));

        $groups = $items->groupBy(fn (BookingItem $item) => match (true) {
            $item->status === BookingItemStatus::Cancelled, ! $item->booking->isBillable() => 'dropped',
            $starts($item) === null => 'undated',
            $starts($item)->copy()->startOfDay()->gt(today()) => 'upcoming',
            $ends($item)->copy()->startOfDay()->gte(today()) => 'now',
            default => 'taken',
        });

        return collect(['now', 'upcoming', 'undated', 'taken', 'dropped'])
            ->filter(fn (string $stage) => $groups->has($stage))
            ->mapWithKeys(fn (string $stage) => [$stage => (in_array($stage, ['now', 'upcoming'], true)
                ? $groups[$stage]->sortBy($starts)
                : $groups[$stage]->sortByDesc($starts))->values()]);
    }

    /** A printable statement of what the supplier charged, was paid and is still owed. */
    public function statement(Request $request, Supplier $supplier, SupplierStatementService $statements): View
    {
        $this->authorize('view', $supplier);

        $everything = $request->query('show') === 'all';
        $statement = $statements->for($supplier, $everything);
        $company = $request->user()->company;

        return view('suppliers.statement', [
            'supplier' => $supplier,
            'company' => $company,
            'statement' => $statement,
            'everything' => $everything,
            'whatsApp' => WhatsApp::link($supplier->whatsapp ?: $supplier->phone, WhatsApp::supplierStatement($supplier, $statement, $company)),
        ]);
    }

    public function edit(Supplier $supplier, FormSuggestionService $suggestions): View
    {
        $this->authorize('update', $supplier);

        return view('suppliers.edit', ['supplier' => $supplier, 'locations' => $suggestions->values(Supplier::class, 'operating_location')]);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return redirect()
            ->route('suppliers.show', $supplier)
            ->with('status', 'Supplier updated.');
    }
}
