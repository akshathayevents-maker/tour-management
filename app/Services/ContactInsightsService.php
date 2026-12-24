<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ContactCategory;
use App\Enums\FollowUpStatus;
use App\Models\Booking;
use App\Models\Contact;
use App\Models\ContactInteraction;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\ReferralCommission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What to do next with contacts, and what has happened with one. Every list
 * here is capped for display; the counts beside them are counted in full.
 */
class ContactInsightsService
{
    /** A booking this recent, with no word to the referrer since, deserves a thank-you. */
    public const THANK_WITHIN_DAYS = 30;

    public function __construct(private ReferralStatsService $stats) {}

    /**
     * Bookings from referrals, made in the last THANK_WITHIN_DAYS, where nobody
     * has spoken to the referrer since. One row per booking.
     */
    public function thankYous(?Contact $contact = null): Builder
    {
        $since = 'coalesce(bookings.confirmed_at, bookings.created_at)';

        return Booking::query()
            ->join('trips', 'trips.id', '=', 'bookings.trip_id')
            ->join('enquiries', 'enquiries.id', '=', 'trips.enquiry_id')
            ->join('contacts', 'contacts.id', '=', 'enquiries.referred_by_contact_id')
            ->whereNull('trips.deleted_at')->whereNull('enquiries.deleted_at')
            ->where('contacts.is_active', true)
            ->when($contact, fn (Builder $q) => $q->where('contacts.id', $contact->id))
            ->where('bookings.status', '!=', BookingStatus::Cancelled)
            ->whereRaw("{$since} >= ?", [now()->subDays(self::THANK_WITHIN_DAYS)])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_interactions as ci')
                ->whereColumn('ci.contact_id', 'contacts.id')
                ->whereRaw("ci.happened_at >= {$since}"))
            ->select('bookings.*', 'contacts.id as referrer_id', 'enquiries.destination as referred_destination');
    }

    /** Pending follow-ups on contacts that are due by the end of today. */
    public function dueFollowUps(): Builder
    {
        return FollowUp::query()->pending()
            ->where('due_at', '<=', now()->endOfDay())
            ->whereHasMorph('followupable', [Contact::class]);
    }

    /** Active contacts who have sent work but nobody has spoken to lately. Busiest first. */
    public function reconnect(): Builder
    {
        return Contact::query()->needsAttention()->hasReferred()
            ->whereDoesntHave('pendingFollowUps')
            ->withCount('referredEnquiries')
            ->orderByDesc('referred_enquiries_count')
            ->orderBy('last_contacted_at');
    }

    /**
     * The "do next" list: follow-ups due, thank-yous, people to reconnect with.
     *
     * @return array{rows: Collection, total: int}
     */
    public function nextActions(int $limit = 8): array
    {
        $due = $this->dueFollowUps();
        $thanks = $this->thankYous();
        // Someone already listed to thank is not listed again to reconnect with.
        $reconnect = $this->reconnect()->whereNotIn('contacts.id', DB::query()->fromSub((clone $thanks), 't')->select('referrer_id'));
        $total = (clone $due)->count() + DB::query()->fromSub((clone $thanks), 't')->count() + (clone $reconnect)->count();

        $rows = (clone $due)->with('followupable')->orderBy('due_at')->limit($limit)->get()
            ->map(fn (FollowUp $f) => ['kind' => 'follow_up', 'contact' => $f->followupable, 'followUp' => $f, 'late' => $f->due_at->isPast()]);

        if ($rows->count() < $limit) {
            $bookings = (clone $thanks)->with('customer')->orderByDesc('bookings.id')->limit($limit - $rows->count())->get();
            $contacts = Contact::query()->findMany($bookings->pluck('referrer_id'))->keyBy('id');
            $rows = $rows->concat($bookings->map(fn (Booking $b) => ['kind' => 'thank', 'contact' => $contacts[$b->referrer_id], 'booking' => $b]));
        }

        if ($rows->count() < $limit) {
            $rows = $rows->concat($reconnect->limit($limit - $rows->count())->get()->map(fn (Contact $c) => ['kind' => 'reconnect', 'contact' => $c]));
        }

        return ['rows' => $rows->filter(fn ($row) => $row['contact'] !== null)->values(), 'total' => $total];
    }

    /** The one thing to do next with this contact, or null when nothing is waiting. */
    public function nextStepFor(Contact $contact): ?array
    {
        $followUp = $contact->pendingFollowUps()->orderBy('due_at')->first();
        if ($followUp && $followUp->due_at->lte(now()->endOfDay())) {
            return ['kind' => 'follow_up', 'followUp' => $followUp, 'late' => $followUp->due_at->isPast()];
        }

        if ($booking = $this->thankYous($contact)->with('customer')->orderByDesc('bookings.id')->first()) {
            return ['kind' => 'thank', 'booking' => $booking];
        }

        if ($followUp) {
            return ['kind' => 'planned', 'followUp' => $followUp];
        }

        return $contact->isQuiet() ? ['kind' => 'reconnect'] : null;
    }

    /** Ranked lists for the overview. Each is capped; `total` says how many there are. */
    public function overview(?Carbon $from): array
    {
        $byContact = $this->stats->byContact($from);
        $contacts = Contact::query()->findMany($byContact->keys()->all())->keyBy('id');
        $rows = $byContact->map(fn ($row) => tap($row, fn ($row) => $row->contact = $contacts[$row->group_key] ?? null))
            ->filter(fn ($row) => $row->contact)->values();

        $customerReferrers = $rows->filter(fn ($row) => $row->contact->customer_id || $row->contact->category === ContactCategory::PastCustomer);

        $attention = Contact::query()->needsAttention()->withCount('referredEnquiries')
            ->orderByDesc('referred_enquiries_count')->orderByRaw('last_contacted_at is null desc')->orderBy('last_contacted_at');
        $destinations = $this->stats->grouped('destination', $from);
        $quiet = Contact::query()->goneQuiet()->withMax('referredEnquiries', 'created_at')->withCount('referredEnquiries')
            ->orderByDesc('referred_enquiries_count');

        return [
            'mostReferrals' => $rows->sortByDesc('referred')->take(5)->values(),
            'mostValue' => $rows->where('booked_value', '>', 0)->sortByDesc('booked_value')->take(5)->values(),
            'referrerCount' => $rows->count(),
            'valueCount' => $rows->where('booked_value', '>', 0)->count(),
            'customerReferrers' => $customerReferrers->sortByDesc('referred')->take(5)->values(),
            'customerReferrerCount' => $customerReferrers->count(),
            'attention' => (clone $attention)->limit(6)->get(),
            'attentionCount' => (clone $attention)->count(),
            'quiet' => (clone $quiet)->limit(6)->get(),
            'quietCount' => (clone $quiet)->count(),
            'sources' => $this->stats->grouped('source', $from, false),
            'destinations' => $destinations->take(6),
            'destinationCount' => $destinations->count(),
        ];
    }

    /**
     * Everything that happened with one contact, newest first: conversations,
     * referrals and what came of them, follow-ups done, commission.
     *
     * @return array{rows: Collection, total: int}
     */
    public function timeline(Contact $contact, int $limit = 40): array
    {
        $interactions = $contact->interactions();
        $referrals = $contact->referredEnquiries();
        $bookings = Booking::query()->whereHas('trip', fn ($q) => $q->whereIn('enquiry_id', $contact->referredEnquiries()->select('id')));
        $done = $contact->followUps()->where('status', FollowUpStatus::Completed)->whereNotNull('completed_at');
        $commissions = $contact->commissions();

        $total = (clone $interactions)->count() + (clone $referrals)->count() + (clone $bookings)->count()
            + (clone $done)->count() + (clone $commissions)->count();

        $rows = collect()
            ->concat((clone $interactions)->with(['creator', 'enquiry'])->latest('happened_at')->limit($limit)->get()
                ->map(fn (ContactInteraction $i) => ['kind' => 'interaction', 'at' => $i->happened_at, 'item' => $i]))
            ->concat((clone $referrals)->with('customer')->latest('created_at')->limit($limit)->get()
                ->map(fn (Enquiry $e) => ['kind' => 'referral', 'at' => $e->created_at, 'item' => $e]))
            ->concat((clone $bookings)->with(['customer', 'trip', 'items'])->latest('id')->limit($limit)->get()
                ->map(fn (Booking $b) => ['kind' => 'booking', 'at' => $b->confirmed_at ?? $b->created_at, 'item' => $b]))
            ->concat((clone $done)->latest('completed_at')->limit($limit)->get()
                ->map(fn (FollowUp $f) => ['kind' => 'follow_up', 'at' => $f->completed_at, 'item' => $f]))
            ->concat((clone $commissions)->with('enquiry.customer')->latest('id')->limit($limit)->get()
                ->map(fn (ReferralCommission $c) => ['kind' => 'commission', 'at' => $c->paid_on ?? $c->created_at, 'item' => $c]))
            ->sortByDesc(fn ($row) => $row['at']?->getTimestamp() ?? 0)
            ->take($limit)
            ->values();

        return ['rows' => $rows, 'total' => $total];
    }
}
