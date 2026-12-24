<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCompanyNumber;
use App\Models\Concerns\HasOwner;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'phone', 'email', 'whatsapp', 'city', 'country', 'notes', 'owner_id', 'billing_name', 'gstin', 'state_code', 'billing_address'])]
class Customer extends Model
{
    use BelongsToCompany, HasCompanyNumber, HasFactory, HasOwner, SoftDeletes;

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function enquiries(): HasMany
    {
        return $this->hasMany(Enquiry::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function followUps(): MorphMany
    {
        return $this->morphMany(FollowUp::class, 'followupable');
    }

    /** The same person in Contacts, when they send work or are worth keeping in touch with. */
    public function contact(): HasOne
    {
        return $this->hasOne(Contact::class);
    }
}
