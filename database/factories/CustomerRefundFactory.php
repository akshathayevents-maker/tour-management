<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Company;
use App\Models\CustomerRefund;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerRefund>
 */
class CustomerRefundFactory extends Factory
{
    protected $model = CustomerRefund::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'booking_id' => Booking::factory(),
            'amount' => fake()->randomFloat(2, 100, 2000),
            'method' => PaymentMethod::Cash,
            'refunded_at' => now()->toDateString(),
        ];
    }
}
