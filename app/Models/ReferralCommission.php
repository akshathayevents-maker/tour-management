<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the business agreed to give whoever sent an enquiry. Recorded only
 * when staff choose to. Kept apart from every customer and supplier figure:
 * profit, invoices and balances never read this table.
 */
#[Fillable(['enquiry_id', 'contact_id', 'amount', 'status', 'paid_on', 'paid_method', 'note'])]
class ReferralCommission extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => CommissionStatus::class,
            'amount' => 'decimal:2',
            'paid_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReferralCommission $commission) {
            if (blank($commission->created_by) && auth()->check()) {
                $commission->created_by = auth()->id();
            }
        });
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
