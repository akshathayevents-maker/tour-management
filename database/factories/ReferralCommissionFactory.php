<?php

namespace Database\Factories;

use App\Enums\CommissionStatus;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Enquiry;
use App\Models\ReferralCommission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReferralCommission>
 */
class ReferralCommissionFactory extends Factory
{
    protected $model = ReferralCommission::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'enquiry_id' => Enquiry::factory(),
            'contact_id' => Contact::factory(),
            'amount' => 1000,
            'status' => CommissionStatus::Owed,
        ];
    }
}
