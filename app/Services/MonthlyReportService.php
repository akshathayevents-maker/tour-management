<?php

namespace App\Services;

use App\Enums\BookingItemStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\CustomerPayment;
use App\Models\CustomerRefund;
use App\Models\Enquiry;
use App\Models\SupplierPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One month of the business, two ways. Money that moved in the month
 * (cash in and out by date), and trips that travelled in the month, which
 * is when their profit is earned. Profit is before tax and counts only
 * bookings whose every price is known; the rest are counted separately.
 */
class MonthlyReportService
{
    public function for(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();
        $between = fn ($query, string $column) => $query->whereBetween($column, [$from, $to]);

        $received = (float) $between(CustomerPayment::query()->whereNull('voided_at'), 'paid_at')->sum('amount');
        $refunded = (float) $between(CustomerRefund::query()->whereNull('voided_at'), 'refunded_at')->sum('amount');
        $paidOut = (float) $between(SupplierPayment::query()->whereNull('voided_at'), 'paid_at')->sum('amount');

        $travelled = $this->travelled($from, $to);
        $known = $travelled->filter(fn (Booking $booking) => $booking->profit() !== null);
        $sales = (float) $travelled->sum(fn (Booking $booking) => $booking->totalSellPrice());
        $knownSales = (float) $known->sum(fn (Booking $booking) => $booking->totalSellPrice());
        $profit = round((float) $known->sum(fn (Booking $booking) => $booking->profit()), 2);

        $newBookings = Booking::query()->billable()->whereBetween('created_at', [$month->startOfMonth(), $month->endOfMonth()]);
        $enquiries = Enquiry::query()->whereBetween('created_at', [$month->startOfMonth(), $month->endOfMonth()]);

        return [
            'month' => $month,
            'received' => $received,
            'refunded' => $refunded,
            'paidOut' => $paidOut,
            'cash' => round($received - $refunded - $paidOut, 2),
            'trips' => $travelled->count(),
            'sales' => $sales,
            'profit' => $profit,
            'margin' => $knownSales > 0 ? round($profit / $knownSales * 100, 1) : null,
            'profitKnown' => $known->count(),
            'profitUnknown' => $travelled->count() - $known->count(),
            'newBookings' => (clone $newBookings)->count(),
            'newBookingValue' => (float) BookingItem::query()
                ->whereIn('booking_id', (clone $newBookings)->select('id'))
                ->where('status', '!=', BookingItemStatus::Cancelled)
                ->sum('sell_price'),
            'enquiries' => (clone $enquiries)->count(),
            'enquiriesBooked' => (clone $enquiries)->whereHas('trip.bookings')->count(),
            'destinations' => $this->groupBy($travelled, fn (Booking $b) => Str::ucfirst(Str::lower(trim($b->trip->destination)))),
            'staff' => $this->groupBy($travelled, fn (Booking $b) => $b->owner?->name ?? 'Nobody assigned'),
            'bookings' => $travelled,
        ];
    }

    /** Live bookings whose trip started in the month, oldest first. */
    public function travelled(string $from, string $to): Collection
    {
        return Booking::query()->billable()
            ->whereHas('trip', fn ($q) => $q->whereBetween('start_date', [$from, $to]))
            ->with(['trip', 'customer', 'owner', 'items', 'payments', 'refunds', 'invoices'])
            ->get()
            ->sortBy(fn (Booking $b) => [$b->trip->start_date, $b->id])
            ->values();
    }

    /** Trips, sales and known profit per name, biggest sales first. */
    private function groupBy(Collection $bookings, callable $key): Collection
    {
        return $bookings->groupBy($key)->map(fn (Collection $group, string $name) => [
            'name' => $name,
            'trips' => $group->count(),
            'sales' => (float) $group->sum(fn (Booking $b) => $b->totalSellPrice()),
            'profit' => round((float) $group->sum(fn (Booking $b) => $b->profit() ?? 0), 2),
            'unknown' => $group->filter(fn (Booking $b) => $b->profit() === null)->count(),
        ])->sortByDesc('sales')->values();
    }
}
