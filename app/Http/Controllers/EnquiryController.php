<?php

namespace App\Http\Controllers;

use App\Enums\EnquiryStatus;
use App\Http\Requests\Enquiry\StoreEnquiryRequest;
use App\Http\Requests\Enquiry\UpdateEnquiryRequest;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class EnquiryController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Enquiry::class);

        $enquiries = Enquiry::query()
            ->with(['customer', 'followUps' => fn ($q) => $q->pending()->orderBy('due_at')->limit(1)])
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
            ->when($request->filled('follow_up'), function ($query) use ($request) {
                match ($request->string('follow_up')->value()) {
                    'overdue' => $query->whereHas('followUps', fn ($q) => $q->overdue()),
                    'none' => $query->doesntHave('followUps'),
                    default => null,
                };
            })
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
        $enquiryFollowUpQuery = fn () => FollowUp::query()->where('followupable_type', Enquiry::class);
        $overdueFollowUpCount = $enquiryFollowUpQuery()->overdue()->count();
        $dueTodayFollowUpCount = $enquiryFollowUpQuery()->dueToday()->where('due_at', '>=', now())->count();

        $upcomingTravelCount = Enquiry::query()
            ->whereIn('status', [EnquiryStatus::New, EnquiryStatus::Planning])
            ->whereBetween('start_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->count();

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
            'attentionItems' => $attentionItems,
            'attentionTotal' => $attentionTotal,
            'attentionShown' => $attentionShown,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Enquiry::class);

        // Pre-select the customer when arriving from a customer's profile.
        $customer = $request->filled('customer_id')
            ? Customer::findOrFail($request->integer('customer_id'))
            : null;

        return view('enquiries.create', compact('customer'));
    }

    public function store(StoreEnquiryRequest $request): RedirectResponse
    {
        $enquiry = Enquiry::create($request->validated());

        activity()->performedOn($enquiry)->causedBy(request()->user())
            ->log("Enquiry for \"{$enquiry->destination}\" created.");

        return redirect()
            ->route('enquiries.show', $enquiry)
            ->with('status', 'Enquiry created.');
    }

    public function show(Enquiry $enquiry): View
    {
        $this->authorize('view', $enquiry);

        $enquiry->load('customer', 'lead', 'trip.quotation.versions.lineItems', 'trip.bookings.items', 'trip.bookings.payments');
        $followUps = $enquiry->followUps()->pending()->orderBy('due_at')->get();
        $activities = Activity::forSubject($enquiry)->with('causer')->latest()->limit(20)->get();

        $quotation = $enquiry->trip?->quotation;
        $latestVersion = $quotation?->latestVersion();
        $booking = $enquiry->trip?->activeBooking();

        return view('enquiries.show', compact('enquiry', 'followUps', 'activities', 'quotation', 'latestVersion', 'booking'));
    }

    public function edit(Enquiry $enquiry): View
    {
        $this->authorize('update', $enquiry);

        return view('enquiries.edit', compact('enquiry'));
    }

    public function update(UpdateEnquiryRequest $request, Enquiry $enquiry): RedirectResponse
    {
        $originalStatus = $enquiry->status;

        $enquiry->update($request->validated());

        if ($enquiry->status !== $originalStatus) {
            activity()->performedOn($enquiry)->causedBy(request()->user())
                ->log("Enquiry status changed from {$originalStatus->label()} to {$enquiry->status->label()}.");
        }

        return redirect()
            ->route('enquiries.show', $enquiry)
            ->with('status', 'Enquiry updated.');
    }
}
