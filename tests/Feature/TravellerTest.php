<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Traveller;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The people on a trip and their documents. */
class TravellerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $this->customer = Customer::factory()->create(['company_id' => $this->company->id, 'name' => 'Meera Nair']);
        $this->actingAs($this->staff($this->company));
    }

    private function staff(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    private function trip(array $attributes = []): Trip
    {
        return Trip::factory()->create([
            'company_id' => $this->company->id, 'customer_id' => $this->customer->id,
            'start_date' => '2027-03-10', 'end_date' => '2027-03-15', 'travellers_count' => 3, ...$attributes,
        ]);
    }

    private function traveller(Trip $trip, array $attributes = []): Traveller
    {
        return Traveller::factory()->create(['company_id' => $trip->company_id, 'trip_id' => $trip->id, ...$attributes]);
    }

    public function test_names_are_added_one_per_line_and_the_first_is_lead(): void
    {
        $trip = $this->trip();

        $this->post(route('travellers.store', $trip), ['names' => "Meera Nair\r\n\r\n  Arun Nair \n"])->assertSessionHasNoErrors();

        $this->assertSame([['Meera Nair', true], ['Arun Nair', false]], $trip->travellers->map(fn ($t) => [$t->name, $t->is_lead])->all());
        $this->get(route('trips.show', $trip))->assertOk()->assertSee(['2 of 3 names added', 'Arun Nair']);

        $this->post(route('travellers.store', $trip), ['names' => " \n "])->assertSessionHasErrors('names');
    }

    public function test_details_are_saved_and_the_document_number_is_encrypted_and_masked(): void
    {
        $trip = $this->trip();
        $person = $this->traveller($trip, ['name' => 'Arun Nair']);

        $this->patch(route('travellers.update', $person), [
            'name' => 'Arun Nair', 'date_of_birth' => '2019-06-01', 'id_type' => 'passport', 'id_number' => 'Z1234567', 'id_expires_on' => '2031-01-01',
        ])->assertSessionHasNoErrors();

        $person->refresh();
        $this->assertSame(['Z1234567', '•••• 4567', 'Child, 7'], [$person->id_number, $person->maskedId(), $person->ageLabel($trip->start_date)]);
        $this->assertStringNotContainsString('Z1234567', DB::table('travellers')->value('id_number'));
        $this->assertStringNotContainsString('Z1234567', $person->toJson());
        $this->assertDatabaseMissing('activity_log', ['description' => 'Z1234567']);
        $this->get(route('trips.show', $trip))->assertOk()->assertSee('Passport •••• 4567');
    }

    public function test_a_failed_save_keeps_the_document_number_out_of_the_session(): void
    {
        $person = $this->traveller($this->trip());

        $this->patch(route('travellers.update', $person), ['name' => '', 'id_number' => 'Z1234567', 'traveller_form' => $person->id])
            ->assertSessionHasErrors(['name', 'id_type']);

        $this->assertArrayNotHasKey('id_number', session()->getOldInput());
        $this->assertSame((string) $person->id, (string) session()->getOldInput('traveller_form'));
    }

    public function test_documents_that_run_out_are_flagged(): void
    {
        $trip = $this->trip();
        $problem = fn (string $type, string $date) => $this->traveller($trip, ['id_type' => $type, 'id_expires_on' => $date])->documentProblem($trip);

        $this->assertSame('Passport expires before the trip ends', $problem('passport', '2027-03-14'));
        $this->assertStringContainsString('less than 6 months', $problem('passport', '2027-09-14'));
        $this->assertNull($problem('passport', '2027-09-15'));
        $this->assertNull($problem('driving_licence', '2027-04-01'));
    }

    public function test_someone_always_leads_the_trip(): void
    {
        $trip = $this->trip();
        $this->post(route('travellers.store', $trip), ['names' => "One\nTwo\nThree"]);
        [$one, $two, $three] = $trip->travellers()->get()->all();

        $this->patch(route('travellers.update', $three), ['name' => 'Three', 'is_lead' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Three'], $trip->travellers()->where('is_lead', true)->pluck('name')->all());

        $this->delete(route('travellers.destroy', $three))->assertRedirect();
        $this->assertSame(['One'], $trip->travellers()->where('is_lead', true)->pluck('name')->all());
        $this->assertSame(2, $trip->travellers()->count());
    }

    public function test_someone_who_travelled_before_is_added_with_their_details(): void
    {
        $this->traveller($this->trip(), ['name' => 'Arun Nair', 'id_type' => 'passport', 'id_number' => 'Z1234567']);
        $known = $this->traveller($this->trip(), ['name' => 'arun nair', 'id_type' => 'passport', 'id_number' => 'Z7654321']);
        $trip = $this->trip();

        $page = $this->get(route('trips.show', $trip))->assertOk()->assertSee('+ arun nair');
        $this->assertSame(1, substr_count(strtolower($page->getContent()), '+ arun nair'));

        $this->post(route('travellers.copy', $trip), ['copy_from' => $known->id])->assertSessionHasNoErrors();
        $this->assertSame('Z7654321', $trip->travellers()->first()->id_number);
        $this->get(route('trips.show', $trip))->assertDontSee('Travelled with this customer before');
    }

    public function test_people_of_another_customer_cannot_be_copied(): void
    {
        $other = Customer::factory()->create(['company_id' => $this->company->id]);
        $stranger = $this->traveller($this->trip(['customer_id' => $other->id]));

        $this->post(route('travellers.copy', $this->trip()), ['copy_from' => $stranger->id])->assertNotFound();
    }

    public function test_the_booking_page_lists_the_same_travellers(): void
    {
        $trip = $this->trip();
        $this->traveller($trip, ['name' => 'Arun Nair']);
        $booking = Booking::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'trip_id' => $trip->id]);

        $this->followingRedirects()->get(route('bookings.show', $booking))->assertOk()->assertSee(['Arun Nair', 'Add traveller names (1 of 3)']);
    }

    public function test_another_company_cannot_reach_travellers(): void
    {
        $trip = $this->trip();
        $person = $this->traveller($trip);
        $this->actingAs($this->staff(Company::factory()->create()));

        $this->post(route('travellers.store', $trip), ['names' => 'X'])->assertNotFound();
        $this->patch(route('travellers.update', $person), ['name' => 'X'])->assertNotFound();
        $this->delete(route('travellers.destroy', $person))->assertNotFound();
    }
}
