<?php

namespace App\Http\Controllers;

use App\Enums\FollowUpStatus;
use App\Http\Requests\FollowUp\RescheduleFollowUpRequest;
use App\Http\Requests\FollowUp\StoreFollowUpRequest;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FollowUpController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', FollowUp::class);

        // Staff search for a person or a place, so the subject's own name,
        // phone and destination count as well as the follow-up's text.
        $withSubject = fn ($query) => $query
            ->ownedBy($request->string('owner')->value())
            ->with(['followupable' => fn (MorphTo $morph) => $morph->morphWith([
                Lead::class => ['owner'],
                Customer::class => ['owner'],
                Enquiry::class => ['customer', 'owner'],
                Trip::class => ['customer', 'owner'],
                Contact::class => ['owner'],
            ])])
            ->when($request->filled('q'), fn ($q) => $q->where(function ($q) use ($request) {
                $term = "%{$request->string('q')}%";
                $person = fn ($q) => $q->whereLike('name', $term)->orWhereLike('phone', $term);

                $q->whereLike('reason', $term)
                    ->orWhereLike('notes', $term)
                    ->orWhereHasMorph('followupable', [Customer::class, Contact::class], fn ($q) => $q->where($person))
                    ->orWhereHasMorph('followupable', [Lead::class], fn ($q) => $q
                        ->where(fn ($q) => $q->where($person)->orWhereLike('destination', $term)))
                    ->orWhereHasMorph('followupable', [Enquiry::class, Trip::class], fn ($q) => $q
                        ->where(fn ($q) => $q->whereLike('destination', $term)->orWhereHas('customer', $person)));
            }))
            ->orderBy('due_at');

        // Each group paginates independently (distinct page-name params,
        // same pattern as the Money page's customer_page/supplier_page)
        // rather than loading every pending follow-up into memory.
        $overdue = $withSubject(FollowUp::query()->overdue())->paginate(15, ['*'], 'overdue_page')->withQueryString();
        // A time that has already passed today is overdue, not due: without
        // the extra clause it would be listed and counted in both groups.
        $dueToday = $withSubject(FollowUp::query()->dueToday()->where('due_at', '>=', now()))->paginate(15, ['*'], 'today_page')->withQueryString();
        $upcoming = $withSubject(FollowUp::query()->upcoming())->paginate(15, ['*'], 'upcoming_page')->withQueryString();

        return view('follow_ups.index', compact('overdue', 'dueToday', 'upcoming'));
    }

    public function store(StoreFollowUpRequest $request): RedirectResponse
    {
        // Scoped find: 404s if the subject belongs to another company.
        $subject = $request->subjectClass()::findOrFail($request->integer('subject_id'));

        $followUp = $subject->followUps()->create([
            'due_at' => $request->date('due_at'),
            'reason' => $request->string('reason')->value() ?: null,
            'notes' => $request->string('notes')->value() ?: null,
        ]);

        return back()->with('status', 'Follow-up scheduled for '.$followUp->due_at->format('d M Y, g:i A').'.');
    }

    public function complete(FollowUp $followUp): RedirectResponse
    {
        $this->authorize('update', $followUp);

        $followUp->update([
            'status' => FollowUpStatus::Completed,
            'completed_at' => now(),
        ]);

        return back()->with('status', 'Follow-up marked complete.');
    }

    public function reschedule(RescheduleFollowUpRequest $request, FollowUp $followUp): RedirectResponse
    {
        $followUp->update([
            'due_at' => $request->date('due_at'),
            'notes' => $request->string('notes')->value() ?: $followUp->notes,
        ]);

        return back()->with('status', 'Follow-up rescheduled.');
    }

    public function cancel(FollowUp $followUp): RedirectResponse
    {
        $this->authorize('update', $followUp);

        $followUp->update(['status' => FollowUpStatus::Cancelled]);

        return back()->with('status', 'Follow-up cancelled.');
    }
}
