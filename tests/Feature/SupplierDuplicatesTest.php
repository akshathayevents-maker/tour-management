<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A supplier is saved once, and a hotel can be added without leaving the enquiry form. */
class SupplierDuplicatesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $this->actingAs(User::factory()->create(['company_id' => $this->company->id])->assignRole('company_user'));
    }

    private function ibis(array $attributes = []): Supplier
    {
        return Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Ibis', 'type' => 'hotel', 'operating_location' => 'Kodaikanal', ...$attributes]);
    }

    public function test_the_same_hotel_in_the_same_place_cannot_be_added_twice(): void
    {
        $this->ibis();

        $this->post(route('suppliers.store'), ['name' => ' ibis ', 'type' => 'hotel', 'operating_location' => 'kodaikanal'])
            ->assertSessionHasErrors(['name' => 'You already have "Ibis" in Kodaikanal. Use that one, or add a word to tell them apart (like "Ibis Lake View").']);

        $this->assertSame(1, Supplier::count());
    }

    public function test_the_same_name_elsewhere_or_in_another_company_is_fine(): void
    {
        $this->ibis();
        Supplier::factory()->create(['company_id' => Company::factory()->create()->id, 'name' => 'Ibis Ooty', 'type' => 'hotel', 'operating_location' => 'Ooty']);

        $this->post(route('suppliers.store'), ['name' => 'Ibis', 'type' => 'hotel', 'operating_location' => 'Ooty'])->assertSessionHasNoErrors();
        $this->post(route('suppliers.store'), ['name' => 'Ibis', 'type' => 'transport', 'operating_location' => 'Kodaikanal'])->assertSessionHasNoErrors();
    }

    public function test_one_hotel_chain_can_be_saved_in_every_town(): void
    {
        foreach ([['Sterling', 'Kodaikanal'], ['Sterling', 'Ooty'], ['Sterling Kodaikanal', 'Kodaikanal'], ['Sterling Ooty', 'Ooty'], ['Sterling Kodaikanal', null], ['Sterling Ooty', null]] as [$name, $place]) {
            $this->post(route('suppliers.store'), ['name' => $name, 'type' => 'hotel', 'operating_location' => $place])->assertSessionHasNoErrors();
        }

        foreach ([['Sterling', 'Munnar'], ['Sterling Ooty', 'Ooty Lake']] as [$name, $place]) {
            $this->postJson(route('hotels.quick'), ['name' => $name, 'operating_location' => $place])->assertCreated();
        }

        $this->assertSame(8, Supplier::count());
    }

    public function test_another_companys_hotel_does_not_count_as_a_duplicate(): void
    {
        Supplier::factory()->create(['company_id' => Company::factory()->create()->id, 'name' => 'Ibis', 'type' => 'hotel', 'operating_location' => 'Kodaikanal']);

        $this->post(route('suppliers.store'), ['name' => 'Ibis', 'type' => 'hotel', 'operating_location' => 'Kodaikanal'])->assertSessionHasNoErrors();
    }

    public function test_editing_a_supplier_keeps_its_own_name_but_not_anothers(): void
    {
        $ibis = $this->ibis();
        $other = $this->ibis(['name' => 'Sterling']);

        $this->put(route('suppliers.update', $ibis), ['name' => 'Ibis', 'type' => 'hotel', 'operating_location' => 'Kodaikanal', 'phone' => '999'])->assertSessionHasNoErrors();
        $this->put(route('suppliers.update', $other), ['name' => 'IBIS', 'type' => 'hotel', 'operating_location' => 'Kodaikanal'])->assertSessionHasErrors('name');
    }

    public function test_a_hotel_is_added_from_the_form_and_handed_back(): void
    {
        $this->postJson(route('hotels.quick'), ['name' => 'Sterling Lake View', 'operating_location' => 'Kodaikanal', 'phone' => '98400 00000'])
            ->assertCreated()
            ->assertJson(['existing' => false, 'hotel' => ['name' => 'Sterling Lake View', 'location' => 'Kodaikanal', 'free' => true]]);

        $hotel = Supplier::sole();
        $this->assertSame([$this->company->id, 'hotel', '98400 00000'], [$hotel->company_id, $hotel->type->value, $hotel->phone]);
    }

    public function test_adding_a_hotel_that_is_already_saved_returns_the_saved_one(): void
    {
        $ibis = $this->ibis(['is_active' => false]);

        $this->postJson(route('hotels.quick'), ['name' => 'IBIS', 'operating_location' => ' kodaikanal '])
            ->assertOk()->assertJson(['existing' => true, 'hotel' => ['id' => $ibis->id]]);

        $this->assertSame(1, Supplier::count());
        $this->assertTrue($ibis->fresh()->is_active);
    }

    public function test_adding_a_hotel_needs_a_name(): void
    {
        $this->postJson(route('hotels.quick'), ['name' => '  '])->assertUnprocessable()->assertJsonValidationErrors(['name' => 'Type the hotel name.']);
    }

    public function test_hotel_type_is_asked_once_on_the_hotel_not_on_every_enquiry(): void
    {
        $this->get(route('suppliers.create', ['type' => 'hotel']))->assertOk()->assertSee('Hotel type')->assertSee('4 star');
        $this->get(route('enquiries.create'))->assertOk()->assertDontSee('name="hotel_category"', false);

        $this->post(route('suppliers.store'), ['name' => 'Carlton', 'type' => 'hotel', 'hotel_category' => '5 star', 'operating_location' => 'Kodaikanal'])->assertSessionHasNoErrors();
        $this->post(route('suppliers.store'), ['name' => 'Raja Cabs', 'type' => 'transport', 'hotel_category' => '5 star'])->assertSessionHasNoErrors();

        $this->assertSame('5 star', Supplier::firstWhere('name', 'Carlton')->hotel_category);
        $this->assertNull(Supplier::firstWhere('name', 'Raja Cabs')->hotel_category);

        $this->getJson(route('hotels.lookup', ['place' => 'Kodaikanal']))->assertJsonPath('items.0.category', '5 star');
    }

    public function test_the_quick_add_saves_the_hotel_type_and_fills_a_missing_one(): void
    {
        $this->postJson(route('hotels.quick'), ['name' => 'Sterling', 'operating_location' => 'Ooty', 'hotel_category' => 'Resort'])
            ->assertCreated()->assertJsonPath('hotel.category', 'Resort');

        $ibis = $this->ibis();
        $this->postJson(route('hotels.quick'), ['name' => 'Ibis', 'operating_location' => 'Kodaikanal', 'hotel_category' => '3 star'])->assertOk();
        $this->assertSame('3 star', $ibis->fresh()->hotel_category);
    }

    public function test_the_enquiry_form_adds_hotels_in_place_instead_of_leaving(): void
    {
        $this->get(route('enquiries.create'))->assertOk()
            ->assertSee('data-hotels-add', false)
            ->assertSee(route('hotels.quick'), false)
            ->assertDontSee('href="'.route('suppliers.create').'" target="_blank"', false);
    }
}
