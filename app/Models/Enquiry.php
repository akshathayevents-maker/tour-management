<?php

namespace App\Models;

use App\Enums\EnquiryStatus;
use App\Enums\LeadSource;
use App\Enums\ReferralType;
use App\Enums\TransportNeed;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCompanyNumber;
use App\Models\Concerns\HasOwner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'customer_id', 'lead_id', 'destination', 'start_date', 'end_date',
    'adults', 'children', 'budget', 'hotel_category', 'transport_required',
    'meal_plan', 'notes', 'status', 'lost_reason', 'travel_month',
    'is_group', 'rooms', 'transport_needs',
    'referred_by_contact_id', 'referral_type', 'source', 'campaign', 'referral_notes',
])]
class Enquiry extends Model
{
    use BelongsToCompany, HasCompanyNumber, HasFactory, HasOwner, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => EnquiryStatus::class,
            'start_date' => 'date',
            'travel_month' => 'date',
            'end_date' => 'date',
            'budget' => 'decimal:2',
            'transport_required' => 'boolean',
            'is_group' => 'boolean',
            'transport_needs' => AsEnumCollection::of(TransportNeed::class),
            'referral_type' => ReferralType::class,
            'source' => LeadSource::class,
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

    /** "Group: 25 adults, 2 children", or null when nobody knows yet. */
    public function peopleLabel(): ?string
    {
        $people = collect([
            $this->adults ? $this->adults.' '.Str::plural('adult', $this->adults) : null,
            $this->children ? $this->children.' '.Str::plural('child', $this->children) : null,
        ])->filter()->join(', ');

        return match (true) {
            ! $this->is_group => $people ?: null,
            $people === '' => 'Group, number not known',
            default => "Group: {$people}",
        };
    }

    /** "Lake Hotel, My Village (4 star)", or whichever of the two is known. */
    public function hotelLabel(): ?string
    {
        $names = $this->hotels->pluck('name')->join(', ');

        return $names && $this->hotel_category ? "{$names} ({$this->hotel_category})" : ($names ?: $this->hotel_category);
    }

    public function transportLabel(): ?string
    {
        $rides = collect($this->transport_needs)->map(fn (TransportNeed $need) => $need->label())->join(', ');

        return match ($this->transport_required) {
            null => null,
            false => 'Not needed',
            true => $rides ?: 'Needed',
        };
    }

    /** What they asked for, label => answer, null when nobody asked yet. Needs `hotels` loaded. */
    public function wishes(): array
    {
        return [
            'Hotel' => $this->hotelLabel(),
            'Rooms' => $this->rooms,
            'Meals' => $this->meal_plan,
            'Transport' => $this->transportLabel(),
        ];
    }

    public function ownerSource(): ?Model
    {
        return $this->lead;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Suppliers of type hotel the customer is interested in. */
    public function hotels(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'enquiry_hotel')->orderBy('name');
    }

    /** Who sent this enquiry. Kept even after the contact is marked inactive. */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'referred_by_contact_id');
    }

    public function commission(): HasOne
    {
        return $this->hasOne(ReferralCommission::class);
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
