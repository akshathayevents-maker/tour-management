<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The create pages and the shortcuts they offer. */
class CreateFormsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $otherCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-12 12:00:00');

        $this->company = Company::factory()->create();
        $this->otherCompany = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::factory()->create(['company_id' => $this->company->id, ...$attributes]);
    }

    private function trip(array $attributes = []): Trip
    {
        return Trip::factory()->create([
            'company_id' => $this->company->id,
            'customer_id' => $attributes['customer_id'] ?? $this->customer()->id,
            'status' => 'planning',
            ...$attributes,
        ]);
    }

    public function test_every_create_page_renders_with_and_without_records(): void
    {
        $pages = ['leads', 'customers', 'enquiries', 'trips', 'bookings', 'suppliers'];

        foreach ($pages as $page) {
            $this->get(route("{$page}.create"))->assertOk();
        }

        $this->trip();

        foreach ($pages as $page) {
            $this->get(route("{$page}.create"))->assertOk();
        }
    }

    public function test_an_enquiry_can_be_saved_with_a_new_customer(): void
    {
        $this->post(route('enquiries.store'), [
            'new_customer_name' => 'Asha Nair',
            'new_customer_phone' => '9845012345',
            'destination' => 'Goa',
        ])->assertSessionHasNoErrors();

        $enquiry = Enquiry::firstOrFail();
        $this->assertSame('Asha Nair', $enquiry->customer->name);
        $this->assertSame($this->company->id, $enquiry->customer->company_id);
    }

    public function test_a_new_customer_needs_both_name_and_phone_and_nothing_is_half_saved(): void
    {
        $this->post(route('trips.store'), ['destination' => 'Goa'])->assertSessionHasErrors('customer_id');
        $this->post(route('trips.store'), ['destination' => 'Goa', 'new_customer_name' => 'Asha'])->assertSessionHasErrors('new_customer_phone');
        $this->post(route('trips.store'), ['new_customer_name' => 'Asha', 'new_customer_phone' => '98450'])->assertSessionHasErrors('destination');

        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Trip::count());
    }

    public function test_a_chosen_customer_wins_over_leftover_new_customer_text(): void
    {
        $customer = $this->customer();

        $this->post(route('trips.store'), [
            'customer_id' => $customer->id, 'new_customer_name' => 'Leftover', 'destination' => 'Goa',
        ])->assertSessionHasNoErrors();

        $this->assertSame($customer->id, Trip::firstOrFail()->customer_id);
        $this->assertSame(1, Customer::count());
    }

    public function test_a_failed_save_keeps_the_customer_that_was_chosen(): void
    {
        $opened = $this->customer(['name' => 'Opened For']);
        $chosen = $this->customer(['name' => 'Chosen Instead']);
        $page = route('trips.create', ['customer_id' => $opened->getRouteKey()]);

        $this->from($page)->followingRedirects()
            ->post(route('trips.store'), ['customer_id' => $chosen->id])
            ->assertOk()
            ->assertSee('name="customer_id" value="'.$chosen->id.'"', false);
    }

    public function test_a_lead_can_be_saved_with_a_reminder(): void
    {
        $lead = ['name' => 'Asha', 'phone' => '9845012345', 'source' => 'whatsapp'];

        $this->post(route('leads.store'), [...$lead, 'follow_up_on' => '2026-12-12'])->assertSessionHasErrors('follow_up_on');
        $this->assertSame(0, Lead::count());

        $this->post(route('leads.store'), [...$lead, 'follow_up_on' => '2026-12-15'])->assertSessionHasNoErrors();

        $followUp = FollowUp::firstOrFail();
        $this->assertTrue($followUp->followupable->is(Lead::firstOrFail()));
        $this->assertSame('2026-12-15 10:00', $followUp->due_at->format('Y-m-d H:i'));
    }

    public function test_save_and_add_another_returns_to_an_empty_form(): void
    {
        $this->post(route('leads.store', ['then' => 'another']), ['name' => 'Asha', 'phone' => '98450', 'source' => 'referral'])
            ->assertRedirect(route('leads.create', ['source' => 'referral']));
        $this->post(route('customers.store', ['then' => 'another']), ['name' => 'Asha', 'phone' => '98450'])
            ->assertRedirect(route('customers.create'));
        $this->post(route('suppliers.store', ['then' => 'another']), ['name' => 'Blue Cabs', 'type' => 'transport', 'operating_location' => 'Goa'])
            ->assertRedirect(route('suppliers.create', ['type' => 'transport', 'operating_location' => 'Goa']));
    }

    public function test_a_booking_can_create_its_trip_and_customer(): void
    {
        $this->post(route('bookings.store'), [
            'trip_mode' => 'new', 'new_customer_name' => 'Asha', 'new_customer_phone' => '98450',
            'destination' => 'Kyoto', 'start_date' => '2027-02-10', 'end_date' => '2027-02-15', 'travellers_count' => 2,
        ])->assertSessionHasNoErrors();

        $booking = Booking::firstOrFail();
        $this->assertSame('Kyoto', $booking->trip->destination);
        $this->assertSame('Asha', $booking->customer->name);
        $this->assertSame($booking->customer_id, $booking->trip->customer_id);
        $this->assertGreaterThan(0, $booking->checklistItems()->count());
    }

    public function test_a_booking_rejects_a_trip_of_another_customer(): void
    {
        $this->post(route('bookings.store'), ['customer_id' => $this->customer()->id, 'trip_id' => $this->trip()->id])
            ->assertSessionHasErrors('trip_id');

        $this->assertSame(0, Booking::count());
    }

    public function test_the_only_waiting_trip_of_a_customer_is_chosen_for_them(): void
    {
        $trip = $this->trip();

        $this->get(route('bookings.create', ['customer_id' => $trip->customer->getRouteKey()]))
            ->assertOk()
            ->assertViewHas('trip', fn ($chosen) => $chosen?->is($trip));
    }

    public function test_customer_search_is_capped_counts_everything_and_stays_in_the_company(): void
    {
        Customer::factory()->count(12)->create(['company_id' => $this->company->id, 'name' => 'Ravi Kumar']);
        Customer::factory()->create(['company_id' => $this->otherCompany->id, 'name' => 'Ravi Elsewhere']);
        $this->customer(['name' => 'Meera', 'phone' => '+91 98450-12345']);

        $this->getJson(route('customers.lookup', ['q' => 'ravi']))
            ->assertOk()->assertJsonPath('total', 12)->assertJsonCount(8, 'items')->assertJsonMissing(['title' => 'Ravi Elsewhere']);
        $this->getJson(route('customers.lookup', ['q' => '9845012']))->assertJsonPath('items.0.title', 'Meera');
    }

    public function test_trip_search_offers_unbooked_trips_first_and_labels_booked_ones(): void
    {
        $booked = $this->trip(['destination' => 'Goa booked']);
        $cancelled = $this->trip(['destination' => 'Goa rebook']);
        Booking::factory()->create(['company_id' => $this->company->id, 'trip_id' => $booked->id, 'customer_id' => $booked->customer_id]);
        Booking::factory()->create(['company_id' => $this->company->id, 'trip_id' => $cancelled->id, 'customer_id' => $cancelled->customer_id, 'status' => BookingStatus::Cancelled]);
        Trip::factory()->create([
            'company_id' => $this->otherCompany->id, 'destination' => 'Goa elsewhere',
            'customer_id' => Customer::factory()->create(['company_id' => $this->otherCompany->id])->id,
        ]);

        $this->getJson(route('trips.lookup'))->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $cancelled->id);
        $this->getJson(route('trips.lookup', ['q' => 'goa']))
            ->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.booked', null)
            ->assertJsonPath('items.1.id', $booked->id)
            ->assertJsonPath('items.1.booked.url', route('bookings.show', Booking::where('trip_id', $booked->id)->first()));
    }

    public function test_duplicate_hints_match_phone_formats_within_the_company_only(): void
    {
        $this->customer(['name' => 'Meera', 'phone' => '+91 98450-12345']);
        Customer::factory()->create(['company_id' => $this->otherCompany->id, 'name' => 'Stranger', 'phone' => '9845012345']);
        Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Blue Cabs']);

        $this->getJson(route('duplicates.lookup', ['kind' => 'lead', 'phone' => '98450 12345']))
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.name', 'Meera');
        $this->getJson(route('duplicates.lookup', ['kind' => 'lead', 'phone' => '98450']))->assertJsonCount(0, 'items');
        $this->getJson(route('duplicates.lookup', ['kind' => 'supplier', 'name' => 'blue cabs']))->assertJsonPath('items.0.name', 'Blue Cabs');
    }
}
