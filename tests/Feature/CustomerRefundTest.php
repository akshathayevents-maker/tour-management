<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerRefund;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Money given back lowers what the customer paid, everywhere it is counted. */
class CustomerRefundTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $own = ['company_id' => Company::factory()->create()->id];
        $user = User::factory()->create($own);
        $user->assignRole('company_user');
        $this->actingAs($user);

        $customer = Customer::factory()->create([...$own, 'name' => 'Asha Nair']);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id, 'start_date' => now()->addDays(20), 'end_date' => now()->addDays(22)]);
        $this->booking = Booking::factory()->create([...$own, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create([...$own, 'booking_id' => $this->booking->id, 'sell_price' => 10000]);
    }

    private function pay(float $amount): void
    {
        $this->post(route('customer-payments.store', $this->booking), [
            'amount' => $amount, 'paid_at' => now()->toDateString(), 'method' => PaymentMethod::cases()[0]->value,
        ])->assertSessionHasNoErrors();
    }

    private function refund(float $amount, array $data = []): TestResponse
    {
        return $this->post(route('customer-refunds.store', $this->booking), [
            'refund_amount' => $amount, 'refunded_at' => now()->toDateString(), 'refund_method' => PaymentMethod::cases()[0]->value, ...$data,
        ]);
    }

    private function assertPaid(float $paid): void
    {
        $booking = $this->booking->fresh();
        $this->assertSame($paid, $booking->totalPaid());
        $sql = (float) Booking::query()->whereKey($booking->id)->selectRaw(Booking::paidSql().' as paid')->value('paid');
        $this->assertSame($paid, $sql);
    }

    public function test_a_refund_lowers_what_was_paid_and_reopens_the_balance(): void
    {
        $this->pay(10000);
        $this->refund(2500, ['refund_reason' => 'Dropped one night'])
            ->assertRedirect(route('trips.show', [$this->booking->trip, 'booking' => $this->booking]).'#payments');

        $this->assertPaid(7500.0);
        $this->assertSame(2500.0, $this->booking->fresh()->amountRemaining());
        $this->assertSame(2500.0, (float) $this->get(route('trips.index'))->assertOk()->viewData('outstandingBalanceTotal'));
        $this->get(route('trips.show', $this->booking->trip))->assertOk()
            ->assertSee(['Given back to Asha Nair', 'Dropped one night', '10,000.00 came in, 2,500.00 given back']);
        $this->get(route('customers.show', $this->booking->customer))->assertOk()->assertSee('Given back for');
    }

    public function test_more_than_was_paid_cannot_be_given_back(): void
    {
        $this->refund(100)->assertSessionHasErrors('refund_amount');
        $this->pay(3000);
        $this->refund(3000.01)->assertSessionHasErrors('refund_amount');
        $this->refund(500, ['refunded_at' => now()->addDay()->toDateString()])->assertSessionHasErrors('refunded_at');
        $this->refund(500, ['refund_method' => 'gold'])->assertSessionHasErrors('refund_method');

        $this->assertSame(0, CustomerRefund::count());
    }

    public function test_a_cancelled_trip_shows_what_came_in_went_back_and_was_kept(): void
    {
        $this->pay(5000);
        $this->booking->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()]);

        $page = $this->get(route('trips.show', [$this->booking->trip, 'booking' => $this->booking]))->assertOk();
        $page->assertSee(['You are keeping', 'Gave money back to Asha Nair? Note it', 'value="5000.00"'], false);

        $this->refund(4000)->assertSessionHasNoErrors();
        $this->assertPaid(1000.0);
        $this->get(route('trips.show', [$this->booking->trip, 'booking' => $this->booking]))
            ->assertSee(['5,000.00 came in, 4,000.00 given back', 'You are keeping', '1,000.00']);

        $this->refund(1000)->assertSessionHasNoErrors();
        $this->get(route('trips.show', [$this->booking->trip, 'booking' => $this->booking]))
            ->assertSee('everything was given back')->assertDontSee('Note a refund');
    }

    public function test_a_refund_entered_by_mistake_is_removed_but_kept_in_history(): void
    {
        $this->pay(6000);
        $this->refund(1000);
        $refund = CustomerRefund::firstOrFail();

        $this->post(route('customer-refunds.void', $refund), [])->assertSessionHasErrors('reason');
        $this->post(route('customer-refunds.void', $refund), ['reason' => 'Wrong trip'])->assertSessionHasNoErrors();

        $this->assertNotNull($refund->fresh()->voided_at);
        $this->assertPaid(6000.0);
        $this->get(route('trips.show', $this->booking->trip))->assertSee('Removed: Wrong trip');
        $this->post(route('customer-refunds.void', $refund), ['reason' => 'Again'])->assertStatus(422);
    }

    public function test_another_company_cannot_touch_the_refunds(): void
    {
        $this->pay(2000);
        $this->refund(500);
        $refund = CustomerRefund::firstOrFail();

        $other = Company::factory()->create();
        $stranger = User::factory()->create(['company_id' => $other->id]);
        $stranger->assignRole('company_user');
        $this->actingAs($stranger);

        $this->post(route('customer-refunds.void', $refund), ['reason' => 'x'])->assertNotFound();
        $this->post(route('customer-refunds.store', $this->booking), ['refund_amount' => 1, 'refunded_at' => now()->toDateString(), 'refund_method' => PaymentMethod::cases()[0]->value])
            ->assertNotFound();
        $this->assertNull($refund->fresh()->voided_at);
    }
}
