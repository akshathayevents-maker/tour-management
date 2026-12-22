<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use App\Enums\FollowUpStatus;
use App\Enums\QuotationVersionStatus;
use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Everything one customer has done with the company: their trips sorted by
 * what actually happened, and one dated timeline across every module.
 */
class CustomerHistoryService
{
    /** Every trip, with all its page needs already loaded. @return Collection<int, Trip> */
    public function trips(Customer $customer): Collection
    {
        $trips = $customer->trips()
            ->with([
                'enquiry', 'itinerary', 'travellers', 'quotation.versions.lineItems',
                'bookings.items.supplier', 'bookings.payments', 'bookings.refunds', 'bookings.invoices',
            ])
            ->latest('start_date')->latest('id')
            ->get();

        // The inverse relations are not filled by eager loading.
        $trips->each(function (Trip $trip) {
            $trip->quotation?->setRelation('trip', $trip);
            $trip->bookings->each->setRelation('trip', $trip);
        });

        return $trips;
    }

    /**
     * What happened with a trip, judged by its dates and bookings. The stored
     * status alone is not enough: staff often forget to mark a trip completed.
     *
     * now, upcoming, undated, taken, or dropped (cancelled, or its dates
     * passed without a booking).
     */
    public function stage(Trip $trip): string
    {
        $booked = $trip->bookings->contains(fn (Booking $booking) => $booking->isBillable());
        $allCancelled = $trip->bookings->isNotEmpty() && ! $booked;
        $finished = $trip->status === TripStatus::Completed
            || $trip->bookings->contains(fn (Booking $booking) => $booking->status === BookingStatus::Completed);
        $start = $trip->start_date;
        $end = $trip->end_date ?? $start;

        return match (true) {
            $trip->status === TripStatus::Cancelled => 'dropped',
            $finished => 'taken',
            $start === null => $allCancelled ? 'dropped' : 'undated',
            $start->gt(today()) => $allCancelled ? 'dropped' : 'upcoming',
            ! $booked => 'dropped',
            $end->gte(today()) => 'now',
            default => 'taken',
        };
    }

    /**
     * Trips in reading order: travelling, next to leave, undated, then past
     * trips with the latest first.
     *
     * @param  Collection<int, Trip>  $trips
     * @return Collection<string, Collection<int, Trip>> only stages that have trips
     */
    public function byStage(Collection $trips): Collection
    {
        $groups = $trips->groupBy(fn (Trip $trip) => $this->stage($trip));

        return collect(['now', 'upcoming', 'undated', 'taken', 'dropped'])
            ->mapWithKeys(fn (string $stage) => [$stage => match ($stage) {
                'upcoming' => $groups->get($stage, collect())->sortBy('start_date')->values(),
                default => $groups->get($stage, collect())->values(),
            }])
            ->filter->isNotEmpty();
    }

    /** Follow-ups on the customer and on anything that belongs to them. */
    public function followUps(Customer $customer): Builder
    {
        return FollowUp::query()->whereHasMorph(
            'followupable',
            [Customer::class, Lead::class, Enquiry::class, Trip::class],
            fn (Builder $query, string $type) => $type === Customer::class
                ? $query->whereKey($customer->id)
                : $query->where('customer_id', $customer->id),
        );
    }

