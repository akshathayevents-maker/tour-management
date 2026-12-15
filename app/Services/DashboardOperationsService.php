<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use App\Enums\LeadStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\QuotationVersion;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Read model behind the dashboard's action desk, departures board and
 * opportunity list. Rows are capped per category; every count and total
 * comes from its own unlimited query.
 */
class DashboardOperationsService
{
    private const ROWS_PER_CATEGORY = 5;

    private const PREP_WINDOW_DAYS = 14;

    private const UNCONFIRMED = [BookingItemStatus::Pending, BookingItemStatus::Requested, BookingItemStatus::Held];

    /**
     * @param  int|null  $ownerId  Only what this person looks after; everyone's when null.
     * @return array{categories: array<string, array<string, mixed>>, rows: Collection, total: int}
     */
    public function actionDesk(?int $ownerId = null): array
    {
        $confirmed = fn (Builder $q) => $q->where('status', BookingStatus::Confirmed)->ownedBy($ownerId);
        $billable = fn (Builder $q) => $q->billable()->ownedBy($ownerId);
        $mine = $ownerId ? ['owner' => User::keyFor($ownerId)] : [];

        $answers = QuotationVersion::query()->waitingForTeam()
            ->whereHas('quotation.trip', fn (Builder $q) => $q->ownedBy($ownerId));
        $balances = Booking::query()->tap($billable)->withBalanceDue();
        $payables = BookingItem::query()->withPayableDue()
            ->whereHas('booking', $billable);
        $unconfirmed = BookingItem::query()->whereIn('status', self::UNCONFIRMED)
            ->whereHas('booking', $confirmed);
        $followUps = FollowUp::query()->ownedBy($ownerId)->pending()->where('due_at', '<=', now()->endOfDay());
        $unprepared = Booking::query()->tap($confirmed)
            ->whereHas('trip', fn (Builder $q) => $q
                ->whereDate('start_date', '>=', now()->toDateString())
                ->whereDate('start_date', '<=', now()->addDays(self::PREP_WINDOW_DAYS)->toDateString())
                ->doesntHave('itinerary'));

        $categories = [
            'answer' => [
                'label' => 'Customer answers',
                'clear' => 'No customer answers waiting',
                'count' => (clone $answers)->count(),
                'amount' => null,
                'more' => ['answer', route('trips.index', ['readiness' => 'customer_answered', ...$mine])],
                'rows' => $answers->with(['lineItems', 'quotation.trip.customer'])
                    ->orderByRaw('coalesce(customer_accepted_at, change_requested_at)')
                    ->limit(self::ROWS_PER_CATEGORY)->get()->map(fn (QuotationVersion $v) => [
                        'title' => ($v->quotation->trip->customer?->name ?? 'Customer').($v->isChangeWanted() ? ' wants a change' : ' accepted, create the booking'),
                        'context' => $v->quotation->trip->destination.' · '.($v->isChangeWanted() ? Str::limit(Str::squish($v->change_request), 90) : "Quotation V{$v->version_number}"),
                        'amount' => $v->totalSellPrice(),
                        'at' => $v->customer_accepted_at ?? $v->change_requested_at,
                        'basis' => 'Answered',
                        'past' => 'Answered',
                        'url' => route('quotation-versions.show', $v),
                    ]),
            ],
            'collect' => [
                'label' => 'Customer balances',
                'clear' => 'Nothing to collect',
                'count' => (clone $balances)->count(),
                'amount' => (float) (clone $balances)->toBase()->sum(Booking::balanceDueExpression()),
                'more' => ['booking', route('bookings.index', ['balance' => 'outstanding', ...$mine])],
                'rows' => $this->orderByPaymentDue($balances)->with(['customer', 'trip', 'items', 'payments', 'invoices', 'instalments'])
                    ->limit(self::ROWS_PER_CATEGORY)->get()->map($this->balanceRow(...)),
            ],
            'pay' => [
                'label' => 'Supplier payments',
                'clear' => 'No suppliers to pay',
                'count' => (clone $payables)->count(),
                'amount' => (float) (clone $payables)->toBase()->sum(BookingItem::payableDueExpression()),
                'more' => ['payment', route('money')],
                'rows' => $this->orderByService($payables)->with(['supplier', 'supplierPayments', 'booking.trip'])
                    ->limit(self::ROWS_PER_CATEGORY)->get()->map(fn (BookingItem $i) => [
                        'title' => 'Pay '.($i->supplier?->name ?? $i->supplier_name_snapshot ?? 'unassigned supplier'),
                        'context' => "{$i->description} · {$i->booking->trip->destination}",
                        'amount' => $i->amountPayable(),
                        ...$this->serviceDate($i),
                        'url' => route('bookings.show', $i->booking),
                    ]),
            ],
            'confirm' => [
                'label' => 'Unconfirmed services',
                'clear' => 'All services confirmed',
                'count' => (clone $unconfirmed)->count(),
                'amount' => null,
                'more' => ['service', route('bookings.index', ['status' => 'confirmed', ...$mine])],
                'rows' => $this->orderByService($unconfirmed)->with(['supplier', 'booking.trip'])
                    ->limit(self::ROWS_PER_CATEGORY)->get()->map(fn (BookingItem $i) => [
                        'title' => "Confirm {$i->description}",
                        'context' => ($i->supplier?->name ?? $i->supplier_name_snapshot ?? 'No supplier assigned')." · {$i->booking->trip->destination}",
                        'amount' => null,
                        ...$this->serviceDate($i),
                        'url' => route('bookings.show', $i->booking),
                    ]),
            ],
            'follow' => [
                'label' => 'Follow-ups due',
                'clear' => 'Follow-ups up to date',
                'count' => (clone $followUps)->count(),
                'amount' => null,
                'more' => ['follow-up', route('follow-ups.index', $mine)],
                'rows' => $followUps->with('followupable')->orderBy('due_at')
                    ->limit(self::ROWS_PER_CATEGORY)->get()->map(fn (FollowUp $f) => [
                        'title' => 'Follow up · '.$f->subjectLabel(),
                        'context' => $f->reason ?: 'No reason recorded',
                        'amount' => null,
                        'at' => $f->due_at,
                        'basis' => 'Due',
                        'past' => 'Was due',
                        'url' => $f->subjectUrl(),
                    ]),
            ],
            'prepare' => [
                'label' => 'Missing itineraries',
                'clear' => 'Itineraries ready for the next '.self::PREP_WINDOW_DAYS.' days',
                'count' => (clone $unprepared)->count(),
                'amount' => null,
                'more' => ['trip', route('trips.index', $mine)],
                'rows' => $this->orderByTripStart($unprepared)->with(['customer', 'trip'])
                    ->limit(self::ROWS_PER_CATEGORY)->get()->map(fn (Booking $b) => [
                        'title' => "Build itinerary for {$b->trip->destination}",
                        'context' => $b->customer->name,
                        'amount' => null,
                        'at' => $b->trip->start_date,
                        'basis' => 'Trip starts',
                        'past' => 'Trip started',
                        'url' => route('trips.show', $b->trip),
                    ]),
            ],
        ];

        $rows = collect($categories)
            ->flatMap(fn (array $category, string $key) => $category['rows']->map(
                fn (array $row) => [...$row, 'key' => $key, ...$this->timing($row)]
            ))
            ->sortBy(fn (array $row) => $row['at']?->getTimestamp() ?? PHP_INT_MAX)
            ->values();

        return ['categories' => $categories, 'rows' => $rows, 'total' => array_sum(array_column($categories, 'count'))];
    }

