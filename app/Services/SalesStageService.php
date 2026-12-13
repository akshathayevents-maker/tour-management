<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\QuotationVersionStatus;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps enquiry and lead statuses in step with what actually happened:
 * planning a trip, sending a quotation, booking, cancelling, losing. "Won"
 * always means there is a live booking behind the lead.
 */
class SalesStageService
{
    public function tripPlanned(Trip $trip): void
    {
        $enquiry = $this->enquiryOf($trip);

        if ($enquiry && $enquiry->status !== EnquiryStatus::Confirmed) {
            $this->moveEnquiry($enquiry, EnquiryStatus::Planning);
        }

        $this->syncLeadsOf($trip);
    }

    public function quotationSent(Trip $trip): void
    {
        $this->syncLeadsOf($trip);
    }

    /** Call after a booking on this trip was created or cancelled. */
    public function bookingChanged(Trip $trip): void
    {
        if ($enquiry = $this->enquiryOf($trip)) {
            if ($this->live(Booking::query()->where('trip_id', $trip->id))->exists()) {
                $this->moveEnquiry($enquiry, EnquiryStatus::Confirmed);
            } elseif ($enquiry->status === EnquiryStatus::Confirmed) {
                // Still undecided: they may rebook, or staff mark it lost.
                $this->moveEnquiry($enquiry, EnquiryStatus::Planning);
            }
        }

        $this->syncLeadsOf($trip);
    }

    public function enquiryStatusChanged(Enquiry $enquiry): void
    {
        if ($lead = $enquiry->lead()->first()) {
            $this->syncLead($lead);
        }
    }

    /**
     * A converted lead that had no destination has no enquiry yet. The
     * customer's first enquiry belongs to it, so its outcome reaches the lead.
     */
    public function adoptEnquiry(Enquiry $enquiry): void
    {
        $lead = $this->leadsWithoutEnquiry($enquiry->customer_id)
            ->whereNotIn('status', [LeadStatus::Won, LeadStatus::Lost])
            ->latest('converted_at')
            ->first();

        if ($lead && ! $enquiry->lead_id) {
            $enquiry->update(['lead_id' => $lead->id]);
        }
    }

    /** Recalculate a converted lead from its enquiries, quotations and bookings. */
    public function syncLead(Lead $lead): void
    {
        $enquiries = $lead->enquiries()->get();

        $trips = $enquiries->isNotEmpty()
            ? Trip::query()->whereIn('enquiry_id', $enquiries->modelKeys())
            // No enquiry: only what this customer did since the lead came in.
            : Trip::query()->where('customer_id', $lead->customer_id)->where('created_at', '>=', $lead->converted_at);

        if ($this->live(Booking::query()->whereIn('trip_id', (clone $trips)->select('id')))->exists()) {
            $this->moveLead($lead, LeadStatus::Won);

            return;
        }

        if ($enquiries->isNotEmpty() && $enquiries->every(fn (Enquiry $enquiry) => in_array($enquiry->status, [EnquiryStatus::Lost, EnquiryStatus::Cancelled], true))) {
            $last = $enquiries->sortByDesc('updated_at')->first();
            $this->moveLead($lead, LeadStatus::Lost, $last->lost_reason ?: "Enquiry {$last->status->label()}");

            return;
        }

        $quoted = (clone $trips)->whereHas('quotation.versions', fn (Builder $query) => $query->where('status', '!=', QuotationVersionStatus::Draft))->exists();

        if ($quoted || $lead->status !== LeadStatus::QuotationSent) {
            $this->moveLead($lead, $quoted ? LeadStatus::QuotationSent : LeadStatus::Qualified);
        }
    }

    private function syncLeadsOf(Trip $trip): void
    {
        $enquiry = $this->enquiryOf($trip);

        $leads = $enquiry
            ? $enquiry->lead()->get()
            : $this->leadsWithoutEnquiry($trip->customer_id)->where('status', '!=', LeadStatus::Lost)->where('converted_at', '<=', $trip->created_at)->get();

        $leads->each($this->syncLead(...));
    }

    /** Always read fresh: the caller may hold a copy from before the change. */
    private function enquiryOf(Trip $trip): ?Enquiry
    {
        return $trip->enquiry_id ? Enquiry::query()->find($trip->enquiry_id) : null;
    }

    private function leadsWithoutEnquiry(int $customerId): Builder
    {
        return Lead::query()->where('customer_id', $customerId)->whereNotNull('converted_at')->doesntHave('enquiries');
    }

    private function live(Builder $bookings): Builder
    {
        return $bookings->where('status', '!=', BookingStatus::Cancelled);
    }

    private function moveEnquiry(Enquiry $enquiry, EnquiryStatus $to): void
    {
        if ($enquiry->status === $to) {
            return;
        }

        $from = $enquiry->status;
        $enquiry->update(['status' => $to, 'lost_reason' => null]);

        activity()->performedOn($enquiry)->causedBy(auth()->user())
            ->log("Enquiry status changed from {$from->label()} to {$to->label()}.");
    }

    private function moveLead(Lead $lead, LeadStatus $to, ?string $lostReason = null): void
    {
        if ($lead->status === $to) {
            return;
        }

        $from = $lead->status;
        $lead->update(['status' => $to, 'lost_reason' => $lostReason]);

        activity()->performedOn($lead)->causedBy(auth()->user())
            ->log($to === LeadStatus::Lost ? "Lead marked Lost: {$lostReason}" : "Lead status changed from {$from->label()} to {$to->label()}.");
    }
}
