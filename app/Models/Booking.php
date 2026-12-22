<?php

namespace App\Models;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\InvoiceStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCompanyNumber;
use App\Models\Concerns\HasOwner;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'customer_id', 'trip_id', 'accepted_quotation_version_id', 'status',
    'confirmed_at', 'completed_at', 'cancelled_at', 'cancellation_reason',
])]
class Booking extends Model
{
    use BelongsToCompany, HasCompanyNumber, HasFactory, HasOwner;

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            if (blank($booking->confirmed_at) && $booking->status === BookingStatus::Confirmed) {
                $booking->confirmed_at = now();
            }
        });
    }

    public function ownerSource(): ?Model
    {
        return $this->trip;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function acceptedQuotationVersion(): BelongsTo
    {
        return $this->belongsTo(QuotationVersion::class, 'accepted_quotation_version_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingItem::class)->orderBy('id');
    }

    /** Services that can have a voucher: only what a supplier has confirmed, in travel order. */
    public function voucherItems(): Collection
    {
        return $this->items->where('status', BookingItemStatus::Confirmed)
            ->sortBy(fn (BookingItem $item) => [$item->start_at?->getTimestamp() ?? PHP_INT_MAX, $item->id])
            ->values()->toBase();
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(BookingChecklistItem::class)->orderBy('sort_order');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class)->chaperone()->orderByDesc('paid_at');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(CustomerRefund::class)->chaperone()->orderByDesc('refunded_at');
    }

    public function instalments(): HasMany
    {
        return $this->hasMany(PaymentInstalment::class)->orderBy('due_on')->orderBy('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderByDesc('issued_at');
    }

    /**
     * Derived, never stored — the trip is "in progress" only while it's
     * genuinely running and the booking hasn't been cancelled.
     */
    public function isInProgress(): bool
    {
        if ($this->status !== BookingStatus::Confirmed) {
            return false;
        }

        $trip = $this->trip;

        if (! $trip?->start_date) {
            return false;
        }

        $end = $trip->end_date ?? $trip->start_date;

        return now()->between($trip->start_date->startOfDay(), $end->endOfDay());
    }

    /**
     * Price of the services, before tax (see totalCharged()). Cancelled
     * services are not charged, matching how supplier payables treat them.
     */
    public function totalSellPrice(): float
    {
        return (float) $this->items->where('status', '!=', BookingItemStatus::Cancelled)->sum('sell_price');
    }

    /**
     * What the customer has paid and not been given back: valid payments
     * less valid refunds. Derived, never stored, so it can never drift
     * from the actual payment records.
     */
    public function totalPaid(): float
    {
        return round($this->totalReceived() - $this->totalRefunded(), 2);
    }

    /** Every valid payment, before refunds. */
    public function totalReceived(): float
    {
        return (float) $this->payments->whereNull('voided_at')->sum('amount');
    }

    public function totalRefunded(): float
    {
        return (float) $this->refunds->whereNull('voided_at')->sum('amount');
    }

    /**
     * The tax rate the customer was billed: the newest invoice that is
     * still active decides, so a replaced invoice is never taxed twice.
     */
    public function taxRate(): float
    {
        return (float) $this->invoices->reject->isCancelled()->sortByDesc('id')->first()?->tax_rate;
    }

    /** Follows the current price, so it stays right when services change after invoicing. */
    public function taxAmount(): float
    {
        return round($this->totalSellPrice() * $this->taxRate() / 100, 2);
    }

    /** What the suppliers charge for the services still on the booking. */
    public function supplierCost(): float
    {
        return (float) $this->items->where('status', '!=', BookingItemStatus::Cancelled)->sum('cost');
    }

    /**
     * Why the profit cannot be worked out yet, or null when it can.
     * Tax is the government's, so profit is always before tax.
     */
    public function profitUnknownReason(): ?string
    {
        $active = $this->items->where('status', '!=', BookingItemStatus::Cancelled);
        $noSell = $active->whereNull('sell_price')->count();
        $noCost = $active->whereNotNull('supplier_id')->whereNull('cost')->count();

        return match (true) {
            $active->isEmpty() => 'No services yet',
            $noSell > 0 => $noSell.' '.str('service')->plural($noSell).' without a customer price',
            $noCost > 0 => $noCost.' '.str('supplier price')->plural($noCost).' not known yet',
            $this->supplierCost() <= 0 => 'No supplier costs added yet',
            default => null,
        };
    }

    /** Customer price minus supplier cost, before tax. Null until every price is known. */
    public function profit(): ?float
    {
        return $this->profitUnknownReason() === null
            ? round($this->totalSellPrice() - $this->supplierCost(), 2)
            : null;
    }

    /** Profit as a share of the customer price, e.g. 18.5. */
    public function profitPercent(): ?float
    {
        $profit = $this->profit();
        $sell = $this->totalSellPrice();

        return $profit !== null && $sell > 0 ? round($profit / $sell * 100, 1) : null;
    }

    /** Everything the customer has to pay: services plus invoiced tax. */
    public function totalCharged(): float
    {
        return round($this->totalSellPrice() + $this->taxAmount(), 2);
    }

    public function amountRemaining(): float
    {
        return round($this->totalCharged() - $this->totalPaid(), 2);
    }

    /**
     * The agreed payments with what is still open on each. Money received
     * always settles the earliest due date first, so nothing has to be
     * matched by hand and a voided payment reopens the right date.
     *
     * @return Collection<int, array{instalment: PaymentInstalment, open: float, state: string}>
     */
    public function paymentPlan(): Collection
    {
        $covered = 0.0;
        $paid = $this->totalPaid();
        $total = $this->totalCharged();

        return $this->instalments->toBase()->map(function (PaymentInstalment $instalment) use (&$covered, $paid, $total) {
            $from = $covered;
            // Never ask for more than the booking costs.
            $covered = round(min($total, $covered + (float) $instalment->amount), 2);
            $open = round(max(0, $covered - max($from, $paid)), 2);

            return [
                'instalment' => $instalment,
                'open' => $open,
                'state' => match (true) {
                    $open <= 0 => 'paid',
                    $instalment->due_on->isToday() => 'today',
                    $instalment->due_on->isPast() => 'late',
                    default => 'upcoming',
                },
            ];
        });
    }

    /** The earliest due date that is not fully paid yet. */
    public function nextPaymentDue(): ?array
    {
        return $this->paymentPlan()->firstWhere('open', '>', 0);
    }

    /** Received so far, in SQL. */
    public static function paidSql(): string
    {
        return '((select coalesce(sum(cp.amount), 0) from customer_payments cp where cp.booking_id = bookings.id and cp.voided_at is null)'
            .' - (select coalesce(sum(cr.amount), 0) from customer_refunds cr where cr.booking_id = bookings.id and cr.voided_at is null))';
    }

    /** Planned to be paid before one bound date, in SQL. */
    public static function plannedBeforeSql(): string
    {
        return '(select coalesce(sum(pi.amount), 0) from payment_instalments pi where pi.booking_id = bookings.id and pi.due_on < ?)';
    }

    /** SQL equivalent of nextPaymentDue()'s date. */
    public static function nextDueSql(): string
    {
        return '(select min(pi.due_on) from payment_instalments pi where pi.booking_id = bookings.id and '.self::paidSql()
            .' < (select sum(p2.amount) from payment_instalments p2 where p2.booking_id = pi.booking_id'
            .' and (p2.due_on < pi.due_on or (p2.due_on = pi.due_on and p2.id <= pi.id))))';
    }

    /**
     * SQL equivalent of amountRemaining(), for filtering and totals.
     * Every page that sums balances in SQL must use this one definition.
     */
    public static function balanceDueSql(): string
    {
        $price = "(select coalesce(sum(bi.sell_price), 0) from booking_items bi where bi.booking_id = bookings.id and bi.status != '"
            .BookingItemStatus::Cancelled->value."')";

        return "round({$price} + round({$price} * ".self::taxRateSql().' / 100, 2) - '.self::paidSql().', 2)';
    }

    /** SQL equivalent of taxRate(). */
    private static function taxRateSql(): string
    {
        return '(select coalesce(max(iv.tax_rate), 0) from invoices iv where iv.id = (select max(i2.id) from invoices i2'
            ." where i2.company_id = bookings.company_id and i2.booking_id = bookings.id and i2.status != '".InvoiceStatus::Cancelled->value."'))";
    }

    public static function balanceDueExpression(): Expression
    {
        return DB::raw(self::balanceDueSql());
    }

    public function scopeWithBalanceDue(Builder $query): Builder
    {
        return $query->where(self::balanceDueExpression(), '>', 0);
    }

    /**
     * Bookings whose money still matters. Completing a trip does not settle
     * it; only a cancelled booking is out. Money, Dashboard, Bookings
     * and Customers all use this one rule.
     */
    public function scopeBillable(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), '!=', BookingStatus::Cancelled);
    }

    /** The same rule as scopeBillable(), for a booking already loaded. */
    public function isBillable(): bool
    {
        return $this->status !== BookingStatus::Cancelled;
    }

    public function isFullyPaid(): bool
    {
        return $this->totalCharged() > 0 && $this->amountRemaining() <= 0.0;
    }

    /**
     * Once Completed or Cancelled, operational data (items, supplier
     * assignments, statuses) freezes — only the checklist stays editable,
     * since post-trip items like "feedback requested" are meant to happen
     * after the booking closes.
     */
    public function isOperationallyLocked(): bool
    {
        return $this->status !== BookingStatus::Confirmed;
    }

    /**
     * Read-model for "what's still missing" — status indicators, not a
     * score, composed at render time from data that already has a home
     * (items, checklist). Nothing here is stored.
     *
     * @return array<int, array{label: string, state: string, ok: bool}>
     */
    public function readinessRows(): array
    {
        $rows = [[
            'label' => 'Customer confirmation',
            'state' => $this->status->label(),
            'ok' => $this->status !== BookingStatus::Cancelled,
        ]];

        $active = $this->items->where('status', '!=', BookingItemStatus::Cancelled);

        foreach ($active->groupBy(fn ($item) => $item->category?->label() ?? 'Other') as $label => $items) {
            $state = match (true) {
                $items->contains('status', BookingItemStatus::Pending) => BookingItemStatus::Pending,
                $items->contains('status', BookingItemStatus::Requested) => BookingItemStatus::Requested,
                $items->contains('status', BookingItemStatus::Held) => BookingItemStatus::Held,
                default => BookingItemStatus::Confirmed,
            };

            $rows[] = ['label' => $label, 'state' => $state->label(), 'ok' => $state === BookingItemStatus::Confirmed];
        }

        $total = $this->checklistItems->count();
        $done = $this->checklistItems->filter->isDone()->count();

        $rows[] = [
            'label' => 'Checklist',
            'state' => "{$done} / {$total} completed",
            'ok' => $total > 0 && $done === $total,
        ];

        return $rows;
    }
}
