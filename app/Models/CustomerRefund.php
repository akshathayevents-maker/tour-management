<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money given back to the customer. It lowers what they have paid on the booking. */
#[Fillable(['booking_id', 'refund_number', 'amount', 'method', 'refunded_at', 'reference', 'reason'])]
class CustomerRefund extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'refunded_at' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CustomerRefund $refund) {
            if (blank($refund->created_by) && auth()->check()) {
                $refund->created_by = auth()->id();
            }
        });
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function void(string $reason): void
    {
        $this->forceFill(['voided_at' => now(), 'voided_reason' => $reason])->save();
    }
}
