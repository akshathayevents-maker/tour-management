<?php

namespace App\Models;

use App\Enums\EnquiryStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOwner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'customer_id', 'lead_id', 'destination', 'start_date', 'end_date',
    'adults', 'children', 'budget', 'hotel_category', 'transport_required',
    'meal_plan', 'notes', 'status', 'lost_reason', 'travel_month',
])]
class Enquiry extends Model
{
    use BelongsToCompany, HasFactory, HasOwner, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => EnquiryStatus::class,
            'start_date' => 'date',
            'travel_month' => 'date',
            'end_date' => 'date',
            'budget' => 'decimal:2',
            'transport_required' => 'boolean',
        ];
    }

    /** When they travel, as precisely as anyone knows: exact dates, a month, or null. */
    public function travelLabel(): ?string
    {
        return match (true) {
            $this->start_date && $this->end_date => $this->start_date->format('j M').' to '.$this->end_date->format('j M Y'),
            $this->start_date !== null => $this->start_date->format('j M Y'),
            default => $this->travel_month?->format('F Y'),
        };
    }

    public function ownerSource(): ?Model
    {
        return $this->lead;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function followUps(): MorphMany
    {
        return $this->morphMany(FollowUp::class, 'followupable');
    }

    /**
     * Inverse of Trip::enquiry() — Trip owns the enquiry_id FK, so this is
     * a reverse lookup, not a stored link. Null until "Start planning" on
     * the enquiry's show page creates the Trip.
     */
    public function trip(): HasOne
    {
        return $this->hasOne(Trip::class);
    }
}
