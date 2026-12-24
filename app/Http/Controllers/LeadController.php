<?php

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Http\Requests\Lead\StoreLeadRequest;
use App\Http\Requests\Lead\UpdateLeadRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Services\FormSuggestionService;
use App\Services\LeadConversionService;
use App\Services\OwnershipService;
use App\Services\ReferrerService;
use App\Services\TripJourneyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Lead::class);

        $open = [LeadStatus::New, LeadStatus::Contacted, LeadStatus::Qualified, LeadStatus::QuotationSent];

        // One definition per contact state, shared by the filter and by the
        // count shown beside it so the two can never disagree.
        $contactStates = [
            'overdue' => fn ($query) => $query->whereHas('followUps', fn ($q) => $q->overdue()),
            // Once a lead has an enquiry, the next step is planned there.
            'none' => fn ($query) => $query->whereIn('status', $open)->doesntHave('enquiries')->whereDoesntHave('followUps', fn ($q) => $q->pending()),
        ];

        $leads = Lead::query()
            ->with(['owner', 'followUps' => fn ($q) => $q->pending()->orderBy('due_at')->limit(1)])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($query) use ($search) {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('phone', "%{$search}%")
                        ->orWhereLike('destination', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->ownedBy($request->string('owner')->value())
            ->tap($contactStates[$request->string('follow_up')->value()] ?? fn () => null)
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $statusCounts = Lead::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        // Everyone owed a call by the end of today, longest wait first.
        $toContact = FollowUp::query()
            ->pending()
            ->whereHasMorph('followupable', [Lead::class])
            ->where('due_at', '<=', now()->endOfDay());

        return view('leads.index', [
            'leads' => $leads,
            'statuses' => LeadStatus::cases(),
            'statusCounts' => $statusCounts,
            'totalLeads' => $statusCounts->sum(),
            'openLeads' => collect($open)->sum(fn (LeadStatus $status) => $statusCounts[$status->value] ?? 0),
            'overdueCount' => Lead::query()->tap($contactStates['overdue'])->count(),
            'unplannedCount' => Lead::query()->tap($contactStates['none'])->count(),
            'toContact' => (clone $toContact)->with('followupable')->orderBy('due_at')->limit(5)->get(),
            'toContactTotal' => $toContact->count(),
        ]);
    }

    public function create(FormSuggestionService $suggestions, OwnershipService $ownership): View
    {
        $this->authorize('create', Lead::class);

        return view('leads.create', [
            'destinations' => $suggestions->destinations(),
            'staff' => $ownership->staff(),
            'referral' => app(ReferrerService::class)->formData(old('referrer', request()->query('referrer'))),
        ]);
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $lead = DB::transaction(function () use ($request) {
            $lead = Lead::create($request->leadFields());
            $request->scheduleFirstFollowUp($lead, 'First call');

            return $lead;
        });

        if ($request->query('then') === 'another') {
            // Leads arrive in batches from one place, so keep the source.
            return redirect()
                ->route('leads.create', ['source' => $lead->source->value])
                ->with('status', "Lead \"{$lead->name}\" created. Ready for the next one.");
        }

        return redirect()
            ->route('leads.show', $lead)
            ->with('status', "Lead \"{$lead->name}\" created.");
    }

    public function show(Lead $lead, FormSuggestionService $suggestions, TripJourneyService $journeys): View
    {
        $this->authorize('view', $lead);

        $lead->load('customer', 'owner', 'enquiries.trip.bookings.items', 'enquiries.trip.bookings.payments', 'enquiries.trip.bookings.refunds', 'enquiries.trip.bookings.invoices', 'enquiries.trip.quotation.versions.lineItems');

        $sameNumber = $lead->isConverted() ? collect() : $suggestions->customersWithPhone($lead->phone);
        $followUps = $lead->followUps()->pending();
        $activities = Activity::forSubject($lead);

        return view('leads.show', [
            'lead' => $lead,
            'sameNumber' => $sameNumber,
            'journey' => $journeys->forLead($lead, $sameNumber->isNotEmpty()),
            'followUpTotal' => (clone $followUps)->count(),
            'followUps' => $followUps->orderBy('due_at')->limit(20)->get(),
            'activityTotal' => (clone $activities)->count(),
            'activities' => $activities->with('causer')->latest()->latest('id')->limit(20)->get(),
        ]);
    }

    public function edit(Lead $lead, FormSuggestionService $suggestions): View
    {
        $this->authorize('update', $lead);

        $saved = $lead->referred_by_contact_id ? 'contact:'.$lead->referred_by_contact_id : null;

        return view('leads.edit', [
            'lead' => $lead,
            'destinations' => $suggestions->destinations(),
            'referral' => app(ReferrerService::class)->formData(session()->hasOldInput() ? old('referrer') : $saved),
        ]);
    }

    public function update(UpdateLeadRequest $request, Lead $lead): RedirectResponse
    {
        $originalStatus = $lead->status;

        DB::transaction(fn () => $lead->update($request->leadFields()));

        if ($lead->status === LeadStatus::Lost && $originalStatus !== LeadStatus::Lost) {
            activity()->performedOn($lead)->causedBy(request()->user())
                ->log("Lead marked Lost: {$lead->lost_reason}");
        }

        return redirect()
            ->route('leads.show', $lead)
            ->with('status', 'Lead updated.');
    }

    public function convert(Request $request, Lead $lead, LeadConversionService $conversion, FormSuggestionService $suggestions): RedirectResponse
    {
        $this->authorize('convert', $lead);

        // The same number is the same person unless staff say otherwise.
        $matches = $request->boolean('new_customer') ? collect() : $suggestions->customersWithPhone($lead->phone);
        $existing = $matches->firstWhere('id', $request->integer('customer_id')) ?? $matches->first();

        $customer = $conversion->convert($lead, $existing);

        return redirect()
            ->route('customers.show', $customer)
            ->with('status', $existing
                ? "Lead added to existing customer \"{$customer->name}\". No duplicate was created."
                : "Lead converted to customer \"{$customer->name}\".");
    }
}
