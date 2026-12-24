<?php

namespace Database\Factories;

use App\Enums\InteractionKind;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactInteraction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactInteraction>
 */
class ContactInteractionFactory extends Factory
{
    protected $model = ContactInteraction::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'contact_id' => Contact::factory(),
            'kind' => InteractionKind::Call,
            'happened_at' => now()->subDay(),
            'summary' => fake()->sentence(),
        ];
    }
}
