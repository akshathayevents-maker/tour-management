<?php

namespace App\Http\Controllers;

use App\Enums\EnquiryStatus;
use App\Http\Requests\Enquiry\StoreEnquiryRequest;
use App\Http\Requests\Enquiry\UpdateEnquiryRequest;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Services\FormSuggestionService;
use App\Services\ReferrerService;
use App\Services\SalesStageService;
use App\Services\SupplierAvailabilityService;
use App\Services\TripJourneyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class EnquiryController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Enquiry::class);

        // Shared by the "travelling within 7 days" tile and the filter it links to.
        $travelsSoon = fn ($query) => $query
            ->whereIn('status', [EnquiryStatus::New, EnquiryStatus::Planning])
            ->whereDate('start_date', '>=', now()->toDateString())
            ->whereDate('start_date', '<=', now()->addDays(7)->toDateString());

        $enquiries = Enquiry::query()
            ->with(['customer', 'owner', 'hotels', 'followUps' => fn ($q) => $q->pending()->orderBy('due_at')->limit(1)])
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
            ->when($request->filled('follow_up'), function ($query) use ($request) {
                match ($request->string('follow_up')->value()) {
                    'overdue' => $query->whereHas('followUps', fn ($q) => $q->overdue()),
                    'none' => $query->whereIn('status', [EnquiryStatus::New, EnquiryStatus::Planning])
                        ->whereDoesntHave('followUps', fn ($q) => $q->pending()),
                    default => null,
                };
            })
            ->when($request->string('travel')->value() === 'soon', $travelsSoon)
            ->latest()
            ->paginate(20)
            ->withQueryString();

        // Status distribution — same groupBy pattern DashboardController
        // uses for its enquiry breakdown, reused here for the pipeline
        // strip. Company-scoped automatically via Enquiry's global scope.
        $statusCounts = Enquiry::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $totalEnquiries = $statusCounts->sum();
        $activeEnquiries = Enquiry::query()->whereIn('status', [EnquiryStatus::New, EnquiryStatus::Planning])->count();
        $confirmedEnquiries = (int) ($statusCounts[EnquiryStatus::Confirmed->value] ?? 0);
        $conversionRate = $totalEnquiries > 0 ? round($confirmedEnquiries / $totalEnquiries * 100) : null;

        // Enquiry follow-ups only (the polymorphic FollowUp table also
        // holds Lead/Customer/Trip follow-ups — scope every count/row to
        // this subject type so the enquiry workspace never shows someone
        // else's reminder).
        // dueToday() and overdue() both match a follow-up that was due
        // earlier today (pending + whereDate(due_at)=today overlaps with
        // pending + due_at < now()) — without the extra ->where() below
        // that item would be double-counted and shown twice. "Already
        // overdue" wins the classification.
        $enquiryFollowUpQuery = fn () => FollowUp::query()->whereHasMorph('followupable', [Enquiry::class]);
        $overdueFollowUpCount = $enquiryFollowUpQuery()->overdue()->count();
        $dueTodayFollowUpCount = $enquiryFollowUpQuery()->dueToday()->where('due_at', '>=', now())->count();

        $upcomingTravelCount = Enquiry::query()->tap($travelsSoon)->count();

        // Needs-attention: bounded candidate rows (not every overdue/due-
        // today follow-up in the table), eager-loaded once, then sorted by
        // urgency in PHP — same house style as DashboardController's
        // bookingsNeedingAttention rather than a second competing query.
        $overdueFollowUps = $enquiryFollowUpQuery()->overdue()->with('followupable.customer')->orderBy('due_at')->limit(8)->get();
        $dueTodayFollowUps = $enquiryFollowUpQuery()->dueToday()->where('due_at', '>=', now())->with('followupable.customer')->orderBy('due_at')->limit(8)->get();

        $attentionItems = $overdueFollowUps->map(fn (FollowUp $f) => ['followUp' => $f, 'reason' => 'overdue'])
            ->concat($dueTodayFollowUps->map(fn (FollowUp $f) => ['followUp' => $f, 'reason' => 'due_today']))
            ->filter(fn ($row) => $row['followUp']->followupable !== null)
            ->take(8)
            ->values();
        $attentionTotal = $overdueFollowUpCount + $dueTodayFollowUpCount;
        $attentionShown = $attentionItems->count();

        return view('enquiries.index', [
            'enquiries' => $enquiries,
            'statuses' => EnquiryStatus::cases(),
            'statusCounts' => $statusCounts,
            'totalEnquiries' => $totalEnquiries,
            'activeEnquiries' => $activeEnquiries,
            'conversionRate' => $conversionRate,
            'confirmedEnquiries' => $confirmedEnquiries,
            'overdueFollowUpCount' => $overdueFollowUpCount,
            'dueTodayFollowUpCount' => $dueTodayFollowUpCount,
            'upcomingTravelCount' => $upcomingTravelCount,
            'unplannedCount' => Enquiry::query()
                ->whereIn('status', [EnquiryStatus::New, EnquiryStatus::Planning])
                ->whereDoesntHave('followUps', fn ($q) => $q->pending())
                ->count(),
            'attentionItems' => $attentionItems,
            'attentionTotal' => $attentionTotal,
            'attentionShown' => $attentionShown,
        ]);
    }

    public function create(Request $request, FormSuggestionService $suggestions): View
    {
        $this->authorize('create', Enquiry::class);

        // Pre-select the customer when arriving from a customer's profile.
        $customer = $request->filled('customer_id')
            ? Customer::findByKey($request->query('customer_id'))
            : null;

        return view('enquiries.create', [
            'customer' => $suggestions->chosenCustomer($request, $customer),
            'customers' => $suggestions->customers(),
            'destinations' => $suggestions->destinations(),
            'hotels' => $suggestions->chosenHotels($request),
            'referral' => app(ReferrerService::class)->formData($request->session()->hasOldInput() ? old('referrer') : $request->query('referrer')),
        ]);
    }

    public function store(StoreEnquiryRequest $request, SalesStageService $sales): RedirectResponse
    {
        $enquiry = DB::transaction(function () use ($request, $sales) {
            $enquiry = Enquiry::create([
                ...$request->enquiryFields(except: [...StoreEnquiryRequest::NEW_CUSTOMER_FIELDS, ...StoreEnquiryRequest::REFERRAL_INPUTS, ...StoreEnquiryRequest::REFERRAL_COLUMNS, 'follow_up_on']),
                ...$request->referralFields($request->referrerContact()),
                'customer_id' => $request->resolveCustomerId(),
            ]);
            $enquiry->hotels()->sync($request->hotelIds() ?? []);
            $sales->adoptEnquiry($enquiry);
            $request->scheduleFirstFollowUp($enquiry, 'Follow up on enquiry');

            return $enquiry;
        });

        activity()->performedOn($enquiry)->causedBy(request()->user())
            ->log("Enquiry for \"{$enquiry->destination}\" created.");
        if ($enquiry->referrer) {
            activity()->performedOn($enquiry)->causedBy(request()->user())->log("Referred by {$enquiry->referrer->name}.");
        }

        return redirect()
            ->route('enquiries.show', $enquiry)
            ->with('status', 'Enquiry created.');
    }

    public function show(Enquiry $enquiry, TripJourneyService $journeys, SupplierAvailabilityService $suppliers): View
    {
        $this->authorize('view', $enquiry);

        $enquiry->load([
            'customer', 'owner', 'lead', 'hotels', 'referrer', 'commission', 'trip.travellers', 'trip.itinerary.days.items',
            'trip.quotation.versions.lineItems', 'trip.bookings.items', 'trip.bookings.payments', 'trip.bookings.refunds', 'trip.bookings.invoices',
        ]);

        $followUps = $enquiry->followUps()->pending();
        $activities = Activity::forSubject($enquiry);

        return view('enquiries.show', [
            'enquiry' => $enquiry,
            'trip' => $enquiry->trip,
            'journey' => $journeys->for($enquiry, $enquiry->trip),
            'otherTrips' => $enquiry->customer->trips()
                ->when($enquiry->trip, fn ($query) => $query->whereKeyNot($enquiry->trip->id))
                ->whereHas('bookings', fn ($query) => $query->billable())
                ->count(),
            'supplierCheck' => $enquiry->status->isOpen() && $enquiry->start_date
                ? $suppliers->searchUrl($enquiry->destination, $enquiry->start_date, $enquiry->end_date)
                : null,
            'followUpTotal' => (clone $followUps)->count(),
            'followUps' => $followUps->orderBy('due_at')->limit(20)->get(),
            'activityTotal' => (clone $activities)->count(),
            'activities' => $activities->with('causer')->latest()->latest('id')->limit(20)->get(),
        ]);
    }

    public function edit(Request $request, Enquiry $enquiry, FormSuggestionService $suggestions): View
    {
        $this->authorize('update', $enquiry);

        return view('enquiries.edit', [
            'enquiry' => $enquiry->load('customer'),
            'destinations' => $suggestions->destinations(),
            'hotels' => $suggestions->chosenHotels($request, $enquiry),
            'referral' => app(ReferrerService::class)->formData($request->session()->hasOldInput()
                ? old('referrer')
                : ($enquiry->referred_by_contact_id ? 'contact:'.$enquiry->referred_by_contact_id : null)),
        ]);
    }

    public function update(UpdateEnquiryRequest $request, Enquiry $enquiry, SalesStageService $sales): RedirectResponse
    {
        DB::transaction(function () use ($request, $enquiry, $sales) {
            $fields = $request->enquiryFields(except: [...UpdateEnquiryRequest::REFERRAL_INPUTS, ...UpdateEnquiryRequest::REFERRAL_COLUMNS, 'referral_shown']);
            $before = $enquiry->referred_by_contact_id;
            $this->saveWithStatus($enquiry, $request->changesReferral() ? [...$fields, ...$request->referralFields($request->referrerContact())] : $fields, $sales);

            if ($enquiry->referred_by_contact_id !== $before) {
                activity()->performedOn($enquiry)->causedBy($request->user())->log($enquiry->referred_by_contact_id
                    ? "Referral credited to {$enquiry->referrer()->first()?->name}."
                    : 'Referral credit removed.');
            }

            if (($hotels = $request->hotelIds()) !== null) {
                $enquiry->hotels()->sync($hotels);
            }
        });

        return redirect()
            ->route('enquiries.show', $enquiry)
            ->with('status', 'Enquiry updated.');
    }

    public function markLost(Request $request, Enquiry $enquiry, SalesStageService $sales): RedirectResponse
    {
        $this->authorize('update', $enquiry);

        abort_unless($enquiry->status->isOpen(), 422, 'Only an open enquiry can be marked lost.');

        $validated = $request->validate(['lost_reason' => ['required', 'string', 'max:2000']]);

        $this->saveWithStatus($enquiry, ['status' => EnquiryStatus::Lost->value, ...$validated], $sales);

        return redirect()->route('enquiries.show', $enquiry)->with('status', 'Enquiry marked lost.');
    }

    /** Saves the enquiry, logs a status change, and lets its lead follow. */
    private function saveWithStatus(Enquiry $enquiry, array $attributes, SalesStageService $sales): void
    {
        $original = $enquiry->status;

        // A reason only describes an enquiry that did not go ahead.
        if (! in_array($attributes['status'], [EnquiryStatus::Lost->value, EnquiryStatus::Cancelled->value], true)) {
            $attributes['lost_reason'] = null;
        }

        DB::transaction(function () use ($enquiry, $attributes, $original, $sales) {
            $enquiry->update($attributes);

            if ($enquiry->status === $original) {
                return;
            }

            activity()->performedOn($enquiry)->causedBy(request()->user())
                ->log("Enquiry status changed from {$original->label()} to {$enquiry->status->label()}."
                    .($enquiry->lost_reason ? " Reason: {$enquiry->lost_reason}" : ''));

            $sales->enquiryStatusChanged($enquiry);
        });
    }
}
