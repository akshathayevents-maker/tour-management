<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'booking_id', 'invoice_number', 'issued_at', 'status',
    'subtotal', 'tax_rate', 'tax_amount', 'total',
    'customer_name_snapshot', 'billing_details_snapshot',
    'cancelled_at', 'cancellation_reason',
    'company_gstin', 'company_state_code', 'customer_gstin', 'place_of_supply',
    'billing_address_snapshot', 'sac_code', 'cgst_amount', 'sgst_amount', 'igst_amount',
])]
class Invoice extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'issued_at' => 'date',
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'cancelled_at' => 'datetime',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            if (blank($invoice->created_by) && auth()->check()) {
                $invoice->created_by = auth()->id();
            }
        });
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(InvoiceLineItem::class)->orderBy('sort_order');
    }

    public function creditNote(): HasOne
    {
        return $this->hasOne(CreditNote::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** CGST + SGST, IGST, or one plain line when the company has no GSTIN. */
    public function taxLines(): array
    {
        if ($this->tax_amount === null) {
            return [];
        }

        $rate = (float) $this->tax_rate;
        $pct = fn (float $r) => rtrim(rtrim(number_format($r, 2), '0'), '.').'%';

        if ($this->igst_amount !== null) {
            return [['IGST '.$pct($rate), (float) $this->igst_amount]];
        }

        if ($this->cgst_amount !== null) {
            return [
                ['CGST '.$pct($rate / 2), (float) $this->cgst_amount],
                ['SGST '.$pct($rate / 2), (float) $this->sgst_amount],
            ];
        }

        return [['Tax '.$pct($rate), (float) $this->tax_amount]];
    }

    public function isGst(): bool
    {
        return filled($this->company_gstin);
    }

    public function isCancelled(): bool
    {
        return $this->status === InvoiceStatus::Cancelled;
    }
}
