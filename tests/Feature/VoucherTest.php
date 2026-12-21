<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\Traveller;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Vouchers for confirmed services, printed or sent to the customer. */
class VoucherTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Booking $booking;

    private BookingItem $hotel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Blue Sail Travels', 'phone' => '9000011111']);
        $this->actingAs($this->staff($this->company));

        $own = ['company_id' => $this->company->id];
        $customer = Customer::factory()->create([...$own, 'name' => 'Meera Nair', 'phone' => '9845012345', 'email' => 'meera.private@example.test']);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id, 'destination' => 'Munnar', 'travellers_count' => 3]);
        Traveller::factory()->create([...$own, 'trip_id' => $trip->id, 'name' => 'Arun Nair', 'is_lead' => true, 'phone' => '9777700000', 'id_type' => 'passport', 'id_number' => 'Z1234567']);
        $this->booking = Booking::factory()->create([...$own, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        $supplier = Supplier::factory()->create([...$own, 'name' => 'Lake Resort', 'phone' => '0486500000']);
        $this->hotel = BookingItem::factory()->create([
            ...$own, 'booking_id' => $this->booking->id, 'supplier_id' => $supplier->id, 'description' => 'Deluxe room', 'category' => 'hotel',
            'status' => BookingItemStatus::Confirmed, 'sell_price' => 12500, 'cost' => 8321, 'confirmation_number' => 'LR-778',
            'start_at' => '2027-03-10', 'end_at' => '2027-03-13', 'notes' => 'Ask for discount', 'voucher_note' => 'Check-in from 2 PM',
        ]);
        BookingItem::factory()->create([...$own, 'booking_id' => $this->booking->id, 'description' => 'Jeep safari', 'status' => BookingItemStatus::Requested]);
    }

    private function staff(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    private function share(array $data = []): TestResponse
    {
        return $this->post(route('vouchers.share', $this->booking), ['phone' => '9845012345', 'message' => 'Hello', ...$data]);
    }

    private function publicPage(): TestResponse
    {
        return $this->get(route('vouchers.public', $this->booking->refresh()->voucher_token));
    }

    public function test_the_shared_voucher_shows_what_a_hotel_needs_and_nothing_private(): void
    {
        $this->share()->assertRedirectContains('https://wa.me/919845012345');
        auth()->logout();

        $this->publicPage()->assertOk()
            ->assertSee(['Blue Sail Travels', 'Deluxe room', 'LR-778', 'Lake Resort', '0486500000', 'Arun Nair', 'and 2 more', '3 nights', 'Check-in from 2 PM', "{$this->booking->id}-{$this->hotel->id}"])
            ->assertDontSee(['Jeep safari', '12,500', '8,321', '12500', 'Ask for discount', 'Z1234567', '4567', '9777700000', '9845012345', 'meera.private@example.test', 'Back to booking'])
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_the_link_follows_later_changes_and_cancellation(): void
    {
        $this->share();
        $this->hotel->update(['status' => BookingItemStatus::Cancelled]);
        $this->publicPage()->assertOk()->assertDontSee('Deluxe room')->assertSee('No vouchers are ready yet');

        $this->hotel->update(['status' => BookingItemStatus::Confirmed]);
        $this->booking->update(['status' => BookingStatus::Cancelled]);
        $this->publicPage()->assertOk()->assertDontSee('Deluxe room')->assertSee('This booking was cancelled');
    }

    public function test_sharing_needs_a_confirmed_service_and_a_real_number(): void
    {
        $this->share(['phone' => '12'])->assertSessionHasErrors('phone');
        $this->hotel->update(['status' => BookingItemStatus::Held]);
        $this->share()->assertSessionHasErrors('share');
        $this->assertNull($this->booking->refresh()->voucher_token);

        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertDontSee('id="vouchers"', false);
    }

    public function test_the_booking_page_lists_what_to_check_before_sending(): void
    {
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()
            ->assertSee(['1 service not confirmed yet, so left out', '12,500.00 still to be paid by the customer', 'View and print'])
            ->assertDontSee('without a confirmation number');
    }

    public function test_staff_can_print_all_or_one_service(): void
    {
        $this->get(route('vouchers.print', $this->booking))->assertOk()->assertSee(['Deluxe room', 'Back to booking']);
        $this->get(route('vouchers.print', ['booking' => $this->booking, 'service' => $this->hotel->getRouteKey()]))->assertOk()->assertSee('Deluxe room');
        $this->get(route('vouchers.print', ['booking' => $this->booking, 'service' => 999999]))->assertNotFound();
    }

    public function test_the_link_can_be_turned_off_and_stops_with_the_company(): void
    {
        $this->share();
        $token = $this->booking->refresh()->voucher_token;

        $this->company->forceFill(['is_active' => false])->save();
        auth()->logout();
        $this->get(route('vouchers.public', $token))->assertNotFound();
        $this->company->forceFill(['is_active' => true])->save();

        $this->actingAs($this->staff($this->company));
        $this->delete(route('vouchers.unshare', $this->booking))->assertRedirect();
        $this->get(route('vouchers.public', $token))->assertNotFound();
    }

    public function test_the_link_opens_for_another_company_but_staff_routes_do_not(): void
    {
        $this->share();
        $this->actingAs($this->staff(Company::factory()->create()));

        $this->publicPage()->assertOk()->assertSee(['Deluxe room', 'Arun Nair', 'Lake Resort']);
        $this->get(route('vouchers.print', $this->booking))->assertNotFound();
        $this->share()->assertNotFound();
        $this->delete(route('vouchers.unshare', $this->booking))->assertNotFound();
    }

    public function test_the_voucher_note_is_saved_with_the_service(): void
    {
        $this->patch(route('booking-items.update', $this->hotel), ['description' => 'Deluxe room', 'voucher_note' => 'Breakfast included'])->assertSessionHasNoErrors();

        $this->assertSame('Breakfast included', $this->hotel->refresh()->voucher_note);
    }
}
