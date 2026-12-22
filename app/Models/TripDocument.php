<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A file kept with a trip. Stored on the private disk and only served to the trip's own company. */
#[Fillable(['kind', 'label', 'original_name', 'path', 'mime', 'size'])]
class TripDocument extends Model
{
    use BelongsToCompany, HasFactory;

    public const DISK = 'local';

    public const KINDS = [
        'id_proof' => 'ID proof',
        'ticket' => 'Ticket',
        'hotel' => 'Hotel confirmation',
        'visa' => 'Visa or permit',
        'other' => 'Other',
    ];

    /** File types a phone camera or a booking site gives, and nothing a browser would run. */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];

    public const MAX_KB = 10240;

    public const MAX_PER_TRIP = 60;

    protected static function booted(): void
    {
        static::creating(function (TripDocument $document) {
            if (blank($document->uploaded_by) && auth()->check()) {
                $document->uploaded_by = auth()->id();
            }
        });

        // The file goes with its record, so nothing is left behind on the disk.
        static::deleted(function (TripDocument $document) {
            Storage::disk(self::DISK)->delete($document->path);
        });
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? 'Other';
    }

    public function title(): string
    {
        return $this->label ?: $this->kindLabel();
    }

    /** Pictures and PDFs open in the browser; anything else downloads. */
    public function opensInBrowser(): bool
    {
        return in_array($this->mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576
            ? number_format($this->size / 1048576, 1).' MB'
            : max(1, (int) round($this->size / 1024)).' KB';
    }
}
