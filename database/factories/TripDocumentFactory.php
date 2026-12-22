<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Trip;
use App\Models\TripDocument;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TripDocument>
 */
class TripDocumentFactory extends Factory
{
    protected $model = TripDocument::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'trip_id' => Trip::factory(),
            'kind' => 'ticket',
            'original_name' => 'ticket.pdf',
            'path' => 'trip-documents/test/'.Str::random(20).'.pdf',
            'mime' => 'application/pdf',
            'size' => 2048,
        ];
    }
}
