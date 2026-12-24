<?php

namespace App\Models;

use App\Enums\ContactCategory;
use App\Enums\FollowUpStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOwner;
use App\Services\FormSuggestionService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Someone who sends the business work, or might: an agent, a hotel manager,
 * a past customer, a friend. A customer or supplier is linked, never copied.
 */
#[Fillable([
    'name', 'organisation', 'category', 'phone', 'whatsapp', 'email', 'city', 'owner_id',
    'introduced_by_contact_id', 'introduced_note', 'notes', 'preferences', 'tags',
    'commission_terms', 'is_active', 'customer_id', 'supplier_id',
])]
class Contact extends Model
{
    use BelongsToCompany, HasFactory, HasOwner;

    /** No conversation for this long and a contact needs attention. */
    public const QUIET_DAYS = 60;

    /** Referred before, but nothing new for this long: gone quiet. */
    public const DORMANT_DAYS = 180;

    public const MAX_TAGS = 8;

    protected function casts(): array
    {
        return [
            'category' => ContactCategory::class,
            'tags' => 'array',
            'is_active' => 'boolean',
            'last_contacted_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function introducedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'introduced_by_contact_id');
    }

    public function introduced(): HasMany
    {
        return $this->hasMany(self::class, 'introduced_by_contact_id');
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(ContactInteraction::class);
    }

    public function referredEnquiries(): HasMany
    {
        return $this->hasMany(Enquiry::class, 'referred_by_contact_id');
    }

    public function referredLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'referred_by_contact_id');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(ReferralCommission::class);
    }

    public function followUps(): MorphMany
    {
        return $this->morphMany(FollowUp::class, 'followupable');
    }

    public function pendingFollowUps(): MorphMany
    {
        return $this->followUps()->where('status', FollowUpStatus::Pending);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_active'), true);
    }

    /** Active, and nobody has spoken to them for QUIET_DAYS (or ever). */
    public function scopeNeedsAttention(Builder $query): Builder
    {
        return $query->active()->where(fn (Builder $q) => $q
            ->whereNull($q->qualifyColumn('last_contacted_at'))
            ->orWhere($q->qualifyColumn('last_contacted_at'), '<', now()->subDays(self::QUIET_DAYS)));
    }

    /** Has sent at least one enquiry. */
    public function scopeHasReferred(Builder $query): Builder
    {
        return $query->whereHas('referredEnquiries');
    }

    /** Sent work before, nothing in DORMANT_DAYS. */
    public function scopeGoneQuiet(Builder $query): Builder
    {
        return $query->active()->hasReferred()
            ->whereDoesntHave('referredEnquiries', fn (Builder $q) => $q->where('created_at', '>=', now()->subDays(self::DORMANT_DAYS)));
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $digits = preg_replace('/\D/', '', $term);

        return $query->where(fn (Builder $q) => $q
            ->whereLike('name', "%{$term}%")
            ->orWhereLike('organisation', "%{$term}%")
            ->orWhereLike('city', "%{$term}%")
            ->when(strlen($digits) >= 3, fn (Builder $q) => $q
                ->orWhereRaw(FormSuggestionService::digitsOf('phone').' LIKE ?', ["%{$digits}%"])
                ->orWhereRaw(FormSuggestionService::digitsOf('whatsapp').' LIKE ?', ["%{$digits}%"])));
    }

    public function chatNumber(): ?string
    {
        return $this->whatsapp ?: $this->phone;
    }

    public function isQuiet(): bool
    {
        return $this->is_active && ($this->last_contacted_at === null || $this->last_contacted_at->lt(now()->subDays(self::QUIET_DAYS)));
    }

    /** One line under the name: organisation and city. */
    public function place(): string
    {
        return collect([$this->organisation, $this->city])->filter()->join(' · ');
    }

    /** Moves "last contacted" forward, never back: logging an old call does not hide a newer one. */
    public function touchContacted(\DateTimeInterface $at): void
    {
        if ($this->last_contacted_at === null || $this->last_contacted_at->lt($at)) {
            $this->forceFill(['last_contacted_at' => $at])->save();
        }
    }
}
