<?php

namespace App\Models;

use App\Enums\SupplierAvailabilityType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'supplier_id', 'type', 'starts_on', 'ends_on', 'start_time', 'end_time',
    'reason', 'source', 'confirmed_at', 'created_by',
])]
class SupplierAvailability extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'type' => SupplierAvailabilityType::class,
            // Explicit Y-m-d format — a bare 'date' cast still persists a
            // full-precision datetime string, which silently breaks the
            // string-based <=/>= overlap comparisons used throughout the
            // conflict/availability queries.
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'confirmed_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "25 Dec 2026" or "25 Dec to 27 Dec 2026". */
    public function datesLabel(): string
    {
        return $this->starts_on->isSameDay($this->ends_on)
            ? $this->starts_on->format('j M Y')
            : $this->starts_on->format($this->starts_on->isSameYear($this->ends_on) ? 'j M' : 'j M Y').' to '.$this->ends_on->format('j M Y');
    }

    /** "25 Dec 2026 (Sold out)". */
    public function summary(): string
    {
        return $this->datesLabel().($this->reason ? " ({$this->reason})" : '');
    }

    /** Who heard it and when, so the next person can judge whether to call again. */
    public function notedLabel(): string
    {
        $when = $this->confirmed_at ?? $this->created_at;

        return 'Noted'.($this->createdBy ? " by {$this->createdBy->name}" : '').($when ? ' on '.$when->format('j M Y') : '');
    }

    /** Marked not available on any day between the two dates. */
    public function scopeNotAvailable(Builder $query, Carbon $start, Carbon $end): Builder
    {
        return $query->where('type', SupplierAvailabilityType::Unavailable)
            ->overlapping($start->toDateString(), $end->toDateString());
    }

    /** Any overlap counts, both ends included. Pass plain Y-m-d strings. */
    public function scopeOverlapping(Builder $query, $start, $end): Builder
    {
        return $query->where('starts_on', '<=', $end)->where('ends_on', '>=', $start);
    }
}
