<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\User;
use App\Support\WhatsApp;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AskSupplierTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    private BookingItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $company = Company::factory()->create(['name' => 'Ask Tours']);
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);

        $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Private Person', 'phone' => '9811122233']);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Goa', 'travellers_count' => 4]);
        $this->booking = Booking::factory()->create(['company_id' => $company->id, 'trip_id' => $trip->id, 'customer_id' => $customer->id, 'status' => BookingStatus::Confirmed]);
        $supplier = Supplier::factory()->create(['company_id' => $company->id, 'name' => 'Beach Hotel', 'phone' => '9800011111', 'whatsapp' => '9800022222', 'is_active' => true]);
        $this->item = BookingItem::factory()->create([
            'company_id' => $company->id, 'booking_id' => $this->booking->id, 'supplier_id' => $supplier->id,
            'description' => 'Sea view rooms', 'category' => 'hotel', 'status' => BookingItemStatus::Pending,
            'start_at' => '2027-01-10', 'end_at' => '2027-01-13', 'sell_price' => 54321, 'cost' => 43210,
        ]);
    }

    private function ask(array $data = [])
    {
        return $this->post(route('booking-items.ask-supplier', $this->item), [
            'asked_item' => $this->item->id, 'supplier_phone' => '9800022222', 'supplier_message' => "Hello\r\nRooms?", ...$data,
        ]);
    }

    public function test_message_has_the_details_but_no_prices_or_customer_contact(): void
    {
        $message = WhatsApp::supplierMessage($this->item, $this->booking);

        foreach (['Hello Beach Hotel', 'Sea view rooms', 'Goa', 'Sun 10 Jan 2027 to Wed 13 Jan 2027 (3 nights)', 'Guests: 4', "Booking #{$this->booking->number}", 'Ask Tours'] as $text) {
            $this->assertStringContainsString($text, $message);
        }
        foreach (['54321', '54,321', '43210', '43,210', 'Private Person', '9811122233'] as $secret) {
            $this->assertStringNotContainsString($secret, $message);
        }
    }

    public function test_confirmed_service_asks_to_recheck_with_the_guest_name(): void
    {
        $this->item->update(['status' => BookingItemStatus::Confirmed, 'confirmation_number' => 'BH-7']);
        $message = WhatsApp::supplierMessage($this->item, $this->booking);

        $this->assertStringContainsString('Guest name: Private Person', $message);
        $this->assertStringContainsString('BH-7', $message);
        $this->assertStringNotContainsString('available', $message);
    }

    public function test_service_without_a_date_leaves_the_line_out(): void
    {
        $this->item->update(['start_at' => null, 'end_at' => null]);

        $this->assertStringNotContainsString('Date', WhatsApp::supplierMessage($this->item, $this->booking));
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertSee('This service has no date yet');
    }

    public function test_asking_opens_whatsapp_marks_requested_and_is_logged(): void
    {
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertSee(['Ask on WhatsApp', '9800022222']);

        $url = $this->ask()->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://wa.me/', $url);
        $this->assertStringContainsString('9800022222?text=Hello%0ARooms%3F', $url);
        $this->assertSame(BookingItemStatus::Requested, $this->item->fresh()->status);
        $this->assertSame(1, Activity::forSubject($this->booking)->where('description', 'like', '%messaged on WhatsApp%')->count());
    }

    public function test_asking_again_never_moves_a_service_backwards(): void
    {
        foreach ([BookingItemStatus::Held, BookingItemStatus::Confirmed] as $status) {
            $this->item->update(['status' => $status]);
            $this->ask()->assertRedirect();
            $this->assertSame($status, $this->item->fresh()->status);
        }
    }

    public function test_bad_number_changes_nothing_and_stays_out_of_the_customer_form(): void
    {
        $this->item->update(['status' => BookingItemStatus::Pending]);

        $this->followingRedirects()->ask(['supplier_phone' => '12', 'supplier_message' => 'My own words'])->assertOk()
            ->assertSee(['That does not look like a full phone number.', 'My own words']);

        $this->assertSame(BookingItemStatus::Pending, $this->item->fresh()->status);
        $this->assertNull(old('message'));
    }

    public function test_not_offered_or_allowed_without_supplier_when_cancelled_or_locked(): void
    {
        $supplier = $this->item->supplier_id;
        $this->item->update(['supplier_id' => null]);
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertDontSee('Ask on WhatsApp');
        $this->ask()->assertStatus(422);

        $this->item->update(['supplier_id' => $supplier, 'status' => BookingItemStatus::Cancelled]);
        $this->ask()->assertStatus(422);

        $this->item->update(['status' => BookingItemStatus::Pending]);
        $this->booking->update(['status' => BookingStatus::Completed]);
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertDontSee('Ask on WhatsApp');
        $this->ask()->assertStatus(422);
    }

    public function test_another_company_cannot_use_it(): void
    {
        $stranger = User::factory()->create(['company_id' => Company::factory()->create()->id]);
        $stranger->assignRole('company_user');

        $this->actingAs($stranger);
        $this->ask()->assertNotFound();
        $this->assertSame(BookingItemStatus::Pending, $this->item->fresh()->status);
    }
}
