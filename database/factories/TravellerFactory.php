<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Traveller;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Traveller>
 */
class TravellerFactory extends Factory
{
    protected $model = Traveller::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'trip_id' => Trip::factory(),
            'name' => fake()->name(),
        ];
    }
}
