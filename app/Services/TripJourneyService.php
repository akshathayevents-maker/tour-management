<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Enums\EnquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\QuotationVersionStatus;
use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\QuotationVersion;
use App\Models\Trip;

/**
 * Where a lead, enquiry, quotation or trip stands between "asked" and
 * "travelled", and the one thing to do next. Shared by their pages so they
 * always give the same answer. Everything is read from the records, nothing stored.
 *
 * Expects trip.bookings and trip.quotation.versions to be loaded.
 */
class TripJourneyService
{
    public function __construct(private CustomerHistoryService $history) {}

    /**
     * @return array{steps: list<array{label: string, note: ?string, state: string}>, next: array{title: string, text: string, label: ?string, url: ?string, post: bool, other?: array{label: string, url: string}}}
     */
    public function for(?Enquiry $enquiry, ?Trip $trip): array
    {
        return ['steps' => $this->steps($enquiry, $trip), 'next' => $this->next($enquiry, $trip)];
    }

    /**
     * From the first call to a booking. Once the lead is a customer, the next
     * step is whatever their enquiry needs.
     *
     * Expects enquiries.trip with bookings and quotation.versions.lineItems loaded.
     */
    public function forLead(Lead $lead, bool $numberIsKnown): array
    {
        $enquiry = $this->mainEnquiry($lead);
        $trips = $lead->enquiries->pluck('trip')->filter();
        $sent = $trips->flatMap(fn (Trip $trip) => $trip->quotation?->versions ?? [])->first(fn ($version) => $version->status !== QuotationVersionStatus::Draft);
        $booking = $trips->map(fn (Trip $trip) => $this->liveBooking($trip))->filter()->first();
        $booked = $booking !== null || $lead->status === LeadStatus::Won;
        $quoted = $sent !== null || $lead->status === LeadStatus::QuotationSent;

        $steps = [
            ['Asked', true, $lead->created_at->format('j M Y')],
            ['Contacted', $lead->isConverted() || ! in_array($lead->status, [LeadStatus::New, LeadStatus::Lost], true), null],
            ['Customer', $lead->isConverted(), $lead->converted_at?->format('j M Y')],
            ['Quotation sent', $quoted, $sent ? ($sent->sent_at ?? $sent->updated_at)->format('j M Y') : ($quoted ? 'Sent' : ($booked ? 'Not needed' : null))],
            ['Booked', $booked, $booking?->created_at->format('j M Y')],
        ];
        $steps[1][2] = $steps[1][1] ? 'Done' : null;

        return [
            'steps' => $this->mark($steps, closed: $lead->status === LeadStatus::Lost, booked: $booked),
            'next' => $this->nextForLead($lead, $enquiry, $numberIsKnown),
        ];
    }

    /** The same line as the trip, with the next step for the version on screen. */
    public function forQuotation(QuotationVersion $version, Trip $trip): array
    {
        return ['steps' => $this->steps($trip->enquiry, $trip), 'next' => $this->nextForQuotation($version, $trip)];
    }

    private function nextForLead(Lead $lead, ?Enquiry $enquiry, bool $numberIsKnown): array
    {
        if ($lead->isConverted()) {
            $next = $enquiry ? $this->next($enquiry, $enquiry->trip) : null;

            return match (true) {
                $next !== null => $this->say($next['title'], $next['text'], 'Open enquiry', route('enquiries.show', $enquiry)),
                $lead->status === LeadStatus::Lost => $this->say('This lead did not go ahead', $lead->lost_reason ?: 'No reason was noted.'),
                $lead->status === LeadStatus::Won => $this->say('They booked with you', 'Their trips and payments are on the customer page.', 'Open customer', route('customers.show', Customer::keyFor($lead->customer_id))),
                default => $this->say('Ask where they want to go', 'They are a customer now, but nothing has been asked for yet.', 'New enquiry', route('enquiries.create', ['customer_id' => Customer::keyFor($lead->customer_id)])),
            };
        }

        return match (true) {
            $lead->status === LeadStatus::Lost => $this->say('This lead did not go ahead', $lead->lost_reason ?: 'No reason was noted.'),
            $lead->status === LeadStatus::New => $this->say("Call {$lead->name}", 'Find out where and when they want to travel, then mark them as contacted.', "Call {$lead->phone}", 'tel:'.preg_replace('/[^\d+]/', '', $lead->phone)),
            $numberIsKnown => $this->say('Add them to their customer record', 'This phone number is already saved. Choose the customer below.'),
            default => $this->say('Make them a customer', filled($lead->destination)
                ? "Also opens an enquiry for {$lead->destination} with the details below, so nothing is typed twice."
                : 'You can then add an enquiry once you know where they want to go.', 'Convert to customer', route('leads.convert', $lead), true),
        };
    }

