<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerRefund;
use App\Models\Invoice;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Credit notes reverse cancelled GST invoices, and the month's register adds it all up. */
class CreditNoteAndRegisterTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33']);
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);
        $this->booking = $this->booking('Asha Nair');
    }

    private function booking(string $name, ?Company $company = null): Booking
    {
        $own = ['company_id' => ($company ?? $this->company)->id];
        $customer = Customer::factory()->create([...$own, 'name' => $name]);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id]);
        $booking = Booking::factory()->create([...$own, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create([...$own, 'booking_id' => $booking->id, 'sell_price' => 10000]);

        return $booking;
    }

    private function invoice(?Booking $booking = null, array $data = []): Invoice
    {
        $this->post(route('invoices.store', $booking ?? $this->booking), ['tax_rate' => 5, ...$data])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_cancelling_a_gst_invoice_issues_a_credit_note_for_all_of_it(): void
    {
        $invoice = $this->invoice(null, ['gstin' => '29ABCDE1234F1Z5']);

        $this->post(route('invoices.cancel', $invoice), ['cancellation_reason' => 'Trip cancelled'])
            ->assertSessionHas('status', 'Invoice cancelled. Credit note CN-0001 issued.');

        $note = CreditNote::firstOrFail();
        $this->assertSame(['CN-0001', '10000.00', '500.00', '10500.00', 'Trip cancelled'], [$note->credit_note_number, $note->subtotal, $note->igst_amount, $note->total, $note->reason]);

        $this->get(route('invoices.show', $invoice))->assertSee(['Credit note CN-0001', 'reverses it']);
        $this->get(route('credit-notes.show', $note))->assertOk()
            ->assertSee(['CN-0001', $invoice->invoice_number, '29ABCDE1234F1Z5', 'IGST 5%', '10,500.00', 'Trip cancelled']);
        $this->post(route('invoices.cancel', $invoice))->assertStatus(422);
        $this->assertSame(1, CreditNote::count());
    }

    public function test_a_plain_invoice_is_only_marked_cancelled(): void
    {
        $this->company->update(['gstin' => null]);
        $invoice = $this->invoice();

        $this->post(route('invoices.cancel', $invoice))->assertSessionHas('status', 'Invoice cancelled.');
        $this->assertSame(0, CreditNote::count());
    }

    public function test_the_register_adds_invoices_and_takes_away_credit_notes(): void
    {
        $kept = $this->invoice(null, ['gstin' => '29ABCDE1234F1Z5']);   // IGST 500
        $local = $this->invoice($this->booking('Ravi'));                  // CGST 250 + SGST 250
        $this->post(route('invoices.cancel', $local))->assertSessionHasNoErrors();

        $old = $this->invoice($this->booking('Old'));
        $old->update(['issued_at' => now()->subMonths(2)]);
        $this->invoice($this->booking('Theirs', Company::factory()->create()))->update(['company_id' => Company::factory()->create()->id]);

        $page = $this->get(route('gst-register.index'))->assertOk();
        $totals = $page->viewData('totals');
        $this->assertSame(10000.0, $totals['taxable']);
        $this->assertSame(500.0, $totals['igst']);
        $this->assertSame(0.0, $totals['cgst']);
        $this->assertSame(10500.0, $totals['total']);
        $page->assertSee([$kept->invoice_number, 'CN-0001', 'against '.$local->invoice_number, '-10,500.00'])->assertDontSee('Old');

        $this->get(route('gst-register.index', ['month' => now()->subMonths(2)->format('Y-m')]))->assertSee('Old');
        $this->get(route('gst-register.index', ['month' => 'nonsense']))->assertOk()->assertSee(now()->format('F Y'));
        $this->get(route('money'))->assertSee('Sales register (GST)');
    }

    public function test_the_download_has_every_row_and_never_runs_formulas(): void
    {
        $this->booking->customer->update(['billing_name' => '=HYPERLINK("http://x")']);
        $invoice = $this->invoice(null, ['billing_name' => '=HYPERLINK("http://x")']);
        $this->post(route('invoices.cancel', $invoice));

        $response = $this->get(route('gst-register.export'))->assertOk();
        $this->assertStringContainsString('sales-register-'.now()->format('Y-m').'.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Date,Type,Number,"Against invoice"', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringContainsString('-10500', $csv);
        $this->assertSame(3, count(explode("\n", trim($csv))));
    }

    public function test_refunds_are_numbered_and_print_a_refund_note(): void
    {
        $this->post(route('customer-payments.store', $this->booking), ['amount' => 5000, 'paid_at' => now()->toDateString(), 'method' => PaymentMethod::cases()[0]->value]);
        $this->post(route('customer-refunds.store', $this->booking), [
            'refund_amount' => 1500, 'refunded_at' => now()->toDateString(), 'refund_method' => PaymentMethod::cases()[0]->value, 'refund_reason' => 'One night less',
        ])->assertSessionHasNoErrors();

        $refund = CustomerRefund::firstOrFail();
        $this->assertSame('RF-0001', $refund->refund_number);
        $this->get(route('trips.show', $this->booking->trip))->assertSee(['RF-0001', 'Refund note']);
        $this->get(route('customer-refunds.print', $refund))->assertOk()
            ->assertSee(['Refund note', 'RF-0001', 'Asha Nair', '1,500.00', 'One night less']);
    }
}
