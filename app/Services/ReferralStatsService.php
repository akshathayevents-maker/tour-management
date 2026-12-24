<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Referral numbers, counted from real enquiries and bookings. Every enquiry
 * is counted once, however many bookings its trip has. Definitions:
 *
 *  - referred:     enquiries that name the referrer (deleted ones are left out)
 *  - won:          of those, enquiries whose trip has a booking that is not cancelled
 *  - lost:         not won, and marked lost or cancelled, or every booking was cancelled
 *  - open:         neither won nor lost yet
 *  - rate:         won ÷ (won + lost); open enquiries are still undecided. Null when nothing is decided.
 *  - bookings:     bookings that are not cancelled (a trip can have more than one)
 *  - booked_value: price of the services on those bookings, before tax. Not money received.
 *  - collected:    money received on any of their bookings, less refunds. The cash.
 *
 * Commission never touches these figures.
 */
class ReferralStatsService
{
    public const PERIODS = [
        '90d' => 'Last 90 days',
        '12m' => 'Last 12 months',
        'all' => 'All time',
    ];

    public const GROUPS = [
        'contact' => 'Contact',
        'type' => 'Referral type',
        'source' => 'Source',
        'campaign' => 'Campaign',
        'destination' => 'Destination',
    ];

    public static function periodStart(string $period): ?Carbon
    {
        return match ($period) {
            '90d' => now()->subDays(90)->startOfDay(),
            'all' => null,
            default => now()->subMonths(12)->startOfDay(),
        };
    }

    /** Figures per contact, keyed by contact id. Only contacts with at least one referral appear. */
    public function byContact(?Carbon $from = null, ?array $contactIds = null): Collection
    {
        return $this->grouped('contact', $from, true, $contactIds)->keyBy('group_key');
    }

    /**
     * Figures per contact, type, source, campaign or destination.
     *
     * @param  bool  $referredOnly  false counts every enquiry, so sources can be compared with each other
     */
    public function grouped(string $by, ?Carbon $from = null, bool $referredOnly = true, ?array $contactIds = null): Collection
    {
        [$key, $label] = match ($by) {
            'type' => ['referral_type', 'min(referral_type)'],
            'source' => ['source', 'min(source)'],
            'campaign' => ['lower(campaign)', 'min(campaign)'],
            'destination' => ['lower(trim(destination))', 'min(trim(destination))'],
            default => ['contact_id', 'min(contact_id)'],
        };

        return DB::query()
            ->fromSub($this->perEnquiry($from, $referredOnly, $contactIds), 'x')
            ->when($by === 'campaign', fn (Builder $q) => $q->whereNotNull('campaign')->where('campaign', '!=', ''))
            ->groupByRaw($key)
            ->selectRaw("{$key} as group_key, {$label} as group_label")
            ->selectRaw($this->aggregates())
            ->orderByDesc('referred')
            ->get()
            ->map($this->finish(...));
    }

    /** One row of figures for everything in the period. */
    public function totals(?Carbon $from = null, bool $referredOnly = true): object
    {
        $row = DB::query()->fromSub($this->perEnquiry($from, $referredOnly), 'x')->selectRaw($this->aggregates())->first();

        return $this->finish($row);
    }