    private function nextForQuotation(QuotationVersion $version, Trip $trip): array
    {
        $name = "V{$version->version_number}";
        $versions = $trip->quotation->versions;
        $accepted = $trip->quotation->acceptedVersion();
        $draft = $versions->first->isEditable();
        $revise = $draft
            ? ["Open draft V{$draft->version_number}", route('quotation-versions.show', $draft), false]
            : ['Make a new version', route('quotation-versions.new-version', $version), true];

        if ($version->isEditable()) {
            return match (true) {
                $version->lineItems->isEmpty() => $this->say('Add the prices', 'List what is included and what you charge. Then you can send it.'),
                $version->valid_until?->copy()->endOfDay()->isPast() => $this->say('Change the valid-until date', 'It has already passed, so the customer could not accept this quotation.'),
                default => $this->say('Send it to them', 'Use WhatsApp on this page. If you shared it another way, mark it as sent. Prices are locked after that.', 'Mark as sent', route('quotation-versions.send', $version), true),
            };
        }

        if ($accepted && in_array($version->status, [QuotationVersionStatus::Rejected, QuotationVersionStatus::Superseded], true)) {
            return $this->say("{$name} is an older version", "They accepted V{$accepted->version_number}.", "Open V{$accepted->version_number}", route('quotation-versions.show', $accepted));
        }

        if ($version->status === QuotationVersionStatus::Accepted) {
            $booking = $this->liveBooking($trip);

            return match (true) {
                $booking === null && $trip->bookings->isNotEmpty() => $this->say('The booking was cancelled', 'If they still want to go, book again with these prices.', 'Book again', route('quotation-versions.booking.store', $version), true),
                $booking === null => $this->say('They said yes', ($version->customer_accepted_at ? 'Accepted online on '.$version->customer_accepted_at->format('j M Y').'. ' : '').'Turn this quotation into a booking. The items are copied over.', 'Create booking', route('quotation-versions.booking.store', $version), true),
                $booking->accepted_quotation_version_id === $version->id => $this->say('Booked', "Booking #{$booking->number} was made from this quotation.", 'Open trip', route('trips.show', $trip)),
                default => $this->say('This trip is already booked', "Booking #{$booking->number} was not made from {$name}. Check that its services and prices still match.", 'Open trip', route('trips.show', $trip)),
            };
        }

        return match (true) {
            $version->isExpired() => $this->say("{$name} has expired", 'It can no longer be accepted. Ask if they are still interested, then send a new version.', ...$revise),
            $version->isChangeWanted() => $this->say('They asked for a change', 'Read what they want below, then send a new version.', ...$revise),
            $version->status === QuotationVersionStatus::Sent => $this->say('Waiting for their answer', ($version->sent_at ? 'Sent '.$version->sent_at->format('j M Y').'. ' : '').'Call them, then record what they said.'),
            default => $this->say("They said no to {$name}", 'Change the plan or the price and send a new version.', ...$revise),
        };
    }

    /** The enquiry still being worked on, or the latest one. */
    private function mainEnquiry(Lead $lead): ?Enquiry
    {
        $latestFirst = $lead->enquiries->sortByDesc('id');

        return $latestFirst->first(fn (Enquiry $enquiry) => ! $this->isClosed($enquiry, $enquiry->trip)) ?? $latestFirst->first();
    }

    private function steps(?Enquiry $enquiry, ?Trip $trip): array
    {
        $versions = $trip?->quotation?->versions ?? collect();
        $sent = $versions->first(fn ($version) => $version->status !== QuotationVersionStatus::Draft);
        $booking = $this->liveBooking($trip);
        $stage = $trip ? $this->history->stage($trip) : null;

        // What is still open on the booking, read from its services and payments.
        $services = $booking?->items->where('status', '!=', BookingItemStatus::Cancelled) ?? collect();
        $sure = $services->where('status', BookingItemStatus::Confirmed)->count();
        $confirmed = $services->isNotEmpty() && $sure === $services->count();
        $charged = $booking?->totalCharged() ?? 0;
        $paid = $booking && $charged > 0 && $booking->amountRemaining() <= 0;

        $steps = [
            ['Trip started', $trip !== null, $trip?->created_at->format('j M Y')],
        ];

        // A quotation is optional: the step only shows when one was made.
        if ($versions->isNotEmpty()) {
            $steps[] = ['Quotation sent', $sent !== null, $sent ? ($sent->sent_at ?? $sent->updated_at)->format('j M Y') : "V{$versions->first()->version_number} being prepared"];
        }

        array_push($steps,
            ['Suppliers confirmed', $confirmed, match (true) {
                $booking === null => null,
                $services->isEmpty() => 'Nothing added yet',
                default => "{$sure} of {$services->count()}",
            }],
            ['Customer paid', $paid, match (true) {
                $booking === null => null,
                $charged <= 0 => 'No price yet',
                $paid => 'In full',
                default => number_format($booking->totalPaid(), 0).' of '.number_format($charged, 0),
            }],
            ['Travelled', $stage === 'taken', match ($stage) {
                'now' => 'Travelling now',
                'taken' => $trip->end_date?->format('j M Y'),
                'upcoming' => 'Leaves '.$trip->start_date->format('j M Y'),
                default => null,
            }],
        );

        if ($enquiry) {
            array_unshift($steps, ['Asked', true, $enquiry->created_at->format('j M Y')]);
        }

        return $this->mark($steps, closed: $this->isClosed($enquiry, $trip), booked: $booking !== null);
    }

