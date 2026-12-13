<?php

namespace App\Models;

use App\Enums\IdDocumentType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person going on a trip. The lead traveller's name goes on vouchers. */
#[Fillable(['name', 'is_lead', 'date_of_birth', 'phone', 'nationality', 'id_type', 'id_number', 'id_expires_on', 'notes'])]
#[Hidden(['id_number'])]
class Traveller extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'is_lead' => 'boolean',
            'date_of_birth' => 'date',
            'id_type' => IdDocumentType::class,
            'id_number' => 'encrypted',
            'id_expires_on' => 'date',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** Airline age group on the day the trip starts, e.g. "Child, 7". */
    public function ageLabel(?\DateTimeInterface $on): ?string
    {
        if (! $this->date_of_birth) {
            return null;
        }

        $age = (int) $this->date_of_birth->diffInYears($on ?? now());

        return match (true) {
            $age < 2 => 'Infant',
            $age < 12 => "Child, {$age}",
            default => "Adult, {$age}",
        };
    }

    /** Enough to recognise the document without showing it. */
    public function maskedId(): ?string
    {
        return filled($this->id_number) ? '•••• '.mb_substr($this->id_number, -min(4, intdiv(mb_strlen($this->id_number), 2))) : null;
    }

    public function documentProblem(Trip $trip): ?string
    {
        if (! $this->id_expires_on) {
            return null;
        }

        $tripEnd = $trip->end_date ?? $trip->start_date ?? now();

        return match (true) {
            $this->id_expires_on->lt($tripEnd->copy()->startOfDay()) => $this->id_expires_on->isPast()
                ? "{$this->id_type?->label()} has expired" : "{$this->id_type?->label()} expires before the trip ends",
            $this->id_type === IdDocumentType::Passport && $this->id_expires_on->lt($tripEnd->copy()->addMonthsNoOverflow(6)->startOfDay()) => 'Passport has less than 6 months left after the trip. Many countries refuse entry.',
            default => null,
        };
    }
}
