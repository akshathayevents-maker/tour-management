<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reverses a cancelled GST invoice in full. Who and what was billed stay on the invoice it points to. */
#[Fillable([
    'invoice_id', 'credit_note_number', 'issued_at', 'reason',
    'subtotal', 'tax_rate', 'tax_amount', 'cgst_amount', 'sgst_amount', 'igst_amount', 'total',
])]
class CreditNote extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CreditNote $note) {
            if (blank($note->created_by) && auth()->check()) {
                $note->created_by = auth()->id();
            }
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
