<?php

namespace Tests\Feature;

use App\Enums\TransportNeed;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hotels, group, rooms and rides on an enquiry. */
class EnquiryTravelWishesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-12 12:00:00');

        $this->company = Company::factory()->create();
        $this->customer = Customer::factory()->create(['company_id' => $this->company->id]);
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);
    }

    private function hotel(string $name, ?string $place = 'Ooty', array $attributes = []): Supplier
    {
        return Supplier::factory()->create([
            'company_id' => $this->company->id, 'type' => 'hotel', 'name' => $name,
            'operating_location' => $place, 'is_active' => true, ...$attributes,
        ]);
    }

    private function lookup(array $query): array
    {
        return $this->getJson(route('hotels.lookup', $query))->assertOk()->json();
    }

    private function names(array $query): array
    {
        return array_column($this->lookup($query)['items'], 'name');
    }

    private function enquiry(array $attributes = []): Enquiry
    {
        return Enquiry::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, ...$attributes]);
    }

    public function test_hotels_follow_the_destination(): void
    {
        $this->hotel('Hill View');
        $this->hotel('Lake House', 'Kodaikanal');
        $this->hotel('No Place', null);
        $this->hotel('Closed Inn', 'Ooty', ['is_active' => false]);
        $this->hotel('Ooty Cabs', 'Ooty', ['type' => 'transport']);
        $this->hotel('Rival Hotel', 'Ooty', ['company_id' => Company::factory()->create()->id]);

        $this->assertSame(['Hill View'], $this->names(['place' => 'ooty']));
        $this->assertSame(['Hill View', 'Lake House'], $this->names(['place' => 'OOTY and Kodaikanal']));
        $this->assertSame([], $this->names(['place' => 'Goa']));
        $this->assertSame([], $this->names([]));
    }

    public function test_searching_finds_hotels_anywhere(): void
    {
        $this->hotel('Lake House', 'Kodaikanal');

        $this->assertSame(['Lake House'], $this->names(['place' => 'Ooty', 'q' => 'lake']));
    }

    public function test_a_sold_out_hotel_is_still_offered_with_a_note(): void
    {
        $soldOut = $this->hotel('A Sold Out');
        $this->hotel('B Free');
        SupplierAvailability::factory()->unavailable()->create([
            'company_id' => $this->company->id, 'supplier_id' => $soldOut->id,
            'starts_on' => '2026-12-18', 'ends_on' => '2026-12-18', 'reason' => 'Sold out',
        ]);

        $items = $this->lookup(['place' => 'Ooty', 'from' => '2026-12-17', 'to' => '2026-12-19'])['items'];

        $this->assertSame(['B Free', 'A Sold Out'], array_column($items, 'name'));
        $this->assertStringContainsString('Sold out', $items[1]['note']);
        $this->assertSame([null, null], array_column($this->lookup(['place' => 'Ooty', 'from' => '2026-12-25'])['items'], 'note'));
    }

    public function test_a_long_hotel_list_is_capped_but_tells_the_real_total(): void
    {
        foreach (range(1, 15) as $number) {
            $this->hotel("Hotel {$number}");
        }

        $found = $this->lookup(['place' => 'Ooty']);

        $this->assertCount(12, $found['items']);
        $this->assertSame(15, $found['total']);
    }

    public function test_all_of_it_is_optional(): void
    {
        $this->post(route('enquiries.store'), ['customer_id' => $this->customer->id, 'destination' => 'Ooty'])
            ->assertSessionHasNoErrors();

        $enquiry = Enquiry::sole();
        $this->assertFalse($enquiry->is_group);
        $this->assertNull($enquiry->rooms);
        $this->assertNull($enquiry->transport_needs);
        $this->get(route('enquiries.show', $enquiry))->assertOk();
    }

    public function test_a_group_with_rooms_hotels_and_rides_is_saved_and_shown(): void
    {
        $hotel = $this->hotel('Hill View');

        $this->post(route('enquiries.store'), [
            'customer_id' => $this->customer->id, 'destination' => 'Ooty', 'is_group' => '1', 'adults' => 120,
            'rooms' => 60, 'hotel_ids' => ['', $hotel->id], 'transport_required' => '1',
            'transport_needs' => ['', 'airport_pickup', 'airport_drop'],
        ])->assertSessionHasNoErrors();

        $enquiry = Enquiry::sole();
        $this->assertTrue($enquiry->is_group);
        $this->assertSame(60, $enquiry->rooms);
        $this->assertSame([$hotel->id], $enquiry->hotels->modelKeys());
        $this->assertEquals([TransportNeed::AirportPickup, TransportNeed::AirportDrop], $enquiry->transport_needs->all());

        $this->get(route('enquiries.show', $enquiry))->assertOk()
            ->assertSee('Hill View')->assertSee(TransportNeed::AirportPickup->label())->assertSee('60');
        $this->get(route('enquiries.index'))->assertOk()->assertSee('Hill View');
        $this->get(route('enquiries.edit', $enquiry))->assertOk()->assertSee('Hill View');
    }

    public function test_choices_can_be_cleared_again(): void
    {
        $enquiry = $this->enquiry(['is_group' => true, 'rooms' => 5, 'transport_required' => true, 'transport_needs' => ['airport_pickup']]);
        $enquiry->hotels()->attach($this->hotel('Hill View'));
        $base = ['destination' => 'Ooty', 'status' => $enquiry->status->value];

        // A form that did not ask about hotels leaves them alone.
        $this->put(route('enquiries.update', $enquiry), $base)->assertSessionHasNoErrors();
        $this->assertCount(1, $enquiry->fresh()->hotels);

        $this->put(route('enquiries.update', $enquiry), [
            ...$base, 'is_group' => '', 'rooms' => '', 'hotel_ids' => [''],
            'transport_required' => '0', 'transport_needs' => ['airport_pickup'],
        ])->assertSessionHasNoErrors();

        $enquiry->refresh();
        $this->assertFalse($enquiry->is_group);
        $this->assertNull($enquiry->rooms);
        $this->assertNull($enquiry->transport_needs);
        $this->assertCount(0, $enquiry->hotels);
    }

    public function test_only_the_companys_own_hotels_and_known_rides_are_accepted(): void
    {
        $rival = $this->hotel('Rival Hotel', 'Ooty', ['company_id' => Company::factory()->create()->id]);
        $cabs = $this->hotel('Ooty Cabs', 'Ooty', ['type' => 'transport']);

        $this->post(route('enquiries.store'), [
            'customer_id' => $this->customer->id, 'destination' => 'Ooty', 'rooms' => 0,
            'hotel_ids' => [$rival->id, $cabs->id], 'transport_required' => '1', 'transport_needs' => ['helicopter'],
        ])->assertSessionHasErrors(['hotel_ids.0', 'hotel_ids.1', 'rooms', 'transport_needs.0']);

        $this->assertSame(0, Enquiry::count());
    }

    public function test_ticked_hotels_survive_a_failed_save(): void
    {
        $hotel = $this->hotel('Hill View');

        $this->from(route('enquiries.create'))->followingRedirects()
            ->post(route('enquiries.store'), ['customer_id' => $this->customer->id, 'destination' => '', 'hotel_ids' => ['', $hotel->id]])
            ->assertOk()->assertSee('Hill View');
    }
}
