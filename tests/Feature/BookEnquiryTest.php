<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\EnquiryStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Quotation;
use App\Models\QuotationVersion;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use App\Models\SupplierPayment;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Booking straight from an enquiry, and swapping a hotel that is full. */
class BookEnquiryTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Enquiry $enquiry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-12 12:00:00');

        $this->company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);

        $this->enquiry = Enquiry::factory()->create([
            'company_id' => $this->company->id,
            'customer_id' => Customer::factory()->create(['company_id' => $this->company->id])->id,
            'destination' => 'Ooty', 'start_date' => '2026-12-17', 'end_date' => '2026-12-19',
            'adults' => 20, 'children' => 4, 'is_group' => true, 'rooms' => 12, 'meal_plan' => 'Breakfast',
            'transport_required' => true, 'transport_needs' => ['airport_pickup', 'airport_drop'],
        ]);
    }

    private function hotel(string $name, array $attributes = []): Supplier
    {
        return Supplier::factory()->create([
            'company_id' => $this->company->id, 'type' => 'hotel', 'name' => $name,
            'operating_location' => 'Ooty', 'is_active' => true, ...$attributes,
        ]);
    }

    private function soldOut(Supplier $hotel): void
    {
        SupplierAvailability::factory()->unavailable()->create([
            'company_id' => $this->company->id, 'supplier_id' => $hotel->id,
            'starts_on' => '2026-12-18', 'ends_on' => '2026-12-18', 'reason' => 'Sold out',
        ]);
    }

    private function trip(array $attributes = []): Trip
    {
        return Trip::factory()->create([
            'company_id' => $this->company->id, 'customer_id' => $this->enquiry->customer_id,
            'enquiry_id' => $this->enquiry->id, 'destination' => 'Ooty', 'status' => 'planning', ...$attributes,
        ]);
    }

    private function book(array $data = [])
    {
        return $this->post(route('enquiries.book.store', $this->enquiry), ['destination' => 'Ooty', ...$data]);
    }

    /** A confirmed stay at a hotel, as it looks before the hotel is changed. */
    private function stay(Supplier $hotel, array $attributes = []): BookingItem
    {
        $booking = Booking::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->enquiry->customer_id, 'trip_id' => $this->trip()->id]);

        return BookingItem::factory()->create([
            'company_id' => $this->company->id, 'booking_id' => $booking->id, 'supplier_id' => $hotel->id, 'category' => 'hotel',
            'description' => 'Hotel stay', 'status' => 'confirmed', 'confirmation_number' => 'OLD1', 'supplier_name_snapshot' => $hotel->name,
            'sell_price' => 9000, 'cost' => 7000, 'start_at' => '2026-12-17', 'end_at' => '2026-12-19', ...$attributes,
        ]);
    }

    public function test_an_enquiry_becomes_a_booking_with_everything_they_asked_for(): void
    {
        $hotel = $this->hotel('Hill View');
        $this->enquiry->hotels()->attach($hotel);

        $this->get(route('enquiries.show', $this->enquiry))->assertOk()->assertSee('Start trip')->assertDontSee('Start planning');
        $this->get(route('enquiries.book', $this->enquiry))->assertOk()->assertSee('Hill View')->assertViewHas('chosen', fn ($chosen) => $chosen->count() === 1);

        $this->book([
            'start_date' => '2026-12-17', 'end_date' => '2026-12-19', 'travellers_count' => 24, 'rooms' => 12, 'meal_plan' => 'Breakfast',
            'hotel_ids' => ['', $hotel->id], 'transport_needs' => ['', 'airport_pickup', 'airport_drop'],
        ])->assertSessionHasNoErrors();

        $booking = Booking::sole();
        $this->assertSame($this->enquiry->id, $booking->trip->enquiry_id);
        $this->assertSame(24, $booking->trip->travellers_count);
        $this->assertSame(EnquiryStatus::Confirmed, $this->enquiry->fresh()->status);
        $this->assertSame([
            ['Hotel stay, 12 rooms, Breakfast', $hotel->id, '2026-12-17', '2026-12-19'],
            ['Airport pickup', null, '2026-12-17', '2026-12-17'],
            ['Airport drop', null, '2026-12-19', '2026-12-19'],
        ], $booking->items->map(fn ($item) => [$item->description, $item->supplier_id, $item->start_at->toDateString(), $item->end_at->toDateString()])->all());
        $this->assertTrue($booking->items->every(fn ($item) => $item->status === BookingItemStatus::Pending && $item->sell_price === null));

        $this->followingRedirects()->get(route('bookings.show', $booking))->assertOk()->assertSee('Change hotel');
    }

    public function test_only_the_destination_is_needed(): void
    {
        $this->book()->assertSessionHasNoErrors();

        $booking = Booking::sole();
        $this->assertCount(0, $booking->items);
        $this->assertFalse($booking->checklistItems()->where('label', 'Customer itinerary sent')->exists());
        $this->get(route('trips.show', $booking->trip))->assertOk()->assertSee('Only if you send them a day-by-day plan');
    }

    public function test_rooms_without_a_hotel_stay_visible_and_a_hotel_can_be_chosen_later(): void
    {
        $this->book(['rooms' => 1]);

        $item = BookingItem::sole();
        $this->assertSame(['Hotel stay, 1 room', null], [$item->description, $item->supplier_id]);

        $this->hotel('Hill View');
        $this->followingRedirects()->get(route('bookings.show', $item->booking))->assertSee('Choose hotel');
        $this->patch(route('booking-items.hotel', $item), ['supplier_id' => Supplier::sole()->id])->assertSessionHasNoErrors();
        $this->assertSame('Hill View', $item->fresh()->supplier->name);
    }

    public function test_a_sold_out_wish_is_not_ticked_and_booking_it_anyway_warns(): void
    {
        $hotel = $this->hotel('Hill View');
        $this->soldOut($hotel);
        $this->enquiry->hotels()->attach($hotel);

        $this->get(route('enquiries.book', $this->enquiry))->assertOk()
            ->assertViewHas('chosen', fn ($chosen) => $chosen->isEmpty())
            ->assertViewHas('asked', fn ($asked) => $asked->first()['free'] === false);

        $this->book(['start_date' => '2026-12-17', 'end_date' => '2026-12-19', 'hotel_ids' => [$hotel->id]])
            ->assertSessionHas('warning', fn ($text) => str_contains($text, 'Hill View is marked not available'));
        $this->assertNotNull(BookingItem::sole()->conflict_overridden_at);
        $this->followingRedirects()->get(route('bookings.show', Booking::sole()))->assertSee('Marked not available: ');
    }

    public function test_several_hotels_get_no_guessed_dates(): void
    {
        $this->book(['start_date' => '2026-12-17', 'end_date' => '2026-12-19', 'hotel_ids' => [$this->hotel('A')->id, $this->hotel('B')->id]]);

        $this->assertSame([null, null], Booking::sole()->items->pluck('start_at')->all());
    }

    public function test_booking_twice_opens_the_first_booking(): void
    {
        $this->book();
        $booking = Booking::sole();

        $this->book()->assertRedirect(route('bookings.show', $booking));
        $this->get(route('enquiries.book', $this->enquiry))->assertRedirect(route('bookings.show', $booking));
        $this->assertSame(1, Booking::count());
    }

    public function test_a_planned_trip_is_used_again(): void
    {
        $trip = $this->trip(['destination' => 'Coonoor', 'start_date' => '2027-01-05', 'travellers_count' => 7]);

        $this->get(route('enquiries.book', $this->enquiry))->assertOk()->assertSee('Coonoor')->assertSee('2027-01-05');
        $this->book(['destination' => 'Coonoor']);

        $this->assertSame($trip->id, Booking::sole()->trip_id);
        $this->assertSame(1, Trip::count());
    }

    public function test_an_accepted_quotation_is_booked_from_the_quotation(): void
    {
        $quotation = Quotation::factory()->create(['company_id' => $this->company->id, 'trip_id' => $this->trip()->id]);
        $version = QuotationVersion::factory()->create(['company_id' => $this->company->id, 'quotation_id' => $quotation->id, 'status' => 'accepted']);

        $this->get(route('enquiries.book', $this->enquiry))->assertRedirect(route('quotation-versions.show', $version));
        $this->book()->assertRedirect(route('quotation-versions.show', $version));
        $this->assertSame(0, Booking::count());
    }

    public function test_the_trip_and_quotation_pages_show_what_they_asked_for(): void
    {
        $this->enquiry->hotels()->attach($this->hotel('Hill View'));
        $trip = $this->trip();
        $quotation = Quotation::factory()->create(['company_id' => $this->company->id, 'trip_id' => $trip->id]);
        $version = QuotationVersion::factory()->create(['company_id' => $this->company->id, 'quotation_id' => $quotation->id]);

        foreach ([route('trips.show', $trip), route('quotation-versions.show', $version)] as $page) {
            $this->get($page)->assertOk()->assertSee(['What they asked for', 'Group: 20 adults, 4 children', 'Hill View', 'Airport pickup, Airport drop']);
        }

        $trip->update(['enquiry_id' => null]);
        $this->get(route('trips.show', $trip))->assertOk()->assertDontSee('What they asked for');
    }

    public function test_changing_the_hotel_starts_the_service_again(): void
    {
        $old = $this->hotel('Hill View');
        $new = $this->hotel('Lake House');
        $item = $this->stay($old);

        $this->patch(route('booking-items.hotel', $item), ['supplier_id' => $new->id, 'cost' => 6500, 'old_not_available' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('bookings.show', $item->booking));

        $item->refresh();
        $this->assertSame([$new->id, BookingItemStatus::Pending, null, null], [$item->supplier_id, $item->status, $item->confirmation_number, $item->supplier_name_snapshot]);
        $this->assertEquals([9000, 6500], [$item->sell_price, $item->cost]);

        $notice = SupplierAvailability::sole();
        $this->assertSame([$old->id, '2026-12-17', '2026-12-19'], [$notice->supplier_id, $notice->starts_on->toDateString(), $notice->ends_on->toDateString()]);
    }

    public function test_changing_to_a_wrong_hotel_is_refused(): void
    {
        $old = $this->hotel('Hill View');
        $item = $this->stay($old);
        $wrong = [
            $old, $this->hotel('Cabs', ['type' => 'transport']), $this->hotel('Closed', ['is_active' => false]),
            $this->hotel('Rival', ['company_id' => Company::factory()->create()->id]),
        ];

        foreach ($wrong as $supplier) {
            $this->patch(route('booking-items.hotel', $item), ['supplier_id' => $supplier->id])->assertSessionHasErrors('supplier_id');
        }
        $this->assertSame($old->id, $item->fresh()->supplier_id);
    }

    public function test_a_paid_hotel_cannot_be_swapped(): void
    {
        $item = $this->stay($this->hotel('Hill View'));
        SupplierPayment::factory()->create(['company_id' => $this->company->id, 'booking_item_id' => $item->id, 'amount' => 500]);

        $this->followingRedirects()->get(route('bookings.show', $item->booking))->assertOk()->assertSee('You already paid Hill View');
        $this->patch(route('booking-items.hotel', $item), ['supplier_id' => $this->hotel('Lake House')->id])->assertStatus(422);
    }

    public function test_another_companys_records_are_out_of_reach(): void
    {
        $item = $this->stay($this->hotel('Hill View'));
        $rival = User::factory()->create(['company_id' => Company::factory()->create()->id]);
        $rival->assignRole('company_user');
        $this->actingAs($rival);

        $this->get(route('enquiries.book', $this->enquiry))->assertNotFound();
        $this->book()->assertNotFound();
        $this->patch(route('booking-items.hotel', $item), ['supplier_id' => 1])->assertNotFound();
    }

    public function test_the_path_is_easy_to_follow_from_enquiry_to_paid(): void
    {
        $this->enquiry->update(['transport_required' => true, 'transport_needs' => []]);

        $this->get(route('enquiries.show', $this->enquiry))->assertOk()
            ->assertSeeInOrder(['Asked', 'Trip started', 'Suppliers confirmed', 'Customer paid', 'Travelled'])
            ->assertSee(['Start trip', 'Set after you start the trip'])
            ->assertDontSee(['Planned', 'No quotation yet']);
        $this->get(route('enquiries.book', $this->enquiry))->assertOk()->assertSee('They said they need a cab. Tick what kind.');

        $this->book()->assertSessionHasNoErrors();
        $trip = $this->enquiry->fresh()->trip;
        $this->get(route('trips.show', $trip))->assertOk()
            ->assertSee('Trip #'.$trip->number)->assertDontSee('Trip #'.$trip->number.' &middot; Booking', false)
            ->assertSeeInOrder(['Reminders', 'Optional']);
        $this->get(route('enquiries.show', $this->enquiry))->assertOk()->assertSee('Nothing added yet');
    }
}