    /**
     * Turns [label, done, note] into steps with a state. The first one still
     * open is the current one, unless the record is closed.
     */
    private function mark(array $steps, bool $closed, bool $booked): array
    {
        $currentSet = $closed;

        return array_map(function (array $step) use (&$currentSet, $booked) {
            [$label, $done, $note] = $step;
            $state = match (true) {
                $done => 'done',
                $booked && $label === 'Quotation sent' => 'skipped',
                ! $currentSet => 'current',
                default => 'todo',
            };
            $currentSet = $currentSet || $state === 'current';

            return compact('label', 'note', 'state');
        }, $steps);
    }

    private function next(?Enquiry $enquiry, ?Trip $trip): array
    {
        $say = $this->say(...);

        if ($booking = $this->liveBooking($trip)) {
            $url = route('trips.show', $trip);

            return match ($this->history->stage($trip)) {
                'taken' => $say('Trip finished', 'Check that everything is paid, and ask how it went.', 'Open trip', $url),
                'now' => $say('They are travelling now', 'Supplier contacts, vouchers and payments are on the trip page.', 'Open trip', $url),
                default => $say('Get the trip ready', 'Confirm the hotel and cab, set prices and note payments, all on the trip page.', 'Open trip', $url),
            };
        }

        if ($this->isClosed($enquiry, $trip)) {
            return $trip?->status === TripStatus::Cancelled
                ? $say('This trip was cancelled', 'Nothing more to do here.')
                : $say('This enquiry did not go ahead', $enquiry?->lost_reason ?: 'No reason was noted.');
        }

        if ($trip?->status === TripStatus::Completed) {
            return $say('Trip finished', 'It was never booked here, so there are no payments to check.');
        }

        if ($trip === null) {
            return $say('Make it a trip', 'Pick the hotel and dates. Prices, payments and suppliers are then all done on the trip page.'.($enquiry->start_date ? '' : ' Dates can be set later.'),
                'Start trip', route('enquiries.book', $enquiry));
        }

        if ($trip->bookings->isNotEmpty()) {
            return $say('The booking was cancelled', 'If they still want to go, book again below. If not, mark the trip as cancelled.', 'Edit trip', route('trips.edit', $trip));
        }

        $version = $trip->quotation?->latestVersion();

        if ($version === null) {
            return $say('Start booking', 'Open the trip and press Start booking. Hotels, cab, prices and payments are all done there.', 'Open trip', route('trips.show', $trip));
        }

        $name = "V{$version->version_number}";
        $url = route('quotation-versions.show', $version);

        return match (true) {
            $trip->quotation->acceptedVersion() !== null => $say('They said yes', 'Turn the accepted quotation into a booking.', 'Create booking',
                route('quotation-versions.booking.store', $trip->quotation->acceptedVersion()), true),
            $version->status === QuotationVersionStatus::Draft => $say("Send quotation {$name}", $version->lineItems->isEmpty() ? 'It has no prices yet.' : 'It is ready to check and send.', 'Open quotation', $url),
            $version->isExpired() => $say("Quotation {$name} has expired", 'Ask if they are still interested, then make a new version.', 'Open quotation', $url),
            $version->isChangeWanted() => $say('They asked for a change', "Read what they want on quotation {$name}, then send a new version.", 'Open quotation', $url),
            $version->status === QuotationVersionStatus::Sent => $say('Waiting for their answer', "Quotation {$name} was sent".($version->sent_at ? ' on '.$version->sent_at->format('j M Y') : '').'. Call them, then mark it accepted or rejected.', 'Open quotation', $url),
            default => $say("They said no to {$name}", 'Change the plan or price and send a new version.', 'Open quotation', $url),
        };
    }

    private function say(string $title, string $text, ?string $label = null, ?string $url = null, bool $post = false): array
    {
        return compact('title', 'text', 'label', 'url', 'post');
    }

    private function liveBooking(?Trip $trip): ?Booking
    {
        return $trip?->bookings->first(fn (Booking $booking) => $booking->isBillable());
    }

    private function isClosed(?Enquiry $enquiry, ?Trip $trip): bool
    {
        return $trip?->status === TripStatus::Cancelled
            || in_array($enquiry?->status, [EnquiryStatus::Lost, EnquiryStatus::Cancelled], true);
    }
}
