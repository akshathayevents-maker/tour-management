<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record one staff member looks after. New records keep the owner of the
 * step before them (lead, enquiry, trip, booking); without one, whoever
 * creates the record looks after it. Setting owner_id, even to null, wins.
 */
trait HasOwner
{
    protected static function bootHasOwner(): void
    {
        static::creating(function (Model $model) {
            if (array_key_exists('owner_id', $model->getAttributes())) {
                return;
            }

            // Work never lands on someone who can no longer sign in.
            $inherited = $model->ownerSource()?->owner;
            $user = auth()->user();

            $model->owner_id = match (true) {
                $inherited?->is_active => $inherited->id,
                $user?->company_id !== null && $user->company_id === $model->company_id => $user->id,
                default => null,
            };
        });
    }

    /** The earlier record this one came from, if any. */
    public function ownerSource(): ?Model
    {
        return null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @param string|int|null $owner a user id, a user's key, "me", "none", or empty for everyone */
    public function scopeOwnedBy(Builder $query, string|int|null $owner): Builder
    {
        $column = $query->qualifyColumn('owner_id');

        return match (true) {
            blank($owner) => $query,
            $owner === 'me' => $query->where($column, auth()->id()),
            $owner === 'none' => $query->whereNull($column),
            is_int($owner) => $query->where($column, $owner),
            default => $query->where($column, User::idFromKey($owner) ?? 0),
        };
    }
}
