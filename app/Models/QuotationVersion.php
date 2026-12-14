<?php

namespace App\Models;

use App\Enums\QuotationVersionStatus;
use App\Enums\TripStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['quotation_id', 'version_number', 'status', 'sent_at', 'valid_until', 'terms', 'notes'])]
class QuotationVersion extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => QuotationVersionStatus::class,
            'sent_at' => 'datetime',
            'valid_until' => 'date',
            'customer_accepted_at' => 'datetime',
            'change_requested_at' => 'datetime',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(QuotationLineItem::class)->orderBy('sort_order');
    }

    /**
     * Once sent, a version is a record of what the customer was actually
     * shown — editing it after the fact would silently rewrite history.
     * Changes go into a new version instead (see QuotationVersionService).
     */
    public function isEditable(): bool
    {
        return $this->status === QuotationVersionStatus::Draft;
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null
            // The last valid day still counts in full.
            && $this->valid_until->copy()->endOfDay()->isPast()
            && $this->status === QuotationVersionStatus::Sent;
    }

    /** A later version already went to the customer, so this one is no longer the offer. */
    public function hasNewerOffer(): bool
    {
        return $this->quotation->versions->contains(fn (self $other) => $other->version_number > $this->version_number && ! $other->isEditable());
    }

    /** Whether the customer can still accept it, or ask for a change, on their own link. */
    public function isOpenForAnswer(): bool
    {
        return $this->status === QuotationVersionStatus::Sent
            && ! $this->isExpired()
            && ! $this->hasNewerOffer()
            && ! in_array($this->quotation->trip->status, [TripStatus::Cancelled, TripStatus::Completed], true);
    }

    /** They asked for a change and nobody has decided this version since. */
    public function isChangeWanted(): bool
    {
        return $this->change_requested_at !== null && $this->status === QuotationVersionStatus::Sent;
    }

    /**
     * Answered by the customer on their link, and now waiting for the team:
     * accepted but not booked, or a change asked for and no newer version yet.
     */
    public function scopeWaitingForTeam(Builder $query): Builder
    {
        return $query
            ->whereHas('quotation.trip', fn (Builder $trip) => $trip->whereNotIn('status', [TripStatus::Cancelled, TripStatus::Completed]))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $accepted) => $accepted
                    ->where('status', QuotationVersionStatus::Accepted)
                    ->whereNotNull('customer_accepted_at')
                    ->whereDoesntHave('quotation.trip.bookings', fn (Builder $booking) => $booking->billable()))
                ->orWhere(fn (Builder $change) => $change
                    ->where('status', QuotationVersionStatus::Sent)
                    ->whereNotNull('change_requested_at')
                    ->whereRaw('not exists (select 1 from quotation_versions newer where newer.quotation_id = quotation_versions.quotation_id and newer.version_number > quotation_versions.version_number)')));
    }

    public function totalSellPrice(): float
    {
        return (float) $this->lineItems->sum('sell_price');
    }

    public function totalCost(): ?float
    {
        if ($this->lineItems->every(fn ($item) => $item->cost === null)) {
            return null;
        }

        return (float) $this->lineItems->sum(fn ($item) => $item->cost ?? 0);
    }

    public function estimatedMargin(): ?float
    {
        $cost = $this->totalCost();

        return $cost === null ? null : $this->totalSellPrice() - $cost;
    }
}
