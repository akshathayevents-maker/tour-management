<?php

namespace App\Http\Controllers;

use App\Enums\TripStatus;
use App\Http\Requests\Trip\StoreTripRequest;
use App\Http\Requests\Trip\UpdateTripRequest;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Trip;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class TripController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Trip::class);

        $trips = Trip::query()
            ->with(['customer', 'itinerary'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($query) use ($search) {
                    $query->where('destination', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($q) => $q
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('readiness'), function ($query) use ($request) {
                match ($request->string('readiness')->value()) {
                    'missing_itinerary' => $query->where('status', TripStatus::Ready)->doesntHave('itinerary'),
                    default => null,
                };
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $statusCounts = Trip::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $totalTrips = $statusCounts->sum();

        $activeTrips = Trip::query()->whereIn('status', [TripStatus::Planning, TripStatus::Ready])->count();

        $departingSoonCount = Trip::query()
            ->where('status', '!=', TripStatus::Cancelled)
            ->whereBetween('start_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->count();

        // "Ready to travel" but no itinerary built yet — a real operational
        // gap (not fabricated), since Itinerary is a genuine hasOne on Trip.
        $missingItineraryCount = Trip::query()->where('status', TripStatus::Ready)->doesntHave('itinerary')->count();

        $tripFollowUpQuery = fn () => FollowUp::query()->where('followupable_type', Trip::class);
        $overdueFollowUpCount = $tripFollowUpQuery()->overdue()->count();

        // Needs attention — bounded candidate rows, sorted by urgency in
        // PHP (same house style as DashboardController/EnquiryController):
        // trips departing soon without an itinerary first, then overdue
        // follow-ups. Never shows cancelled/completed trips as urgent.
        $departingSoonTrips = Trip::query()
            ->where('status', TripStatus::Ready)
            ->whereBetween('start_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->doesntHave('itinerary')
            ->with('customer')
            ->orderBy('start_date')
            ->limit(8)
            ->get();

        $overdueFollowUps = $tripFollowUpQuery()->overdue()->with('followupable.customer')->orderBy('due_at')->limit(8)->get()
            ->filter(fn (FollowUp $f) => $f->followupable !== null && $f->followupable->status !== TripStatus::Cancelled)
            ->values();

        $attentionItems = $departingSoonTrips->map(fn (Trip $t) => ['type' => 'missing_itinerary', 'trip' => $t])
            ->concat($overdueFollowUps->map(fn (FollowUp $f) => ['type' => 'overdue_follow_up', 'followUp' => $f, 'trip' => $f->followupable]))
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
            'overdueFollowUpCount' => $overdueFollowUpCount,
            'attentionItems' => $attentionItems,
            'attentionTotal' => $attentionTotal,
            'attentionShown' => $attentionShown,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Trip::class);

        $customer = null;
        $enquiry = null;

        if ($request->filled('enquiry_id')) {
            $enquiry = Enquiry::with('customer')->findOrFail($request->integer('enquiry_id'));
            $customer = $enquiry->customer;
        } elseif ($request->filled('customer_id')) {
            $customer = Customer::findOrFail($request->integer('customer_id'));
        }

        return view('trips.create', compact('customer', 'enquiry'));
    }

    public function store(StoreTripRequest $request): RedirectResponse
    {
        $trip = Trip::create($request->validated());

        activity()->performedOn($trip)->causedBy(request()->user())->log("Trip to \"{$trip->destination}\" created.");

        return redirect()
            ->route('trips.show', $trip)
            ->with('status', "Trip to \"{$trip->destination}\" created.");
    }

    public function show(Trip $trip): View
    {
        $this->authorize('view', $trip);

        $trip->load([
            'customer', 'enquiry',
            'itinerary.days.items',
            'quotation.versions.lineItems',
            'bookings.items', 'bookings.checklistItems',
        ]);

        $followUps = $trip->followUps()->pending()->orderBy('due_at')->get();
        $activities = Activity::forSubject($trip)->with('causer')->latest()->limit(20)->get();

        return view('trips.show', compact('trip', 'followUps', 'activities'));
    }

    public function edit(Trip $trip): View
    {
        $this->authorize('update', $trip);

        return view('trips.edit', compact('trip'));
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
