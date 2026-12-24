<?php

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * Lead -> Customer (+ Enquiry) conversion.
 *
 * The lead row is never deleted or overwritten: its source and history
 * stay intact for reporting. Converting sets lead.customer_id and
 * converted_at, and marks the lead Qualified. It becomes Won only when a
 * booking exists (see SalesStageService).
 */
class LeadConversionService
{
    /**
     * @param  Customer|null  $existing  Attach the lead to this customer
     *                                   instead of creating a new one.
     */
    public function convert(Lead $lead, ?Customer $existing = null): Customer
    {
        if ($lead->isConverted()) {
            return $lead->customer;
        }

        return DB::transaction(function () use ($lead, $existing) {
            $customer = $existing ?? Customer::create([
                'name' => $lead->name,
                'phone' => $lead->phone,
                ...($lead->owner?->is_active ? ['owner_id' => $lead->owner_id] : []),
            ]);

            activity()->performedOn($customer)->causedBy(request()->user())->log($existing
                ? "Lead \"{$lead->name}\" added to this customer."
                : "Customer \"{$customer->name}\" created from Lead conversion.");

            $lead->forceFill([
                'customer_id' => $customer->id,
                'converted_at' => now(),
                'status' => in_array($lead->status, [LeadStatus::New, LeadStatus::Contacted], true) ? LeadStatus::Qualified : $lead->status,
            ])->save();

            // A destination is the only thing an enquiry truly needs; if the
            // lead already captured one, carry it straight over so the user
            // doesn't retype it. The lead only knows a rough month, so the
            // enquiry's exact dates stay open.
            if (filled($lead->destination)) {
                $enquiry = Enquiry::create([
                    'customer_id' => $customer->id,
                    'lead_id' => $lead->id,
                    'destination' => $lead->destination,
                    'travel_month' => $lead->travel_month?->copy()->startOfMonth(),
                    'adults' => $lead->travellers_count,
                    'budget' => $lead->budget,
                    'notes' => $lead->notes,
                    ...$this->attribution($lead, $customer),
                ]);

                activity()->performedOn($enquiry)->causedBy(request()->user())
                    ->log("Enquiry for \"{$enquiry->destination}\" created from Lead conversion.");
            }

            return $customer;
        });
    }

    /**
     * Where the lead came from travels with it: its source always, and who
     * referred it, unless that was the customer themself.
     */
    private function attribution(Lead $lead, Customer $customer): array
    {
        $referrer = $lead->referrer;
        $credited = $referrer && $referrer->customer_id !== $customer->id;

        return [
            'source' => $lead->source,
            'campaign' => $lead->campaign,
            'referred_by_contact_id' => $credited ? $referrer->id : null,
            'referral_type' => $credited ? $referrer->category->referralType() : null,
        ];
    }
}
