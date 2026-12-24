<?php

namespace App\Http\Controllers;

use App\Http\Requests\Contact\StoreInteractionRequest;
use App\Models\Contact;
use App\Models\ContactInteraction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Calls, meetings and messages with a contact, logged by hand. */
class ContactInteractionController extends Controller
{
    public function store(StoreInteractionRequest $request, Contact $contact): RedirectResponse
    {
        $followUp = DB::transaction(function () use ($request, $contact) {
            $interaction = $contact->interactions()->create([
                'kind' => $request->input('kind'),
                'happened_at' => $request->date('happened_at') ?? now(),
                'summary' => $request->string('summary')->trim()->value(),
                'enquiry_id' => $request->integer('enquiry_id') ?: null,
            ]);
            $contact->touchContacted($interaction->happened_at);

            // Uses the follow-ups everyone already works from, not a second list.
            if ($request->filled('follow_up_on')) {
                return $contact->followUps()->create([
                    'due_at' => Carbon::parse($request->input('follow_up_on'))->setTime(10, 0),
                    'reason' => $request->string('follow_up_reason')->trim()->value() ?: "Follow up with {$contact->name}",
                ]);
            }

            return null;
        });

        return redirect()->route('contacts.show', $contact)->withFragment('timeline')
            ->with('status', $followUp ? 'Saved. Follow-up set for '.$followUp->due_at->format('j M').'.' : 'Saved to their timeline.');
    }

    public function destroy(ContactInteraction $contactInteraction): RedirectResponse
    {
        $contact = $contactInteraction->contact;
        $this->authorize('update', $contact);

        DB::transaction(function () use ($contactInteraction, $contact) {
            $contactInteraction->delete();
            // "Last contacted" follows what is left, so a mistake does not hide a contact who needs a call.
            $contact->forceFill(['last_contacted_at' => $contact->interactions()->max('happened_at')])->save();
        });

        return redirect()->route('contacts.show', $contact)->withFragment('timeline')->with('status', 'Removed from their timeline.');
    }
}
