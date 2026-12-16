<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Tax on an invoice is money the customer owes, on every page. */
class InvoiceTaxBalanceTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    private BookingItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $own = ['company_id' => Company::factory()->create()->id];
        $user = User::factory()->create($own);
        $user->assignRole('company_user');
        $this->actingAs($user);

        $customer = Customer::factory()->create($own);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id, 'start_date' => now()->addDays(20), 'end_date' => now()->addDays(22)]);
        $this->booking = Booking::factory()->create([...$own, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        $this->item = BookingItem::factory()->create([...$own, 'booking_id' => $this->booking->id, 'sell_price' => 10000]);
    }

    private function invoice(?float $rate): Invoice
    {
        $this->post(route('invoices.store', $this->booking), ['tax_rate' => $rate])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function pay(float $amount): TestResponse
    {
        return $this->post(route('customer-payments.store', $this->booking), [
            'amount' => $amount, 'paid_at' => now()->toDateString(), 'method' => PaymentMethod::cases()[0]->value,
        ]);
    }

    /** The booking itself and the pages that add balances up in SQL must agree. */
    private function assertOwes(float $amount): void
    {
        $this->assertSame($amount, $this->booking->fresh()->amountRemaining());
        $this->assertSame(max(0.0, $amount), (float) $this->get(route('money'))->assertOk()->viewData('customerTotal'));
        $this->assertSame(max(0.0, $amount), (float) $this->get(route('bookings.index'))->assertOk()->viewData('outstandingBalanceTotal'));
        $this->assertSame(max(0.0, $amount), (float) $this->get(route('customers.index'))->assertOk()->viewData('stats')['outstandingTotal']);
        $this->assertSame(max(0.0, $amount), (float) $this->get(route('customers.show', $this->booking->customer))->assertOk()->viewData('outstandingBalance'));
    }

    public function test_invoiced_tax_is_owed_until_it_is_paid(): void
    {
        $this->assertOwes(10000.0);

        $this->invoice(5);
        $this->assertOwes(10500.0);

        $this->pay(10000)->assertSessionHasNoErrors();
        $this->assertOwes(500.0);
        $this->get(route('trips.show', $this->booking->trip))->assertSee('500.00 due')->assertDontSee('Paid in full');

        $this->pay(500.01)->assertSessionHasErrors('amount');
        $this->pay(500)->assertSessionHasNoErrors();
        $this->assertOwes(0.0);
        $this->assertTrue($this->booking->fresh()->isFullyPaid());
    }

    public function test_only_the_newest_active_invoice_decides_the_tax(): void
    {
        $this->invoice(5);
        $second = $this->invoice(18);
        $this->assertOwes(11800.0);

        $this->post(route('invoices.cancel', $second));
        $this->assertOwes(10500.0);

        $this->invoice(null);
        $this->assertOwes(10000.0);
    }

    public function test_tax_follows_the_price_and_rounds_the_same_everywhere(): void
    {
        $this->invoice(18);

        $this->item->update(['sell_price' => 3333.33]);
        $this->assertOwes(3933.33);
        $this->pay(3933.33)->assertSessionHasNoErrors();
        $this->assertOwes(0.0);

        $this->item->update(['status' => BookingItemStatus::Cancelled]);
        $this->assertOwes(-3933.33);
    }

    public function test_payment_plan_can_cover_the_tax(): void
    {
        $this->invoice(5);
        $plan = fn (float $amount) => $this->put(route('payment-plan.update', $this->booking), ['instalments' => [['label' => 'All', 'amount' => $amount, 'due_on' => now()->toDateString()]]]);

        $plan(10501)->assertSessionHasErrors('instalments');
        $plan(10500)->assertSessionHasNoErrors();
        $this->assertSame(10500.0, $this->booking->fresh()->nextPaymentDue()['open']);
    }

    public function test_booking_page_takes_the_tax_rate_and_keeps_it_for_the_next_invoice(): void
    {
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertSee('Tax % (leave empty for no tax)')->assertDontSee('Total with tax');

        $this->post(route('invoices.cancel', $this->invoice(5)));
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertSee('value="5.00"', false)->assertDontSee('Total with tax');

        $this->invoice(5);
        $this->followingRedirects()->get(route('bookings.show', $this->booking))->assertOk()->assertSee(['Total with tax', '10,000.00 + 500.00 tax']);
        $this->get(route('bookings.print', $this->booking))->assertOk()->assertSee(['Tax (5.00%)', '10,500.00']);
    }
}