    /**
     * One row per enquiry: what happened to it. The company scope is applied here, not by a model.
     *
     * Built from set-based aggregates (one pass per table, joined by enquiry) rather than
     * subqueries per enquiry, so the cost grows with the company's bookings, not with
     * enquiries × bookings. Every table is filtered by company so the company indexes apply.
     */
    private function perEnquiry(?Carbon $from, bool $referredOnly, ?array $contactIds = null): Builder
    {
        $company = auth()->user()?->company_id ?? 0;
        $live = "b.status != '".BookingStatus::Cancelled->value."'";

        $enquiries = fn (Builder $q, string $e) => $q
            ->where("{$e}.company_id", $company)
            ->whereNull("{$e}.deleted_at")
            ->when($referredOnly, fn (Builder $q) => $q->whereNotNull("{$e}.referred_by_contact_id"))
            ->when($contactIds !== null, fn (Builder $q) => $q->whereIn("{$e}.referred_by_contact_id", $contactIds ?: [0]))
            ->when($from, fn (Builder $q) => $q->where("{$e}.created_at", '>=', $from));

        $perBooking = fn (string $table, string $sum, ?\Closure $where = null) => DB::table($table)
            ->where('company_id', $company)
            ->when($where, $where)
            ->groupBy('booking_id')
            ->select('booking_id')
            ->selectRaw("sum({$sum}) as total");

        $items = $perBooking('booking_items', 'sell_price', fn (Builder $q) => $q->where('status', '!=', BookingItemStatus::Cancelled->value));
        $paid = $perBooking('customer_payments', 'amount', fn (Builder $q) => $q->whereNull('voided_at'));
        $refunded = $perBooking('customer_refunds', 'amount', fn (Builder $q) => $q->whereNull('voided_at'));

        // Bookings of the enquiries' trips, summed per enquiry. A trip can have several bookings.
        $outcomes = DB::table('bookings as b')
            ->join('trips as t', 't.id', '=', 'b.trip_id')
            ->join('enquiries as te', 'te.id', '=', 't.enquiry_id')
            ->where('b.company_id', $company)
            ->where('t.company_id', $company)
            ->whereNull('t.deleted_at')
            ->tap(fn (Builder $q) => $enquiries($q, 'te'))
            ->leftJoinSub($items, 'bi', 'bi.booking_id', '=', 'b.id')
            ->leftJoinSub($paid, 'cp', 'cp.booking_id', '=', 'b.id')
            ->leftJoinSub($refunded, 'cr', 'cr.booking_id', '=', 'b.id')
            ->groupBy('t.enquiry_id')
            ->select('t.enquiry_id')
            ->selectRaw('count(*) as bookings_any')
            ->selectRaw("sum(case when {$live} then 1 else 0 end) as bookings_live")
            ->selectRaw("sum(case when {$live} then coalesce(bi.total, 0) else 0 end) as booked_value")
            ->selectRaw('sum(coalesce(cp.total, 0)) - sum(coalesce(cr.total, 0)) as collected');

        return DB::table('enquiries as e')
            ->tap(fn (Builder $q) => $enquiries($q, 'e'))
            ->leftJoinSub($outcomes, 'o', 'o.enquiry_id', '=', 'e.id')
            ->select(['e.id', 'e.status', 'e.created_at', 'e.destination', 'e.source', 'e.campaign', 'e.referral_type', 'e.referred_by_contact_id as contact_id'])
            ->selectRaw('coalesce(o.bookings_any, 0) as bookings_any')
            ->selectRaw('coalesce(o.bookings_live, 0) as bookings_live')
            ->selectRaw('coalesce(o.booked_value, 0) as booked_value')
            ->selectRaw('coalesce(o.collected, 0) as collected');
    }

    private function aggregates(): string
    {
        $dropped = "'".EnquiryStatus::Lost->value."', '".EnquiryStatus::Cancelled->value."'";
        $lost = "bookings_live = 0 and (status in ({$dropped}) or bookings_any > 0)";

        return implode(', ', [
            'count(*) as referred',
            'sum(case when bookings_live > 0 then 1 else 0 end) as won',
            "sum(case when {$lost} then 1 else 0 end) as lost",
            'coalesce(sum(bookings_live), 0) as bookings',
            'coalesce(sum(booked_value), 0) as booked_value',
            'coalesce(sum(collected), 0) as collected',
            'max(created_at) as last_referral',
        ]);
    }

    private function finish(object $row): object
    {
        foreach (['referred', 'won', 'lost', 'bookings'] as $count) {
            $row->{$count} = (int) ($row->{$count} ?? 0);
        }
        $row->booked_value = round((float) $row->booked_value, 2);
        $row->collected = round((float) $row->collected, 2);
        $row->open = $row->referred - $row->won - $row->lost;
        $decided = $row->won + $row->lost;
        $row->rate = $decided > 0 ? round($row->won / $decided * 100) : null;
        $row->last_referral = $row->last_referral ? Carbon::parse($row->last_referral) : null;

        return $row;
    }
}