    /**
     * Confirmed bookings travelling now or still to depart, soonest first.
     *
     * @return array{bookings: Collection, total: int, next: ?Booking}
     */
    public function departures(int $limit = 6): array
    {
        $today = now()->toDateString();

        $query = Booking::query()->where('status', BookingStatus::Confirmed)
            ->whereHas('trip', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereDate('start_date', '>=', $today)
                ->orWhere(fn (Builder $q) => $q->whereNotNull('start_date')->whereDate('end_date', '>=', $today))));

        $total = (clone $query)->count();
        $ordered = $this->orderByTripStart($query);
        $bookings = (clone $ordered)
            ->with(['customer', 'trip.itinerary', 'items', 'payments', 'invoices', 'checklistItems'])
            ->limit($limit)->get();

        $next = $bookings->first(fn (Booking $b) => $b->trip->start_date->toDateString() >= $today);

        // Trips already under way can fill every row; look past them.
        if (! $next && $total > $bookings->count()) {
            $next = $ordered->with(['customer', 'trip'])
                ->whereHas('trip', fn (Builder $q) => $q->whereDate('start_date', '>=', $today))
                ->first();
        }

        return compact('bookings', 'total', 'next');
    }

    /**
     * Leads and enquiries still in play, each with its next pending follow-up.
     *
     * @return array{rows: Collection, total: int}
     */
    public function opportunities(int $limit = 5): array
    {
        // A converted lead and its enquiry are one opportunity, not two.
        $leads = Lead::query()->whereNotIn('status', [LeadStatus::Won, LeadStatus::Lost])->doesntHave('enquiries');
        $enquiries = Enquiry::query()->whereIn('status', [EnquiryStatus::New, EnquiryStatus::Planning]);
        $nextFollowUp = ['followUps' => fn ($q) => $q->pending()->orderBy('due_at')];

        $rows = (clone $leads)->with($nextFollowUp)->latest()->limit($limit)->get()->toBase()
            ->map(fn (Lead $lead) => ['type' => 'Lead', 'name' => $lead->name, 'record' => $lead, 'url' => route('leads.show', $lead)])
            ->concat((clone $enquiries)->with(['customer', ...$nextFollowUp])->latest()->limit($limit)->get()->toBase()
                ->map(fn (Enquiry $enquiry) => ['type' => 'Enquiry', 'name' => $enquiry->customer->name, 'record' => $enquiry, 'url' => route('enquiries.show', $enquiry)]))
            ->map(fn (array $row) => [...$row, 'next' => $row['record']->followUps->first()?->due_at])
            ->sortByDesc(fn (array $row) => $row['record']->created_at)
            ->take($limit)
            ->values();

        return ['rows' => $rows, 'total' => $leads->count() + $enquiries->count()];
    }

    /**
     * Groups activity by day, dropping the second copy of events the app
     * logs against both a quotation and its trip.
     */
    public function activityByDay(Collection $activity): Collection
    {
        $activity->load('subject')->loadMorph('subject', [
            Booking::class => ['trip'],
            QuotationVersion::class => ['quotation.trip'],
        ]);

        return $activity
            ->toBase()
            ->map(function ($event) {
                $place = match (true) {
                    $event->subject instanceof Booking => $event->subject->trip?->destination,
                    $event->subject instanceof QuotationVersion => $event->subject->quotation?->trip?->destination,
                    $event->subject instanceof Trip => $event->subject->destination,
                    default => null,
                };

                return [
                    'actor' => $event->causer?->name ?? 'System',
                    'text' => rtrim($event->description, '.'),
                    'place' => $place && ! str_contains($event->description, $place) ? $place : null,
                    'at' => $event->created_at,
                    'subject' => $event->subject_type,
                ];
            })
            // Only a copy on a different subject type is a double log; two
            // bookings made in the same minute are two real events.
            ->groupBy(fn (array $event) => implode('|', [$event['actor'], $event['text'], $event['place'], $event['at']->format('YmdHi')]))
            ->flatMap(fn (Collection $copies) => $copies->where('subject', $copies->first()['subject']))
            ->sortByDesc('at')
            ->groupBy(fn (array $event) => match (true) {
                $event['at']->isToday() => 'Today',
                $event['at']->isYesterday() => 'Yesterday',
                default => $event['at']->format('D, j M'),
            });
    }

    private function orderByTripStart(Builder $query): Builder
    {
        return $query->orderBy(Trip::query()->select('start_date')->whereColumn('trips.id', 'bookings.trip_id')->limit(1));
    }

    /** The agreed due date decides; without a payment plan, the trip start does. */
    private function orderByPaymentDue(Builder $query): Builder
    {
        return $query->orderByRaw('coalesce('.Booking::nextDueSql().', (select t.start_date from trips t where t.id = bookings.trip_id))');
    }

    private function balanceRow(Booking $booking): array
    {
        $due = $booking->nextPaymentDue();

        return [
            'title' => ($due ? 'Collect payment from ' : 'Collect balance from ').$booking->customer->name,
            'context' => $booking->trip->destination.($due ? ' · '.number_format($booking->amountRemaining(), 0).' left in total' : ''),
            'amount' => $due ? $due['open'] : $booking->amountRemaining(),
            'at' => $due ? $due['instalment']->due_on : $booking->trip->start_date,
            'basis' => $due ? 'Payment due' : 'Trip starts',
            'past' => $due ? 'Payment was due' : 'Trip started',
            'url' => route('bookings.show', $booking),
        ];
    }

    private function orderByService(Builder $query): Builder
    {
        $tripStart = '(select t.start_date from trips t join bookings b on b.trip_id = t.id where b.id = booking_items.booking_id)';

        return $query->orderByRaw("coalesce(booking_items.start_at, {$tripStart})");
    }

    private function serviceDate(BookingItem $item): array
    {
        return $item->start_at
            ? ['at' => $item->start_at, 'basis' => 'Service starts', 'past' => 'Service started']
            : ['at' => $item->booking->trip->start_date, 'basis' => 'Trip starts', 'past' => 'Trip started'];
    }

    /**
     * @return array{tone: string, when: string, relative: string}
     */
    private function timing(array $row): array
    {
        /** @var Carbon|null $at */
        $at = $row['at'];

        if (! $at) {
            return ['tone' => 'calm', 'when' => 'No travel date', 'relative' => ''];
        }

        $days = (int) now()->startOfDay()->diffInDays($at->copy()->startOfDay(), false);

        return [
            'tone' => match (true) {
                $days < 0 => 'late',
                $days <= 7 => 'soon',
                default => 'calm',
            },
            'when' => ($days < 0 ? $row['past'] : $row['basis']).' '.$at->format($at->isCurrentYear() ? 'j M' : 'j M Y'),
            'relative' => match (true) {
                $days === 0 => 'Today',
                $days === 1 => 'Tomorrow',
                $days === -1 => 'Yesterday',
                $days < 0 => abs($days).' days ago',
                default => "In {$days} days",
            },
        ];
    }
}
