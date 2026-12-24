<?php

namespace App\Http\Controllers;

use App\Enums\CommissionStatus;
use App\Http\Requests\Contact\SaveCommissionRequest;
use App\Models\Enquiry;
use App\Models\ReferralCommission;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Commission for a referral, recorded only when staff choose to. Kept apart
 * from customer and supplier money: no balance, invoice or profit reads it.
 */
class ReferralCommissionController extends Controller
{
    public function store(SaveCommissionRequest $request, Enquiry $enquiry): RedirectResponse
    {
        $this->authorize('update', $enquiry);
        abort_unless($enquiry->referred_by_contact_id, 422, 'This enquiry has no referrer to pay.');

        if ($enquiry->commission()->exists()) {
            return back()->withErrors(['amount' => 'A commission is already recorded for this referral. Change that one instead.'], 'commission');
        }

        try {
            $commission = DB::transaction(fn () => $enquiry->commission()->create([
                ...$request->fields(),
                'contact_id' => $enquiry->referred_by_contact_id,
            ]));
        } catch (UniqueConstraintViolationException) {
            // Someone else saved one a moment ago.
            return back()->withErrors(['amount' => 'A commission is already recorded for this referral. Change that one instead.'], 'commission');
        }

        $this->log($commission, "Commission of {$this->money($commission)} recorded ({$commission->status->label()}).");

        return back()->with('status', 'Commission recorded. It does not change the trip\'s profit or any customer or supplier balance.');
    }

    public function update(SaveCommissionRequest $request, ReferralCommission $referralCommission): RedirectResponse
    {
        $this->authorize('update', $referralCommission->contact);

        // The log keeps what it was before, so a change to a paid commission can be traced.
        $before = $referralCommission->status;
        $was = "{$this->money($referralCommission)}, {$before->label()}";
        $referralCommission->update($request->fields());

        $this->log($referralCommission, $before === $referralCommission->status
            ? "Commission changed to {$this->money($referralCommission)} (was {$was})."
            : "Commission marked {$referralCommission->status->label()} ({$this->money($referralCommission)}; was {$was}).");

        return back()->with('status', 'Commission updated.');
    }

    public function destroy(ReferralCommission $referralCommission): RedirectResponse
    {
        $this->authorize('update', $referralCommission->contact);

        if ($referralCommission->status === CommissionStatus::Paid) {
            return back()->withErrors(['amount' => 'A paid commission stays on record. Mark it waived only if it was never paid.'], 'commission');
        }

        $this->log($referralCommission, "Commission of {$this->money($referralCommission)} removed.");
        $referralCommission->delete();

        return back()->with('status', 'Commission removed.');
    }

    private function money(ReferralCommission $commission): string
    {
        return number_format((float) $commission->amount, 2);
    }

    private function log(ReferralCommission $commission, string $message): void
    {
        activity()->performedOn($commission->contact)->causedBy(request()->user())->log($message);
    }
}
