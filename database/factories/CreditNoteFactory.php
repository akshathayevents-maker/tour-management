<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditNote>
 */
class CreditNoteFactory extends Factory
{
    protected $model = CreditNote::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'invoice_id' => Invoice::factory(),
            'credit_note_number' => 'CN-'.fake()->unique()->numerify('####'),
            'issued_at' => now()->toDateString(),
            'subtotal' => 1000,
            'total' => 1000,
        ];
    }
}
