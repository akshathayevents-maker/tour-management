<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Trip;
use App\Models\User;
use App\Support\Upi;
use App\Support\WhatsApp;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Customers can pay by UPI from a QR code; staff can remind them with one tap. */
class UpiPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Blue Sail Travels', 'upi_id' => 'bluesail@okhdfcbank']);
        $own = ['company_id' => $this->company->id];
        $user = User::factory()->create($own);
        $user->assignRole('company_admin');
        $this->actingAs($user);

        $customer = Customer::factory()->create([...$own, 'name' => 'Asha Nair', 'phone' => '9845012345']);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id, 'destination' => 'Ooty']);
        $this->booking = Booking::factory()->create([...$own, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create([...$own, 'booking_id' => $this->booking->id, 'sell_price' => 10000]);
    }

    private function pay(float $amount): void
    {
        $this->post(route('customer-payments.store', $this->booking), ['amount' => $amount, 'paid_at' => now()->toDateString(), 'method' => PaymentMethod::cases()[0]->value])
            ->assertSessionHasNoErrors();
    }

    public function test_the_upi_link_carries_payee_amount_and_note(): void
    {
        $link = Upi::link($this->company, 2500.5, 'Ooty trip, booking 1');

        $this->assertSame('upi://pay?pa=bluesail%40okhdfcbank&pn=Blue%20Sail%20Travels&am=2500.50&cu=INR&tn=Ooty%20trip%2C%20booking%201', $link);
        $this->assertNull(Upi::link($this->company, 0, 'x'));
        $this->assertNull(Upi::link(Company::factory()->make(['upi_id' => null]), 100, 'x'));
        $this->assertStringStartsWith('<svg', Upi::qr($link));
        $this->assertTrue(Upi::isValid('my.name-1@ybl'));
        $this->assertFalse(Upi::isValid('my name@ybl'));
        $this->assertFalse(Upi::isValid('javascript:alert(1)@x'));
    }

    public function test_the_company_saves_its_upi_id(): void
    {
        $this->put(route('company-settings.update'), ['upi_id' => '  new.id@paytm '])->assertSessionHasNoErrors();
        $this->assertSame('new.id@paytm', $this->company->fresh()->upi_id);

        $this->put(route('company-settings.update'), ['upi_id' => 'not an id'])->assertSessionHasErrors('upi_id');
        $this->put(route('company-settings.update'), ['upi_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->company->fresh()->upi_id);
    }

    public function test_staff_can_show_a_qr_and_remind_on_whatsapp(): void
    {
        $this->pay(4000);

        $this->get(route('trips.show', $this->booking->trip))->assertOk()
            ->assertSee(['Remind Asha Nair on WhatsApp', 'Show UPI QR for 6,000.00', '<svg', 'bluesail@okhdfcbank'], false);

        $reminder = urldecode(WhatsApp::balanceReminder($this->booking->fresh()));
        $this->assertStringContainsString('6,000.00 is still to be paid for your Ooty trip', $reminder);
        $this->assertStringContainsString('You can pay by UPI to bluesail@okhdfcbank', $reminder);

        $this->company->update(['upi_id' => null]);
        $this->get(route('trips.show', $this->booking->trip))
            ->assertSee(['Remind Asha Nair on WhatsApp', 'Add your UPI ID to show a QR code'])->assertDontSee('Show UPI QR');
    }

    public function test_the_customer_trip_page_asks_for_the_next_agreed_amount(): void
    {
        $this->put(route('payment-plan.update', $this->booking), ['instalments' => [
            ['label' => 'Advance', 'amount' => 3000, 'due_on' => now()->toDateString()],
            ['label' => 'Balance', 'amount' => 7000, 'due_on' => now()->addDays(10)->toDateString()],
        ]])->assertSessionHasNoErrors();
        $this->booking->forceFill(['trip_token' => str_repeat('t', 40)])->save();

        $page = $this->get(route('trip-page.public', $this->booking->trip_token))->assertOk();
        $page->assertSee(['Pay 3,000.00 by UPI', 'Pay with a UPI app', 'am=3000.00', 'bluesail@okhdfcbank'], false);

        $reminder = urldecode(WhatsApp::paymentReminder($this->booking->fresh(), $this->booking->fresh()->nextPaymentDue()));
        $this->assertStringContainsString(route('trip-page.public', $this->booking->trip_token), $reminder);
        $this->assertStringContainsString('with a QR code to pay', $reminder);

        $this->pay(10000);
        $this->get(route('trip-page.public', $this->booking->trip_token))->assertDontSee('by UPI');

        $this->booking->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()]);
        $this->assertNull(Upi::forBooking($this->booking->fresh(), 100));
    }

    public function test_an_invoice_prints_a_qr_for_what_is_still_due(): void
    {
        $this->post(route('invoices.store', $this->booking), ['tax_rate' => 5])->assertSessionHasNoErrors();
        $invoice = Invoice::firstOrFail();
        $this->pay(500);

        $this->get(route('invoices.print', $invoice))->assertSee(['Scan to pay 10,000.00 by UPI', '<svg'], false);

        $this->pay(10000);
        $this->get(route('invoices.print', $invoice))->assertDontSee('Scan to pay');
    }
}
