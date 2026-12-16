<?php

namespace App\Http\Controllers;

use App\Enums\TripStatus;
use App\Http\Requests\Trip\StoreTripRequest;
use App\Http\Requests\Trip\UpdateTripRequest;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Trip;
use App\Services\CustomerHistoryService;
use App\Services\FormSuggestionService;
use App\Services\SalesStageService;
use App\Services\SupplierAvailabilityService;
use App\Services\TripJourneyService;
use App\Support\BookingWorkspace;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class TripController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Trip::class);

        $today = now()->toDateString();

        // Shared by each count and by the filter that count links to.
        $readiness = [
            'missing_itinerary' => fn ($query) => $query->where('status', TripStatus::Ready)->doesntHave('itinerary'),
            'customer_answered' => fn ($query) => $query->whereHas('quotation.versions', fn ($versions) => $versions->waitingForTeam()),
            'departing_soon' => fn ($query) => $query
                ->whereIn('status', [TripStatus::Planning, TripStatus::Ready])
                ->whereDate('start_date', '>=', $today)
                ->whereDate('start_date', '<=', now()->addDays(7)->toDateString()),
        ];

        $trips = Trip::query()
            ->with(['customer', 'owner', 'itinerary', 'quotation.versions', 'bookings'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($query) use ($search) {
                    $query->whereLike('destination', "%{$search}%")
                        ->orWhereHas('customer', fn ($q) => $q
                            ->whereLike('name', "%{$search}%")
                            ->orWhereLike('phone', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->ownedBy($request->string('owner')->value())
            ->tap($readiness[$request->string('readiness')->value()] ?? fn () => null)
            // Next to leave first, then trips without dates, then finished
            // and cancelled ones with the most recent on top.
            ->orderByRaw("case when status in ('completed', 'cancelled') or coalesce(end_date, start_date) < ? then 2 when start_date is null then 1 else 0 end", [$today])
            ->orderByRaw("case when status not in ('completed', 'cancelled') and coalesce(end_date, start_date) >= ? then start_date end", [$today])
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $statusCounts = Trip::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $totalTrips = $statusCounts->sum();

        $activeTrips = Trip::query()->whereIn('status', [TripStatus::Planning, TripStatus::Ready])->count();

        $departingSoonCount = Trip::query()->tap($readiness['departing_soon'])->count();

        // "Ready to travel" but no itinerary built yet — a real operational
        // gap (not fabricated), since Itinerary is a genuine hasOne on Trip.
        $missingItineraryCount = Trip::query()->tap($readiness['missing_itinerary'])->count();

        // Cancelled trips need no more calls, and deleted ones cannot be opened.
        $overdueFollowUps = fn () => FollowUp::query()
            ->overdue()
            ->whereHasMorph('followupable', [Trip::class], fn ($q) => $q->where('status', '!=', TripStatus::Cancelled));
        $overdueFollowUpCount = $overdueFollowUps()->count();

        // Needs attention: the same two conditions the counts above measure,
        // so the panel can never claim "on track" while the total says
        // otherwise. Missing itineraries first, nearest departure on top.
        $attentionItems = Trip::query()
            ->tap($readiness['missing_itinerary'])
            ->with('customer')
            ->orderByRaw('case when start_date is null then 2 when start_date < ? then 1 else 0 end', [$today])
            ->orderBy('start_date')
            ->limit(8)
            ->get()
            ->map(fn (Trip $t) => ['type' => 'missing_itinerary', 'trip' => $t])
            ->concat($overdueFollowUps()->with('followupable.customer')->orderBy('due_at')->limit(8)->get()
                ->map(fn (FollowUp $f) => ['type' => 'overdue_follow_up', 'followUp' => $f, 'trip' => $f->followupable]))
            ->take(8)
            ->values();
        $attentionTotal = $missingItineraryCount + $overdueFollowUpCount;
        $attentionShown = $attentionItems->count();

        return view('trips.index', [
            'trips' => $trips,
            'statuses' => TripStatus::cases(),
            'statusCounts' => $statusCounts,
            'totalTrips' => $totalTrips,
            'activeTrips' => $activeTrips,
            'departingSoonCount' => $departingSoonCount,
            'missingItineraryCount' => $missingItineraryCount,
            'answeredCount' => Trip::query()->tap($readiness['customer_answered'])->count(),
            'overdueFollowUpCount' => $overdueFollowUpCount,
            'attentionItems' => $attentionItems,
            'attentionTotal' => $attentionTotal,
            'attentionShown' => $attentionShown,
        ]);
    }

    public function create(Request $request, FormSuggestionService $suggestions): View|RedirectResponse
    {
        $this->authorize('create', Trip::class);

        $customer = null;
        $enquiry = null;

        if ($request->filled('enquiry_id')) {
            $enquiry = Enquiry::with('customer')->findOrFail(Enquiry::idFromKey($request->query('enquiry_id')) ?? 0);
            $customer = $enquiry->customer;

            // An old tab or a saved link: the plan was started already.
            if ($enquiry->trip) {
                return redirect()->route('trips.show', $enquiry->trip);
            }
        } elseif ($request->filled('customer_id')) {
            $customer = Customer::findByKey($request->query('customer_id'));
        }

        return view('trips.create', [
            'enquiry' => $enquiry,
            'customer' => $enquiry ? $customer : $suggestions->chosenCustomer($request, $customer),
            'customers' => $suggestions->customers(),
            'destinations' => $suggestions->destinations(),
        ]);
    }

    public function store(StoreTripRequest $request, SalesStageService $sales): RedirectResponse
    {
        $trip = DB::transaction(function () use ($request, $sales) {
            // Two clicks or two people must not plan the same enquiry twice.
            $enquiry = $request->filled('enquiry_id')
                ? Enquiry::query()->lockForUpdate()->findOrFail($request->validated('enquiry_id'))
                : null;

            if ($enquiry?->trip) {
                return $enquiry->trip;
            }

            $trip = Trip::create([
                ...$request->safe()->except(['new_customer_name', 'new_customer_phone']),
                'customer_id' => $enquiry->customer_id ?? $request->resolveCustomerId(),
            ]);
            $sales->tripPlanned($trip);

            return $trip;
        });

        if (! $trip->wasRecentlyCreated) {
            return redirect()->route('trips.show', $trip)->with('status', 'This enquiry already had a trip. Here it is.');
        }

        activity()->performedOn($trip)->causedBy(request()->user())->log("Trip to \"{$trip->destination}\" created.");

        return redirect()
            ->route('trips.show', $trip)
            ->with('status', "Trip to \"{$trip->destination}\" created.");
    }

    public function show(Request $request, Trip $trip, TripJourneyService $journeys, CustomerHistoryService $history, SupplierAvailabilityService $suppliers, BookingWorkspace $workspace): View
    {
        $this->authorize('view', $trip);

        // A booked trip is arranged right here: services, prices, payments
        // and suppliers. An older (cancelled) booking can be opened by key.
        $bookings = $trip->bookings()->latest('id')->get();
        $booking = ($request->filled('booking') ? $bookings->firstWhere('id', Booking::idFromKey($request->query('booking'))) : null)
            ?? $bookings->first(fn (Booking $booking) => $booking->isBillable());

        if ($booking) {
            $this->authorize('view', $booking);
            $stage = $history->stage($trip);
            $followUps = $trip->followUps()->pending();

            return view('bookings.show', [
                ...$workspace->for($booking),
                'otherBookings' => $bookings->reject(fn (Booking $other) => $other->is($booking))->values(),
                'whatsApp' => WhatsApp::link($trip->customer->whatsapp ?: $trip->customer->phone, "Hello {$trip->customer->name}, about your trip to {$trip->destination}:"),
                'supplierCheck' => $trip->start_date && in_array($stage, ['now', 'upcoming'], true)
                    ? $suppliers->searchUrl($trip->destination, $trip->start_date, $trip->end_date)
                    : null,
                'followUpTotal' => (clone $followUps)->count(),
                'followUps' => $followUps->orderBy('due_at')->limit(20)->get(),
            ]);
        }

        $trip->load([
            'customer', 'enquiry.hotels', 'owner', 'travellers',
            'itinerary.days.items',
            'quotation.versions.lineItems',
            'bookings.items', 'bookings.payments', 'bookings.invoices',
        ]);

        $stage = $history->stage($trip);
        $followUps = $trip->followUps()->pending();
        $activities = Activity::forSubject($trip);

        return view('trips.show', [
            'trip' => $trip,
            'stage' => $stage,
            'journey' => $journeys->for($trip->enquiry, $trip),
            'supplierCheck' => $trip->start_date && in_array($stage, ['now', 'upcoming'], true)
                ? $suppliers->searchUrl($trip->destination, $trip->start_date, $trip->end_date)
                : null,
            'followUpTotal' => (clone $followUps)->count(),
            'followUps' => $followUps->orderBy('due_at')->limit(20)->get(),
            'activityTotal' => (clone $activities)->count(),
            'activities' => $activities->with('causer')->latest()->latest('id')->limit(20)->get(),
        ]);
    }

    public function edit(Trip $trip, FormSuggestionService $suggestions): View
    {
        $this->authorize('update', $trip);

        return view('trips.edit', [
            'trip' => $trip->load('customer'),
            'booking' => $trip->bookings()->billable()->latest('id')->first(),
            'destinations' => $suggestions->destinations(),
        ]);
    }

    public function update(UpdateTripRequest $request, Trip $trip): RedirectResponse
    {
        $originalStatus = $trip->status;

        $trip->update($request->validated());

        if ($trip->status !== $originalStatus) {
            activity()->performedOn($trip)->causedBy(request()->user())
                ->log("Trip status changed from {$originalStatus->label()} to {$trip->status->label()}.");
        }

        return redirect()
            ->route('trips.show', $trip)
            ->with('status', 'Trip updated.');
    }
}
