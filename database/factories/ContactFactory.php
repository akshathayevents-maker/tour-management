<?php

namespace Database\Factories;

use App\Enums\ContactCategory;
use App\Models\Company;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->name(),
            'category' => ContactCategory::ReferralPartner,
            'phone' => fake()->numerify('9#########'),
            'is_active' => true,
        ];
    }
}
