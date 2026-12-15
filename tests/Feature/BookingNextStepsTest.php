<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The booking page says what is left and where to do it, for this booking only. */
class BookingNextStepsTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $company = Company::factory()->create();
        $this->actingAs(User::factory()->create(['company_id' => $company->id])->assignRole('company_user'));

        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'travellers_count' => 2]);
        $this->booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
    }

    private function hotel(array $attributes = []): BookingItem
    {
        return BookingItem::factory()->create([
            'company_id' => $this->booking->company_id, 'booking_id' => $this->booking->id, 'category' => 'hotel',
            'description' => 'Lake view rooms', 'status' => 'pending', 'sell_price' => null, 'cost' => null,
            'supplier_id' => Supplier::factory()->create(['company_id' => $this->booking->company_id, 'name' => 'Lake Hotel'])->id,
            ...$attributes,
        ]);
    }

    public function test_a_hotel_only_booking_asks_only_about_the_hotel(): void
    {
        $item = $this->hotel();

        $this->get(route('bookings.show', $this->booking))->assertOk()
            ->assertSeeInOrder(['What to do next', 'Set the customer', 'Lake view rooms', 'Add price', 'Get Lake Hotel to confirm', 'Mark confirmed', 'Collect payment'])
            ->assertSee('href="#item-'.$item->id.'-edit"', false)->assertSee('data-focus="sell_price"', false)
            ->assertDontSee(['Choose the transport', 'Pickup confirmed', 'Activity confirmation', 'Customer itinerary sent']);
    }

    public function test_steps_tick_themselves_as_the_booking_fills_in(): void
    {
        $item = $this->hotel(['sell_price' => 5000, 'status' => 'confirmed']);
        $this->booking->payments()->create(['company_id' => $this->booking->company_id, 'amount' => 5000, 'paid_at' => now(), 'method' => 'cash']);

        $this->get(route('bookings.show', $this->booking))->assertOk()
            ->assertSee(['Everything is arranged', 'Lake Hotel confirmed', 'Customer paid in full'])
            ->assertSee('Add traveller names (0 of 2)');
    }

    public function test_a_reminder_that_does_not_apply_can_be_removed(): void
    {
        $this->hotel();
        $reminder = $this->booking->checklistItems()->where('label', 'Hotel check-in confirmed')->sole();

        $this->delete(route('booking-checklist-items.destroy', $reminder))->assertRedirect(route('bookings.show', $this->booking));
        $this->assertModelMissing($reminder);
    }
}
