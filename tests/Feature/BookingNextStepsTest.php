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
            ->assertSeeInOrder(['Do this next', 'Set the customer', 'Lake view rooms', 'Add price', 'Get Lake Hotel to confirm', 'Collect payment'])
            ->assertSee('href="#item-'.$item->id.'-quick"', false)->assertSee('data-focus="sell_price"', false)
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

    public function test_one_short_form_on_the_service_finishes_it(): void
    {
        $item = $this->hotel(['supplier_id' => null]);
        $supplier = Supplier::factory()->create(['company_id' => $this->booking->company_id, 'name' => 'Hill Inn']);

        $this->get(route('bookings.show', $this->booking))->assertSee(['Fill details', 'Nothing here is required', 'href="#item-'.$item->id.'-quick"'], false);

        $this->patch(route('booking-items.quick', $item), [
            'supplier_id' => $supplier->id, 'sell_price' => '12000', 'cost' => '9000', 'status' => 'confirmed', 'confirmation_number' => 'HI-77',
            'customer_paid' => '12000', 'supplier_paid' => '4000', 'paid_method' => 'upi',
        ])->assertSessionHasNoErrors()->assertRedirect(route('bookings.show', $this->booking));

        $item->refresh();
        $this->assertSame([$supplier->id, '12000.00', '9000.00', 'confirmed', 'HI-77', 'Hill Inn'],
            [$item->supplier_id, $item->sell_price, $item->cost, $item->status->value, $item->confirmation_number, $item->supplier_name_snapshot]);
        $this->assertSame(0.0, $this->booking->fresh()->amountRemaining());
        $this->assertSame(4000.0, (float) $item->supplierPayments()->sum('amount'));
    }

    public function test_nothing_on_the_short_form_is_required(): void
    {
        $item = $this->hotel(['sell_price' => 500]);

        $this->patch(route('booking-items.quick', $item), [])->assertSessionHasNoErrors();
        $this->assertSame('500.00', $item->fresh()->sell_price);
    }

    public function test_the_short_form_refuses_money_that_does_not_add_up(): void
    {
        $item = $this->hotel(['supplier_id' => null]);
        $back = route('bookings.show', $this->booking).'#item-'.$item->id.'-quick';

        $this->patch(route('booking-items.quick', $item), ['customer_paid' => '100', 'paid_method' => 'cash'])
            ->assertRedirect($back)->assertSessionHasErrors('customer_paid');
        $this->patch(route('booking-items.quick', $item), ['sell_price' => '100', 'customer_paid' => '100'])
            ->assertSessionHasErrors('paid_method');
        $this->patch(route('booking-items.quick', $item), ['supplier_paid' => '50'])
            ->assertSessionHasErrors('supplier_paid');
        $this->patch(route('booking-items.quick', $item), ['status' => 'cancelled'])
            ->assertSessionHasErrors('status');
        $this->assertSame(0, $this->booking->payments()->count());
    }

    public function test_a_cab_offers_cab_suppliers_and_the_hotel_can_take_it_in_one_press(): void
    {
        $company = $this->booking->company_id;
        $this->booking->trip->update(['destination' => 'Ooty']);
        $hotel = $this->hotel();
        $cab = BookingItem::factory()->create([
            'company_id' => $company, 'booking_id' => $this->booking->id, 'category' => 'transport',
            'description' => 'Airport cab', 'status' => 'pending', 'supplier_id' => null,
        ]);
        Supplier::factory()->create(['company_id' => $company, 'type' => 'transport', 'name' => 'Ooty Cabs', 'operating_location' => 'Ooty']);
        Supplier::factory()->create(['company_id' => $company, 'type' => 'transport', 'name' => 'Far Cabs', 'operating_location' => 'Goa']);
        Supplier::factory()->create(['company_id' => $company, 'type' => 'activity', 'name' => 'Boat Rides']);

        $page = $this->get(route('bookings.show', $this->booking))->assertOk();
        preg_match('#id="item-'.$cab->id.'-quick".*?</select>#s', $page->getContent(), $cabForm);

        $this->assertMatchesRegularExpression('#The hotel arranges it.*Lake Hotel.*Cab suppliers in Ooty.*Ooty Cabs.*Other cab suppliers.*Far Cabs#s', $cabForm[0]);
        $this->assertStringNotContainsString('Boat Rides', $cabForm[0]);
        $page->assertSee('Yes, Lake Hotel arranges it');

        $this->patch(route('booking-items.quick', $cab), ['supplier_id' => $hotel->supplier_id, 'status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertSame([$hotel->supplier_id, 'confirmed'], [$cab->fresh()->supplier_id, $cab->fresh()->status->value]);
    }

    public function test_the_page_opens_with_every_form_folded(): void
    {
        $this->hotel();

        $html = $this->get(route('bookings.show', $this->booking))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/<details[^>]*\sopen[\s>]/', $html);
        $this->assertStringContainsString('Do this next', $html);
    }
}
