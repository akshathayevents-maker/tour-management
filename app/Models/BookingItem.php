<?php

namespace App\Models;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\QuotationLineCategory;
use App\Models\Concerns\BelongsToCompany;
use App\Services\BookingChecklistService;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'supplier_id', 'description', 'category', 'sell_price', 'cost',
    'start_at', 'end_at', 'confirmation_number', 'status', 'notes', 'voucher_note',
    'supplier_name_snapshot', 'supplier_phone_snapshot',
    'cancelled_at', 'cancellation_reason',
    'conflict_overridden_by', 'conflict_overridden_at', 'conflict_override_reason',
])]
class BookingItem extends Model
{
    use BelongsToCompany, HasFactory;

    protected static function booted(): void
    {
        // A first hotel or cab brings its check-in or pickup reminder.
        static::saved(function (BookingItem $item) {
            if ($item->wasRecentlyCreated || $item->wasChanged(['category', 'supplier_id', 'status'])) {
                app(BookingChecklistService::class)->syncLater($item->booking_id);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'category' => QuotationLineCategory::class,
            'status' => BookingItemStatus::class,
            'sell_price' => 'decimal:2',
            'cost' => 'decimal:2',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'conflict_overridden_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Live services taking place on any day between two dates, both included.
     * Cancelling a booking leaves its services as they were, so check both.
     */
    public function scopeOnDates(Builder $query, Carbon $start, Carbon $end): Builder
    {
        return $query->betweenDates($start, $end)
            ->whereHas('booking', fn ($booking) => $booking->where('status', '!=', BookingStatus::Cancelled));
    }

    /**
     * Same dates, cancelled bookings included. Without an end date a service
     * lasts the one day it starts on.
     */
    public function scopeBetweenDates(Builder $query, Carbon $start, Carbon $end): Builder
    {
        $from = $start->copy()->startOfDay();

        return $query
            ->whereIn('status', BookingItemStatus::activeForConflicts())
            ->where('start_at', '<=', $end->copy()->endOfDay())
            ->where(fn ($dates) => $dates
                ->where('end_at', '>=', $from)
                ->orWhere(fn ($oneDay) => $oneDay->whereNull('end_at')->where('start_at', '>=', $from)));
    }

    public function conflictOverriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conflict_overridden_by');
    }

    public function supplierPayments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderByDesc('paid_at');
    }

    /**
     * Sum of valid (non-voided) supplier payments — derived, never
     * stored, mirroring Booking::totalPaid() for customer payments.
     */
    public function totalPaidToSupplier(): float
    {
        return (float) $this->supplierPayments->whereNull('voided_at')->sum('amount');
    }

    public function amountPayable(): ?float
    {
        if ($this->cost === null) {
            return null;
        }

        return (float) $this->cost - $this->totalPaidToSupplier();
    }

    /**
     * SQL equivalent of amountPayable(), for filtering and totals.
     */
    public static function payableDueExpression(): Expression
    {
        return DB::raw('(booking_items.cost - (select coalesce(sum(sp.amount), 0) from supplier_payments sp'
            .' where sp.booking_item_id = booking_items.id and sp.voided_at is null))');
    }

    public function scopeWithPayableDue(Builder $query): Builder
    {
        return $query->whereNotNull('cost')
            ->where('status', '!=', BookingItemStatus::Cancelled)
            ->where(self::payableDueExpression(), '>', 0);
    }

    public function isFullyPaidToSupplier(): bool
    {
        return $this->cost !== null && $this->amountPayable() <= 0.0;
    }
}
