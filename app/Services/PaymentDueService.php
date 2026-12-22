<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What customers should have paid by now, across confirmed and completed bookings,
 * according to their payment plans.
 */
class PaymentDueService
{
    public const SOON_DAYS = 7;

    private const ROWS = 8;

    /**
     * @return array{late: float, lateCount: int, soon: float, soonCount: int, total: int, rows: Collection, unplanned: int}
     */
    public function summary(): array
    {
        $bookings = Booking::query()->billable()->withBalanceDue();

        // Never ask for more than the booking still owes, even when its
        // total dropped after the plan was agreed.
        $capped = fn (string $column) => "(case when {$column} > balance then balance when {$column} < 0 then 0 else {$column} end)";

        $totals = DB::query()
            ->fromSub((clone $bookings)->toBase()
                ->selectRaw(Booking::balanceDueSql().' as balance')
                ->selectRaw(Booking::plannedBeforeSql().' - '.Booking::paidSql().' as late', [$this->today()])
                ->selectRaw(Booking::plannedBeforeSql().' - '.Booking::paidSql().' as soon', [$this->soonLimit()]), 'b')
            ->selectRaw("coalesce(sum({$capped('late')}), 0) as late")
            ->selectRaw("coalesce(sum({$capped('soon')}), 0) as soon")
            ->selectRaw('coalesce(sum(case when late > 0 then 1 else 0 end), 0) as late_count')
            ->selectRaw('coalesce(sum(case when soon > 0 then 1 else 0 end), 0) as total')
            ->selectRaw("coalesce(sum(case when {$capped('soon')} > {$capped('late')} then 1 else 0 end), 0) as soon_count")
            ->first();

        $rows = (clone $bookings)
            ->whereRaw(Booking::plannedBeforeSql().' > '.Booking::paidSql(), [$this->soonLimit()])
            ->with(['customer', 'trip', 'company', 'items', 'payments', 'refunds', 'invoices', 'instalments'])
            ->orderByRaw(Booking::nextDueSql())
            ->limit(self::ROWS)
            ->get();

        return [
            'late' => (float) $totals->late,
            'lateCount' => (int) $totals->late_count,
            'soon' => (float) $totals->soon - (float) $totals->late,
            'soonCount' => (int) $totals->soon_count,
            'total' => (int) $totals->total,
            'rows' => $rows,
            // Only a confirmed booking can still be given a plan.
            'unplanned' => (clone $bookings)->where('status', BookingStatus::Confirmed)->doesntHave('instalments')->count(),
        ];
    }

    private function today(): string
    {
        return now()->toDateString();
    }

    /** First day that is no longer "soon". */
    private function soonLimit(): string
    {
        return now()->addDays(self::SOON_DAYS + 1)->toDateString();
    }
}
