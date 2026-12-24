<?php

namespace App\Models;

use App\Enums\InteractionKind;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['contact_id', 'kind', 'happened_at', 'summary', 'enquiry_id'])]
class ContactInteraction extends Model
{
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => InteractionKind::class,
            'happened_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ContactInteraction $interaction) {
            if (blank($interaction->created_by) && auth()->check()) {
                $interaction->created_by = auth()->id();
            }
        });
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
