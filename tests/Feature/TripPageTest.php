<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Traveller;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The customer's page for a booked trip: day plan, vouchers and payments on one link. */
class TripPageTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Booking $booking;

    private BookingItem $hotel;

    private array $own;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Blue Sail Travels', 'phone' => '9000011111']);
        $this->actingAs($this->staff($this->company));
        $this->own = ['company_id' => $this->company->id];

        $customer = Customer::factory()->create([...$this->own, 'name' => 'Meera Nair', 'phone' => '9845012345', 'email' => 'meera.private@example.test', 'notes' => 'Haggles a lot']);
        $trip = Trip::factory()->create([...$this->own, 'customer_id' => $customer->id, 'destination' => 'Munnar', 'start_date' => '2027-03-10', 'end_date' => '2027-03-13', 'travellers_count' => 2]);
        $this->booking = Booking::factory()->create([...$this->own, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        $this->hotel = BookingItem::factory()->create([
            ...$this->own, 'booking_id' => $this->booking->id, 'supplier_id' => Supplier::factory()->create([...$this->own, 'name' => 'Lake Resort'])->id,
            'description' => 'Deluxe room', 'category' => 'hotel', 'status' => BookingItemStatus::Confirmed, 'sell_price' => 12500, 'cost' => 8321,
            'confirmation_number' => 'LR-778', 'start_at' => '2027-03-10', 'end_at' => '2027-03-13', 'notes' => 'Ask for discount',
        ]);
    }

    private function staff(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    private function plan(): void
    {
        $day = $this->booking->trip->itinerary()->create(['notes' => 'Carry a jacket'])->days()->create(['day_number' => 2, 'destination' => 'Thekkady', 'notes' => 'Early start']);
        $day->items()->create(['title' => 'Pickup from hotel', 'time' => '06:30', 'notes' => 'White van', 'sort_order' => 1]);
    }

    private function share(array $data = []): TestResponse
    {
        return $this->post(route('trip-page.share', $this->booking), ['share_what' => 'trip page', 'phone' => '9845012345', 'message' => 'Hello', ...$data]);
    }

    private function publicPage(): TestResponse
    {
        return $this->get(route('trip-page.public', $this->booking->refresh()->trip_token));
    }

    public function test_one_link_shows_plan_vouchers_and_payments_and_nothing_private(): void
    {
        $this->plan();
        Traveller::factory()->create([...$this->own, 'trip_id' => $this->booking->trip_id, 'name' => 'Arun Nair', 'phone' => '9777700000', 'id_type' => 'passport', 'id_number' => 'Z1234567']);
        BookingItem::factory()->create([...$this->own, 'booking_id' => $this->booking->id, 'description' => 'Jeep safari', 'status' => BookingItemStatus::Requested, 'sell_price' => 500, 'cost' => 333]);
        BookingItem::factory()->create([...$this->own, 'booking_id' => $this->booking->id, 'description' => 'Dropped cruise', 'status' => BookingItemStatus::Cancelled, 'sell_price' => 900]);
        CustomerPayment::factory()->create([...$this->own, 'booking_id' => $this->booking->id, 'amount' => 5000, 'paid_at' => '2026-12-01', 'reference' => 'UTR99', 'notes' => 'Paid by brother']);
        CustomerPayment::factory()->create([...$this->own, 'booking_id' => $this->booking->id, 'amount' => 777, 'voided_at' => now()]);
        SupplierPayment::factory()->create([...$this->own, 'booking_item_id' => $this->hotel->id, 'amount' => 4111]);
        $this->booking->instalments()->create(['label' => 'Advance', 'amount' => 5000, 'due_on' => '2026-12-01']);
        $this->booking->instalments()->create(['label' => 'Balance', 'amount' => 8000, 'due_on' => '2027-02-24']);

        $this->share()->assertRedirectContains('https://wa.me/919845012345');
        auth()->logout();

        $this->publicPage()->assertOk()
            ->assertSee(['Blue Sail Travels', 'Munnar', 'Meera Nair', '10 Mar to 13 Mar 2027'])
            ->assertSee(['Day 2: Thekkady', 'Thu, 11 Mar', '6:30 AM', 'Pickup from hotel', 'White van', 'Early start', 'Carry a jacket'])
            ->assertSee(['Deluxe room', 'LR-778', 'Lake Resort', 'Arun Nair', 'Still being arranged', 'Jeep safari'])
            ->assertSee(['13,000.00', '5,000.00', '8,000.00', 'Due 24 Feb 2027', '1 Dec 2026'])
            ->assertDontSee(['8,321', '8321', '333', '4,111', '777', 'Dropped cruise', 'Ask for discount', 'Haggles', 'UTR99', 'brother', 'Z1234567', '9777700000', '9845012345', 'meera.private@example.test', 'Back to booking'])
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_the_page_follows_later_changes_and_cancellation(): void
    {
        $this->share();
        $this->publicPage()->assertOk()->assertDontSee('Day plan')->assertSee(['Deluxe room', 'Left to pay']);

        $this->plan();
        CustomerPayment::factory()->create([...$this->own, 'booking_id' => $this->booking->id, 'amount' => 12500]);
        $this->publicPage()->assertSee(['Day plan', 'Nothing, paid in full']);

        $this->booking->update(['status' => BookingStatus::Completed]);
        $this->publicPage()->assertOk()->assertSee('Deluxe room');

        $this->booking->update(['status' => BookingStatus::Cancelled, 'cancellation_reason' => 'Rude customer']);
        $this->publicPage()->assertOk()->assertSee('This booking was cancelled')->assertDontSee(['Deluxe room', '12,500', 'Pickup', 'Rude']);
    }

    public function test_an_empty_booking_still_opens(): void
    {
        $this->hotel->delete();
        $this->share();

        $this->publicPage()->assertOk()->assertSee('still preparing your trip')->assertDontSee('Payments');
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertSee('No day plan yet');
    }

    public function test_a_missing_price_is_pointed_out_to_both_sides(): void
    {
        BookingItem::factory()->create([...$this->own, 'booking_id' => $this->booking->id, 'sell_price' => null]);

        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertSee('1 service without a price, so the total is too low');
        $this->get(route('trip-page.preview', $this->booking))->assertOk()->assertSee(['the total may still change', 'Back to booking']);
    }

    public function test_only_a_confirmed_booking_and_a_real_number_can_be_sent(): void
    {
        $this->from(route('bookings.show', $this->booking))->share(['phone' => '12', 'message' => 'My own words'])->assertSessionHasErrors('phone');
        // The text comes back once, not in the voucher form beside it.
        $this->assertSame(1, substr_count($this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->getContent(), 'My own words'));

        $this->booking->update(['status' => BookingStatus::Cancelled]);
        $this->share()->assertSessionHasErrors('share');
        $this->assertNull($this->booking->refresh()->trip_token);
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertDontSee('Trip page for the customer');
    }

    public function test_the_link_can_be_turned_off_and_stops_with_the_company(): void
    {
        $this->share();
        $token = $this->booking->refresh()->trip_token;
        $this->share();
        $this->assertSame($token, $this->booking->refresh()->trip_token);

        $this->company->forceFill(['is_active' => false])->save();
        auth()->logout();
        $this->get(route('trip-page.public', $token))->assertNotFound();
        $this->company->forceFill(['is_active' => true])->save();

        $this->actingAs($this->staff($this->company));
        $this->delete(route('trip-page.unshare', $this->booking))->assertRedirect();
        $this->get(route('trip-page.public', $token))->assertNotFound();
        $this->get('/t/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_the_link_opens_for_another_company_but_staff_routes_do_not(): void
    {
        $this->plan();
        CustomerPayment::factory()->create([...$this->own, 'booking_id' => $this->booking->id, 'amount' => 5000]);
        $this->share();
        $this->actingAs($this->staff(Company::factory()->create()));

        $this->publicPage()->assertOk()->assertSee(['Pickup from hotel', 'Deluxe room', 'Lake Resort', '7,500.00']);
        $this->get(route('trip-page.preview', $this->booking))->assertNotFound();
        $this->share()->assertNotFound();
        $this->delete(route('trip-page.unshare', $this->booking))->assertNotFound();
    }
}
