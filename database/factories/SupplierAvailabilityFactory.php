<?php

namespace Database\Factories;

use App\Enums\SupplierAvailabilityType;
use App\Models\Company;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierAvailability>
 */
class SupplierAvailabilityFactory extends Factory
{
    protected $model = SupplierAvailability::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('now', '+30 days');

        return [
            'company_id' => Company::factory(),
            'supplier_id' => Supplier::factory(),
            'type' => SupplierAvailabilityType::Available,
            'starts_on' => $start,
            'ends_on' => (clone $start)->modify('+3 days'),
            'source' => 'manual',
        ];
    }

    public function unavailable(): static
    {
        return $this->state(['type' => SupplierAvailabilityType::Unavailable, 'reason' => fake()->sentence(4)]);
    }
}
