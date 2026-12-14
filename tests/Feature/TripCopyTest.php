<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Enums\QuotationVersionStatus;
use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\QuotationLineItem;
use App\Models\QuotationVersion;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Starting a new trip from an old one. */
class TripCopyTest extends TestCase
{
    use RefreshDatabase;

    private array $own;

    private Customer $customer;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->own = ['company_id' => Company::factory()->create()->id];
        $this->actingAs($this->staff($this->own['company_id']));

        $this->customer = Customer::factory()->create([...$this->own, 'name' => 'Next Customer']);
        $this->trip = Trip::factory()->create([...$this->own, 'destination' => 'Munnar', 'status' => TripStatus::Completed,
            'customer_id' => Customer::factory()->create($this->own)->id, 'start_date' => '2026-01-10', 'end_date' => '2026-01-13', 'travellers_count' => 4]);
    }

    private function staff(int $companyId): User
    {
        $user = User::factory()->create(['company_id' => $companyId]);
        $user->assignRole('company_user');

        return $user;
    }

    private function plan(): void
    {
        $itinerary = $this->trip->itinerary()->create(['notes' => 'Carry a jacket']);
        $day = $itinerary->days()->create(['day_number' => 1, 'date' => '2026-01-10', 'destination' => 'Munnar', 'notes' => 'Easy day']);
        $day->items()->create(['title' => 'Tea museum', 'time' => '10:30', 'notes' => 'Closed Monday', 'sort_order' => 1]);
        $itinerary->days()->create(['day_number' => 2, 'destination' => 'Thekkady']);
    }

    private function quote(int $number, QuotationVersionStatus $status, string $item): QuotationVersion
    {
        $quotation = $this->trip->quotation()->first() ?? Quotation::factory()->create([...$this->own, 'trip_id' => $this->trip->id]);
        $version = QuotationVersion::factory()->create([...$this->own, 'quotation_id' => $quotation->id, 'version_number' => $number,
            'status' => $status, 'terms' => "Terms {$number}", 'valid_until' => '2026-01-01']);
        QuotationLineItem::factory()->create([...$this->own, 'quotation_version_id' => $version->id, 'description' => $item, 'category' => 'hotel', 'sell_price' => 9000, 'cost' => 7000]);

        return $version;
    }

    private function service(Booking $booking, array $attributes): void
    {
        BookingItem::factory()->create([...$this->own, 'booking_id' => $booking->id, 'status' => BookingItemStatus::Confirmed, ...$attributes]);
    }

    private function booking(BookingStatus $status = BookingStatus::Confirmed): Booking
    {
        return Booking::factory()->create([...$this->own, 'trip_id' => $this->trip->id, 'customer_id' => $this->trip->customer_id, 'status' => $status]);
    }

    private function copy(array $data = []): TestResponse
    {
        return $this->post(route('trips.copy.store', $this->trip), [
            'customer_id' => $this->customer->id, 'destination' => 'Munnar', 'start_date' => '2027-02-01', 'end_date' => '2027-02-04',
            'travellers_count' => 2, 'copy_plan' => '1', 'copy_prices' => '1', ...$data,
        ]);
    }

    private function newTrip(): Trip
    {
        return Trip::query()->whereKeyNot($this->trip->id)->sole();
    }

    public function test_the_day_plan_is_copied_and_follows_the_new_dates(): void
    {
        $this->plan();

        $this->copy()->assertRedirect(route('trips.show', $this->newTrip()));

        $new = $this->newTrip();
        $this->assertSame([$this->customer->id, TripStatus::Planning, 2, '2027-02-01'],
            [$new->customer_id, $new->status, $new->travellers_count, $new->start_date->toDateString()]);
        $this->assertSame('Carry a jacket', $new->itinerary->notes);
        $this->assertSame(['Munnar', 'Thekkady'], $new->itinerary->days->pluck('destination')->all());
        $this->assertNull($new->itinerary->days[0]->date);
        $this->assertSame(['Tea museum', 'Closed Monday'], [$new->itinerary->days[0]->items[0]->title, $new->itinerary->days[0]->items[0]->notes]);
        $this->assertNull($new->quotation);
        $this->get(route('trips.show', $new))->assertOk()->assertSee('created as a copy of trip #'.$this->trip->id);

        // Separate from each other from now on.
        $new->itinerary->days[0]->delete();
        $this->assertCount(2, $this->trip->itinerary()->first()->days);
    }

    public function test_prices_come_from_the_live_booking_without_its_private_details(): void
    {
        $this->quote(1, QuotationVersionStatus::Accepted, 'Quoted hotel');
        $this->service($this->booking(BookingStatus::Cancelled), ['description' => 'Old booking']);
        $booking = $this->booking();
        $this->service($booking, ['description' => 'Lake resort', 'category' => 'hotel', 'sell_price' => 12000, 'cost' => 9000, 'notes' => 'Guest is allergic', 'confirmation_number' => 'ABC1']);
        $this->service($booking, ['description' => 'Driver', 'sell_price' => null, 'cost' => null]);
        $this->service($booking, ['description' => 'Dropped tour', 'status' => BookingItemStatus::Cancelled]);

        $this->get(route('trips.copy.create', $this->trip))->assertOk()
            ->assertSee(['Lake resort', 'Driver', '1 item has no price', 'total 12,000.00'])
            ->assertDontSee(['Dropped tour', 'Old booking', 'Quoted hotel', 'Guest is allergic']);
        $this->copy()->assertSessionHas('status', fn ($text) => str_contains($text, 'Check the prices'));

        $new = $this->newTrip();
        $version = $new->quotation->versions->sole();
        $this->assertSame([QuotationVersionStatus::Draft, 1, 'Terms 1'], [$version->status, $version->version_number, $version->terms]);
        $this->assertNull($version->valid_until);
        $this->assertSame([['Lake resort', '12000.00', '9000.00'], ['Driver', '0.00', null]],
            $version->lineItems->map(fn ($item) => [$item->description, $item->sell_price, $item->cost])->all());
        $this->assertCount(0, $new->bookings);
        $this->get(route('quotation-versions.show', $version))->assertOk();
    }

    public function test_without_a_booking_the_accepted_quotation_wins_over_a_later_one(): void
    {
        $this->quote(1, QuotationVersionStatus::Accepted, 'Agreed hotel');
        $this->quote(2, QuotationVersionStatus::Sent, 'Later idea');

        $this->copy();

        $this->assertSame(['Agreed hotel'], $this->newTrip()->quotation->versions->sole()->lineItems->pluck('description')->all());
    }

    public function test_unticked_parts_are_left_out_and_stay_unticked_after_a_mistake(): void
    {
        $this->plan();
        $this->quote(1, QuotationVersionStatus::Sent, 'Hotel');

        $form = route('trips.copy.create', $this->trip);
        $this->from($form)->copy(['customer_id' => '', 'copy_prices' => '0'])->assertRedirect($form)->assertSessionHasErrors('customer_id');
        $this->assertSame(1, Trip::query()->count());
        $page = $this->get($form)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="copy_plan" value="1"\s+checked/', $page);
        $this->assertDoesNotMatchRegularExpression('/name="copy_prices" value="1"\s+checked/', $page);

        $this->copy(['copy_plan' => '0', 'copy_prices' => '0']);
        $this->assertNull($this->newTrip()->itinerary);
        $this->assertNull($this->newTrip()->quotation);
    }

    public function test_a_bare_trip_can_be_copied_for_a_new_customer(): void
    {
        $this->get(route('trips.show', $this->trip))->assertOk()->assertSee('Copy this trip');
        $this->get(route('trips.copy.create', $this->trip))->assertOk()->assertSee(['no day plan or prices yet', 'data-nights="3"'], false);

        $this->copy(['customer_id' => '', 'new_customer_name' => 'Asha', 'new_customer_phone' => '9845099999', 'start_date' => null, 'end_date' => null])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Trip copied.');

        $this->assertSame('Asha', $this->newTrip()->customer->name);
        $this->get(route('trips.show', $this->newTrip()))->assertOk();
    }

    public function test_another_company_can_neither_copy_the_trip_nor_be_copied_into(): void
    {
        $other = Company::factory()->create();
        $theirs = Customer::factory()->create(['company_id' => $other->id]);

        $this->copy(['customer_id' => $theirs->id])->assertSessionHasErrors('customer_id');

        $this->actingAs($this->staff($other->id));
        $this->get(route('trips.copy.create', $this->trip))->assertNotFound();
        $this->copy(['customer_id' => $theirs->id])->assertNotFound();
        $this->assertSame(1, Trip::withoutGlobalScopes()->count());
    }
}
