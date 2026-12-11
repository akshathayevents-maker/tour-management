<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoneyWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function companyUser(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    public function test_net_position_is_customer_total_minus_supplier_total(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 10000]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 4000]);

        $response = $this->actingAs($user)->get(route('money'));

        $response->assertOk();
        $response->assertViewHas('customerTotal', 6000.0);
        $response->assertViewHas('supplierTotal', 0.0);
        // Net position = 6000 - 0 = +6000, rendered without decimals.
        $response->assertSee('+6,000');
    }

    public function test_collected_today_only_counts_todays_non_voided_payments(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 20000]);

        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 3000, 'paid_at' => now()->toDateString()]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 1000, 'paid_at' => now()->subDays(5)->toDateString()]);
        CustomerPayment::factory()->create([
            'company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 500, 'paid_at' => now()->toDateString(),
            'voided_at' => now(), 'voided_reason' => 'Duplicate',
        ]);

        $response = $this->actingAs($user)->get(route('money'));

        $response->assertOk();
        $response->assertViewHas('collectedToday', 3000.0);
    }

    public function test_collected_this_month_sums_across_the_calendar_month(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 20000]);

        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 2000, 'paid_at' => now()->startOfMonth()->toDateString()]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 1500, 'paid_at' => now()->toDateString()]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 999, 'paid_at' => now()->subMonthNoOverflow()->toDateString()]);

        $response = $this->actingAs($user)->get(route('money'));

        $response->assertOk();
        $response->assertViewHas('collectedThisMonth', 3500.0);
    }

    public function test_cross_company_payments_never_leak_into_collected_totals(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $userA = $this->companyUser($companyA);

        $customerB = Customer::factory()->create(['company_id' => $companyB->id]);
        $tripB = Trip::factory()->create(['company_id' => $companyB->id, 'customer_id' => $customerB->id]);
        $bookingB = Booking::factory()->create(['company_id' => $companyB->id, 'customer_id' => $customerB->id, 'trip_id' => $tripB->id]);
        BookingItem::factory()->create(['company_id' => $companyB->id, 'booking_id' => $bookingB->id, 'sell_price' => 5000]);
        CustomerPayment::factory()->create(['company_id' => $companyB->id, 'booking_id' => $bookingB->id, 'amount' => 5000, 'paid_at' => now()->toDateString()]);

        $response = $this->actingAs($userA)->get(route('money'));

        $response->assertOk();
        $response->assertViewHas('collectedToday', 0.0);
        $response->assertViewHas('collectedThisMonth', 0.0);
        $response->assertViewHas('customerTotal', 0.0);
    }

    public function test_negative_net_position_shows_negative_indicator(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $supplier = \App\Models\Supplier::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create([
            'company_id' => $company->id, 'booking_id' => $booking->id, 'supplier_id' => $supplier->id,
            'sell_price' => 1000, 'cost' => 9000,
        ]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 1000]);

        $response = $this->actingAs($user)->get(route('money'));

        $response->assertOk();
        // customerTotal = 0 (paid in full), supplierTotal = 9000 -> net = -9000.
        $response->assertSee('You owe more than is owed to you');
    }
}