    /**
     * Every dated event, newest first. Expects the customer's leads and
     * enquiries to be loaded.
     *
     * @param  Collection<int, Trip>  $trips
     * @return Collection<int, array{at: Carbon, kind: string, hue: string, title: string, context: ?string, amount: ?float, url: ?string, void: bool}>
     */
    public function timeline(Customer $customer, Collection $trips): Collection
    {
        $events = collect();
        $add = function (?Carbon $at, string $kind, string $hue, string $title, ?string $context = null, ?float $amount = null, ?string $url = null, bool $void = false) use ($events) {
            if ($at !== null) {
                $events->push(compact('at', 'kind', 'hue', 'title', 'context', 'amount', 'url', 'void'));
            }
        };

        // The record's own log: being created opens the timeline, everything
        // else (a new owner, for example) is an entry of its own.
        [$created, $changes] = Activity::forSubject($customer)->with('causer')->get()
            ->partition(fn (Activity $log) => str_ends_with($log->description, ' created.'));
        $by = fn (?Activity $log) => $log?->causer ? "By {$log->causer->name}" : null;

        $add($customer->created_at, 'Customer', 'slate', 'Added as a customer', $by($created->first()));

        foreach ($customer->leads as $lead) {
            $add($lead->created_at, 'Lead', 'blue', 'First asked'.($lead->destination ? " about {$lead->destination}" : ' about travel'),
                $this->join([$lead->source ? "Came from {$lead->source->label()}" : null, $lead->status->label(), $lead->lost_reason]), url: route('leads.show', $lead));
        }

        foreach ($customer->enquiries as $enquiry) {
            $lost = in_array($enquiry->status, [EnquiryStatus::Lost, EnquiryStatus::Cancelled], true);
            $add($enquiry->created_at, 'Enquiry', 'amber', "Enquired about {$enquiry->destination}",
                $this->join([$enquiry->travelLabel(), $lost ? $enquiry->status->label() : null, $lost ? $enquiry->lost_reason : null]), url: route('enquiries.show', $enquiry));
        }

        foreach ($trips as $trip) {
            $this->addTrip($trip, $add);
        }

        $done = $this->followUps($customer)->where('status', FollowUpStatus::Completed)->whereNotNull('completed_at')->with('followupable')->get();
        foreach ($done as $followUp) {
            $about = $followUp->followupable instanceof Customer ? null : $followUp->followupable?->destination;
            $add($followUp->completed_at, 'Follow-up', 'slate', 'Followed up'.($about ? " about {$about}" : ''), $this->join([$followUp->reason, $followUp->notes]));
        }

        foreach ($changes as $change) {
            $add($change->created_at, 'Record', 'slate', $change->description, $by($change));
        }

        // Payments and travel days carry a date without a time, so order by
        // day. Within a day the later step was added later.
        return $events->reverse()->values()->sortByDesc(fn (array $event) => $event['at']->toDateString())->values();
    }

    private function addTrip(Trip $trip, callable $add): void
    {
        $place = $trip->destination;

        foreach ($trip->quotation?->versions->whereNotNull('sent_at') ?? [] as $version) {
            $add($version->sent_at, 'Quotation', 'purple', "Quotation sent for {$place}",
                $this->join(["Version {$version->version_number}", $version->status === QuotationVersionStatus::Sent ? null : $version->status->label()]),
                $version->totalSellPrice(), route('quotation-versions.show', $version));
        }

        foreach ($trip->bookings as $booking) {
            $url = route('bookings.show', $booking);
            $add($booking->created_at, 'Booking', 'blue', "Booked {$place}", "Booking #{$booking->number}", $booking->totalSellPrice() ?: null, $url);

            if (! $booking->isBillable()) {
                $add($booking->cancelled_at, 'Booking', 'red', "Booking for {$place} cancelled", $this->join(["Booking #{$booking->number}", $booking->cancellation_reason]), url: $url);
            }

            foreach ($booking->payments->sortBy('id') as $payment) {
                $add($payment->paid_at, 'Payment', $payment->isVoided() ? 'slate' : 'green', $payment->isVoided() ? "Payment voided for {$place}" : "Paid for {$place}",
                    $this->join([$payment->method?->label(), $payment->reference, $payment->isVoided() ? $payment->voided_reason : null]),
                    (float) $payment->amount, $url, $payment->isVoided());
            }

            foreach ($booking->refunds->sortBy('id') as $refund) {
                $add($refund->refunded_at, 'Refund', $refund->isVoided() ? 'slate' : 'amber', $refund->isVoided() ? "Refund removed for {$place}" : "Given back for {$place}",
                    $this->join([$refund->method?->label(), $refund->reason, $refund->isVoided() ? $refund->voided_reason : null]),
                    (float) $refund->amount, $url, $refund->isVoided());
            }
        }

        if (in_array($this->stage($trip), ['now', 'taken'], true) && $trip->start_date?->lte(today())) {
            $people = $trip->travellers_count ? $trip->travellers_count.' '.str('traveller')->plural($trip->travellers_count) : null;
            $add($trip->start_date, 'Travel', 'navy', "Left for {$place}", $people, url: route('trips.show', $trip));

            if ($trip->end_date?->lt(today()) && $trip->end_date->gt($trip->start_date)) {
                $add($trip->end_date, 'Travel', 'navy', "Back from {$place}", url: route('trips.show', $trip));
            }
        }
    }

    private function join(array $parts): ?string
    {
        return collect($parts)->filter()->join(' · ') ?: null;
    }
}
