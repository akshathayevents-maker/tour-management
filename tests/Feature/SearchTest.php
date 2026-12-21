<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** The search box at the top of every page. */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    private array $own;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->own = ['company_id' => Company::factory()->create()->id];
        $this->actingAs($this->staff($this->own['company_id']));
    }

    private function staff(int $companyId): User
    {
        $user = User::factory()->create(['company_id' => $companyId]);
        $user->assignRole('company_user');

        return $user;
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::factory()->create([...$this->own, 'name' => 'Meera Nair', 'phone' => '9845012345', 'whatsapp' => null, 'email' => null, ...$attributes]);
    }

    private function trip(Customer $customer, string $destination = 'Munnar'): Trip
    {
        return Trip::factory()->create([...$this->own, 'customer_id' => $customer->id, 'destination' => $destination]);
    }

    private function booking(Trip $trip): Booking
    {
        return Booking::factory()->create([...$this->own, 'trip_id' => $trip->id, 'customer_id' => $trip->customer_id]);
    }

    /** @return Collection<string, array> Groups found, by kind. */
    private function find(string $text): Collection
    {
        return $this->get(route('search', ['q' => $text, 'box' => 1]))->assertOk()->viewData('groups');
    }

    public function test_one_phone_number_finds_the_person_and_their_work(): void
    {
        $customer = $this->customer();
        $this->booking($this->trip($customer));
        Enquiry::factory()->create([...$this->own, 'customer_id' => $customer->id, 'destination' => 'Goa']);
        $this->trip($this->customer(['name' => 'Someone Else', 'phone' => '9000000000']));

        foreach (['9845012345', '98450 12345', '+91 98450-12345', '09845012345', '012345'] as $typed) {
            $this->assertEquals(['customer', 'booking', 'trip', 'enquiry'], collect(['customer', 'booking', 'trip', 'enquiry', 'lead', 'supplier'])
                ->filter(fn ($kind) => $this->find($typed)->has($kind))->values()->all(), $typed);
            $this->assertSame(1, $this->find($typed)['customer']['total'], $typed);
        }
    }

    public function test_words_may_mix_the_name_and_the_place(): void
    {
        $customer = $this->customer();
        $munnar = $this->trip($customer);
        $this->trip($customer, 'Goa');

        $found = $this->find('meera MUNNAR');

        $this->assertSame(['trip'], $found->keys()->all());
        $this->assertSame(route('trips.show', $munnar), $found['trip']['rows']->sole()['url']);
    }

    public function test_a_number_opens_the_booking_or_trip_with_it(): void
    {
        $trip = $this->trip($this->customer(['phone' => '9000000000']));
        $this->trip($this->customer(['phone' => '9000000000']));
        $booking = $this->booking($trip);

        foreach (["booking {$booking->number}", "Booking #{$booking->number}"] as $typed) {
            $this->get(route('search', ['q' => $typed]))->assertRedirect(route('bookings.show', $booking));
        }
        $this->get(route('search', ['q' => "trip {$trip->number}"]))->assertRedirect(route('trips.show', $trip));
        $this->assertSame('booking', $this->find((string) $booking->id)->keys()->first());
        $this->assertSame('booking', $this->find("#{$booking->id}")->keys()->first());
    }

    public function test_leads_suppliers_and_confirmation_numbers_are_found(): void
    {
        Lead::factory()->create([...$this->own, 'name' => 'Ravi Lead', 'converted_at' => null]);
        Lead::factory()->create([...$this->own, 'name' => 'Ravi Converted', 'converted_at' => now()]);
        Supplier::factory()->create([...$this->own, 'name' => 'Ravi Cabs', 'is_active' => false]);
        $booking = $this->booking($this->trip($this->customer()));
        BookingItem::factory()->create([...$this->own, 'booking_id' => $booking->id, 'confirmation_number' => 'HTL-7781X']);

        $found = $this->find('ravi');
        $this->assertSame(['Ravi Lead'], $found['lead']['rows']->pluck('title')->all());
        $this->assertSame('Not active', $found['supplier']['rows'][0]['status']);
        $this->assertSame(['booking'], $this->find('7781x')->keys()->all());
    }

    public function test_long_lists_are_cut_but_say_how_many_there_are(): void
    {
        foreach (range(1, 7) as $i) {
            $this->customer(['name' => "Asha {$i}"]);
        }
        $this->customer(['name' => 'Natasha']);

        $box = $this->get(route('search', ['q' => 'asha', 'box' => 1]))->assertOk()->assertSee(['Showing 4 of 8', 'See all 8 results'])->assertDontSee('Natasha');
        $this->assertCount(4, $box->viewData('groups')['customer']['rows']);
        $this->get(route('search', ['q' => 'asha']))->assertOk()->assertSee(['Asha 1', 'Natasha'])->assertDontSee('Showing');
    }

    public function test_nothing_found_too_short_and_odd_input_are_handled(): void
    {
        $this->customer(['name' => '<b>Bold</b>']);

        $this->get(route('search', ['q' => 'zzz', 'box' => 1]))->assertOk()->assertSee('Nothing found for');
        $this->get(route('search', ['q' => 'b', 'box' => 1]))->assertOk()->assertSee('at least 2 letters');
        $this->get(route('search'))->assertOk()->assertDontSee('Nothing found');
        $this->get('/search?q[]=a')->assertOk();
        $this->get(route('search', ['q' => str_repeat('9', 300)]))->assertOk();
        $this->get(route('search', ['q' => '%']))->assertOk();
        $this->get(route('search', ['q' => 'Bold', 'box' => 1]))->assertOk()->assertDontSee('<b>Bold</b>', false);
    }

    public function test_other_companies_and_people_without_one_see_nothing(): void
    {
        $booking = $this->booking($this->trip($this->customer()));
        Lead::factory()->create([...$this->own, 'name' => 'Meera Lead']);
        Supplier::factory()->create([...$this->own, 'name' => 'Meera Cabs']);

        $this->actingAs($this->staff(Company::factory()->create()->id));
        foreach (['meera', '9845012345', 'munnar', "booking {$booking->number}"] as $typed) {
            $this->assertCount(0, $this->find($typed), $typed);
        }

        $super = User::factory()->create(['company_id' => null]);
        $super->assignRole('super_admin');
        $this->actingAs($super)->get(route('search', ['q' => 'meera']))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('data-find', false);

        auth()->logout();
        $this->get(route('search', ['q' => 'meera']))->assertRedirect(route('login'));
    }
}
