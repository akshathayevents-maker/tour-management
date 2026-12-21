<?php

namespace Tests\Feature;

use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TripWorkspaceTest extends TestCase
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

    public function test_active_trips_count_excludes_completed_and_cancelled(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Planning]);
        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Ready]);
        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Completed]);
        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Cancelled]);

        $response = $this->actingAs($user)->get(route('trips.index'));

        $response->assertOk();
        $response->assertViewHas('activeTrips', 2);
        $response->assertViewHas('totalTrips', 4);
    }

    public function test_not_booked_count_skips_booked_and_cancelled_trips(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Ready]);
        $booked = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Ready]);
        Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $booked->id]);
        // A cancelled trip is not waiting to be booked.
        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Cancelled]);

        $response = $this->actingAs($user)->get(route('trips.index'));

        $response->assertOk();
        $response->assertViewHas('counts', fn ($counts) => $counts['not_booked'] === 1);
    }

    public function test_departing_soon_excludes_cancelled_trips(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Trip::factory()->create([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'status' => TripStatus::Ready, 'start_date' => now()->addDays(3),
        ]);
        Trip::factory()->create([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'status' => TripStatus::Cancelled, 'start_date' => now()->addDays(3),
        ]);

        $response = $this->actingAs($user)->get(route('trips.index'));

        $response->assertOk();
        $response->assertViewHas('counts', fn ($counts) => $counts['departing_soon'] === 1);
    }

    public function test_needs_attention_shows_money_still_owed(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Needs Plan Customer']);

        $trip = Trip::factory()->create([
            'company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Ladakh',
            'status' => TripStatus::Ready, 'start_date' => now()->addDays(2),
        ]);
        $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 9000]);

        $response = $this->actingAs($user)->get(route('trips.index'));

        $response->assertOk()
            ->assertSee('Needs your attention (1)')
            ->assertSee('Needs Plan Customer')
            ->assertSee('Ladakh')
            ->assertSee(['Collect', '0 of 9,000 paid']);
    }

    public function test_needs_attention_excludes_cancelled_trip_overdue_follow_up(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => TripStatus::Cancelled]);

        FollowUp::factory()->create([
            'company_id' => $company->id, 'followupable_type' => Trip::class, 'followupable_id' => $trip->id,
            'due_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->get(route('trips.index'));

        $response->assertOk()->assertSee('Nothing waiting on you');
    }

    public function test_not_booked_filter_hides_booked_trips(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'No Plan Destination', 'status' => TripStatus::Ready]);
        $readyWithPlan = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Has Plan Destination', 'status' => TripStatus::Ready]);
        Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $readyWithPlan->id]);

        $response = $this->actingAs($user)->get(route('trips.index', ['show' => 'not_booked']));

        $response->assertOk()->assertSee('No Plan Destination')->assertDontSee('Has Plan Destination');
    }

    public function test_search_matches_customer_phone_and_destination(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $target = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Vikram Nair', 'phone' => '9876501234']);
        $other = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Other Traveller']);
        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $target->id, 'destination' => 'Andaman']);
        Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $other->id, 'destination' => 'Goa']);

        $this->actingAs($user)->get(route('trips.index', ['q' => 'Vikram']))
            ->assertSee('Vikram Nair')->assertDontSee('Other Traveller');

        $this->actingAs($user)->get(route('trips.index', ['q' => '9876501234']))
            ->assertSee('Vikram Nair')->assertDontSee('Other Traveller');

        $this->actingAs($user)->get(route('trips.index', ['q' => 'Andaman']))
            ->assertSee('Vikram Nair')->assertDontSee('Other Traveller');
    }

    public function test_cross_company_trips_and_follow_ups_never_leak(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $userA = $this->companyUser($companyA);

        $customerB = Customer::factory()->create(['company_id' => $companyB->id, 'name' => 'Other Co Traveller']);
        $tripB = Trip::factory()->create(['company_id' => $companyB->id, 'customer_id' => $customerB->id, 'destination' => 'Secret Island']);
        FollowUp::factory()->create([
            'company_id' => $companyB->id, 'followupable_type' => Trip::class, 'followupable_id' => $tripB->id,
            'due_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($userA)->get(route('trips.index'));

        $response->assertOk();
        $response->assertDontSee('Other Co Traveller')->assertDontSee('Secret Island');
        $response->assertViewHas('overdueFollowUpCount', 0);
        $response->assertViewHas('totalTrips', 0);
    }

    public function test_index_query_count_does_not_scale_with_trip_count(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Trip::factory()->count(3)->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        \DB::enableQueryLog();
        $this->actingAs($user)->get(route('trips.index'))->assertOk();
        $small = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        \DB::flushQueryLog();

        Trip::factory()->count(17)->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        \DB::enableQueryLog();
        $this->actingAs($user)->get(route('trips.index'))->assertOk();
        $large = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertLessThanOrEqual(5, abs($large - $small));
    }

    public function test_the_old_bookings_list_opens_trips_with_the_same_filter(): void
    {
        $this->actingAs($this->companyUser(Company::factory()->create()));

        $this->get(route('bookings.index'))->assertRedirect(route('trips.index'));
        $this->get(route('bookings.index', ['balance' => 'outstanding', 'q' => 'Goa']))->assertRedirect(route('trips.index', ['q' => 'Goa', 'show' => 'owes']));
        $this->get(route('bookings.index', ['services' => 'waiting']))->assertRedirect(route('trips.index', ['show' => 'to_confirm']));
        $this->get(route('trips.index', ['show' => ['owes']]))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('href="'.route('bookings.index').'"', false);
    }
}
