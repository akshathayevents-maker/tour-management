<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Invoice;
use App\Models\Trip;
use App\Models\User;
use App\Support\Gst;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GST is optional at every level: company, customer and each invoice. */
class GstInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private const TN = '33ABCDE1234F1Z5';

    private const KA = '29ABCDE1234F1Z5';

    private Company $company;

    private Customer $customer;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $own = ['company_id' => $this->company->id];
        $user = User::factory()->create($own);
        $user->assignRole('company_admin');
        $this->actingAs($user);

        $this->customer = Customer::factory()->create([...$own, 'name' => 'Asha Nair']);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $this->customer->id]);
        $this->booking = Booking::factory()->create([...$own, 'customer_id' => $this->customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create([...$own, 'booking_id' => $this->booking->id, 'sell_price' => 10000]);
    }

    private function registerCompany(): void
    {
        $this->company->update(['gstin' => self::TN, 'state_code' => '33', 'sac_code' => '998555']);
    }

    private function invoice(array $data = []): Invoice
    {
        $this->post(route('invoices.store', $this->booking), ['tax_rate' => 5, ...$data])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_gst_helpers_read_the_state_and_check_the_number(): void
    {
        $this->assertTrue(Gst::isValid(self::TN));
        $this->assertTrue(Gst::isValid(' 33abcde1234f1z5 '));
        $this->assertFalse(Gst::isValid('33ABCDE1234F1X5'));
        $this->assertFalse(Gst::isValid('99ABCDE1234F1Z5'));
        $this->assertSame('29', Gst::stateOf(self::KA));
        $this->assertSame(['cgst' => 250.0, 'sgst' => 250.0, 'igst' => null], Gst::split(500.0, self::TN, '33', '33'));
        $this->assertSame(['cgst' => null, 'sgst' => null, 'igst' => 500.0], Gst::split(500.0, self::TN, '33', '29'));
        $this->assertSame(['cgst' => 0.01, 'sgst' => 0.0, 'igst' => null], Gst::split(0.01, self::TN, '33', null));
        $this->assertSame(['cgst' => null, 'sgst' => null, 'igst' => null], Gst::split(500.0, null, '33', '29'));
    }

    public function test_without_a_company_gst_number_the_invoice_has_one_plain_tax_line(): void
    {
        $invoice = $this->invoice();

        $this->assertNull($invoice->company_gstin);
        $this->assertNull($invoice->cgst_amount);
        $this->assertNull($invoice->igst_amount);
        $this->assertSame('500.00', $invoice->tax_amount);
        $this->get(route('invoices.print', $invoice))->assertOk()
            ->assertSee('Tax 5%')->assertDontSee('CGST')->assertDontSee('Tax invoice');
    }

    public function test_a_customer_in_the_same_state_pays_cgst_and_sgst(): void
    {
        $this->registerCompany();
        $invoice = $this->invoice(['billing_name' => 'Asha Exports', 'gstin' => '33PQRST6789K1Z2', 'billing_address' => 'Anna Nagar, Chennai']);

        $this->assertSame('33', $invoice->place_of_supply);
        $this->assertSame('250.00', $invoice->cgst_amount);
        $this->assertSame('250.00', $invoice->sgst_amount);
        $this->assertNull($invoice->igst_amount);
        $this->assertSame('10500.00', $invoice->total);
        $this->assertSame('Asha Exports', $invoice->customer_name_snapshot);

        $this->get(route('invoices.print', $invoice))->assertOk()->assertSee([
            'Tax invoice', self::TN, '33PQRST6789K1Z2', 'Asha Exports', 'Anna Nagar, Chennai',
            '33 – Tamil Nadu', '998555', 'CGST 2.5%', 'SGST 2.5%', '10,500.00',
        ]);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee(['CGST 2.5%', 'Place of supply']);
    }

    public function test_a_customer_in_another_state_pays_igst_and_the_balance_is_the_same(): void
    {
        $this->registerCompany();
        $invoice = $this->invoice(['gstin' => self::KA]);

        $this->assertSame('29', $invoice->place_of_supply);
        $this->assertSame('500.00', $invoice->igst_amount);
        $this->assertNull($invoice->cgst_amount);
        $this->assertSame(10500.0, $this->booking->fresh()->amountRemaining());
        $this->get(route('invoices.print', $invoice))->assertSee('IGST 5%')->assertDontSee('CGST');
    }

    public function test_a_customer_with_nothing_filled_is_billed_in_the_company_state(): void
    {
        $this->registerCompany();
        $invoice = $this->invoice();

        $this->assertSame('Asha Nair', $invoice->customer_name_snapshot);
        $this->assertSame('33', $invoice->place_of_supply);
        $this->assertSame('998555', $invoice->sac_code);
        $this->assertSame('250.00', $invoice->cgst_amount);
    }

    public function test_billing_details_are_remembered_for_the_customer_only_when_asked(): void
    {
        $this->invoice(['billing_name' => 'Asha Exports', 'gstin' => '29abcde1234f1z5', 'save_to_customer' => '0']);
        $this->assertNull($this->customer->fresh()->gstin);

        $this->invoice(['billing_name' => 'Asha Exports', 'gstin' => '29abcde1234f1z5', 'save_to_customer' => '1']);
        $customer = $this->customer->fresh();
        $this->assertSame(self::KA, $customer->gstin);
        $this->assertSame('29', $customer->state_code);
        $this->assertSame('Asha Exports', $customer->billing_name);

        // The next invoice starts from the saved details, and the old one keeps its own.
        $this->get(route('trips.show', $this->booking->trip))->assertSee(['Billed to:', 'Asha Exports', self::KA]);
        $first = Invoice::oldest('id')->first();
        $customer->update(['billing_name' => 'Renamed Ltd']);
        $this->assertSame('Asha Exports', $first->fresh()->customer_name_snapshot);
    }

    public function test_invoices_from_old_forms_use_the_customers_saved_details(): void
    {
        $this->registerCompany();
        $this->customer->update(['gstin' => self::KA, 'state_code' => '29', 'billing_name' => 'Asha Exports']);

        $this->post(route('invoices.store', $this->booking), ['tax_rate' => 5])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->firstOrFail();

        $this->assertSame('Asha Exports', $invoice->customer_name_snapshot);
        $this->assertSame(self::KA, $invoice->customer_gstin);
        $this->assertSame('500.00', $invoice->igst_amount);
    }

    public function test_a_wrong_gst_number_is_refused_and_nothing_is_invoiced(): void
    {
        $this->post(route('invoices.store', $this->booking), ['tax_rate' => 5, 'gstin' => 'ABC123'])
            ->assertSessionHasErrors('gstin');
        $this->post(route('invoices.store', $this->booking), ['state_code' => '99'])
            ->assertSessionHasErrors('state_code');

        $this->assertSame(0, Invoice::count());
    }

    public function test_the_company_saves_its_gst_details_and_the_usual_rate_fills_the_invoice_form(): void
    {
        $this->put(route('company-settings.update'), ['gstin' => '33abcde1234f1z5', 'default_tax_rate' => '5', 'sac_code' => '998555'])
            ->assertSessionHasNoErrors();

        $company = $this->company->fresh();
        $this->assertSame(self::TN, $company->gstin);
        $this->assertSame('33', $company->state_code);
        $this->assertSame('5.00', $company->default_tax_rate);
        $this->get(route('trips.show', $this->booking->trip))->assertSee('value="5.00"', false)->assertSee('CGST + SGST');

        $this->put(route('company-settings.update'), ['gstin' => 'nope'])->assertSessionHasErrors('gstin');
        $this->put(route('company-settings.update'), ['sac_code' => 'abc'])->assertSessionHasErrors('sac_code');
    }

    public function test_customers_keep_optional_billing_details(): void
    {
        $this->post(route('customers.store'), ['name' => 'Ravi', 'phone' => '9845011111'])->assertSessionHasNoErrors();
        $this->assertNull(Customer::where('name', 'Ravi')->first()->gstin);

        $this->put(route('customers.update', $this->customer), [
            'name' => 'Asha Nair', 'phone' => '9845012345', 'billing_name' => 'Asha Exports', 'gstin' => self::KA, 'billing_address' => 'MG Road',
        ])->assertSessionHasNoErrors();

        $customer = $this->customer->fresh();
        $this->assertSame('29', $customer->state_code);
        $this->assertSame('MG Road', $customer->billing_address);
        $this->get(route('customers.edit', $customer))->assertSee(['Billing and GST', self::KA]);
        $this->get(route('customers.show', $customer))->assertSee('GST '.self::KA);

        $this->put(route('customers.update', $customer), ['name' => 'Asha Nair', 'phone' => '9845012345', 'gstin' => 'bad'])
            ->assertSessionHasErrors('gstin');
    }

    public function test_a_new_customer_made_from_an_enquiry_can_bring_a_gst_number(): void
    {
        $this->post(route('enquiries.store'), [
            'new_customer_name' => 'Kiran', 'new_customer_phone' => '9845022222', 'destination' => 'Ooty',
            'new_customer_billing_name' => 'Kiran Tours', 'new_customer_gstin' => '29abcde1234f1z5',
        ])->assertSessionHasNoErrors();

        $customer = Enquiry::latest('id')->first()->customer;
        $this->assertSame(['Kiran Tours', self::KA, '29'], [$customer->billing_name, $customer->gstin, $customer->state_code]);

        $this->post(route('trips.store'), ['new_customer_name' => 'Meena', 'new_customer_phone' => '9845033333', 'destination' => 'Goa'])
            ->assertSessionHasNoErrors();
        $this->assertNull(Customer::where('name', 'Meena')->first()->gstin);

        $this->post(route('trips.store'), ['new_customer_name' => 'Bad', 'new_customer_phone' => '9845044444', 'destination' => 'Goa', 'new_customer_gstin' => 'x'])
            ->assertSessionHasErrors('new_customer_gstin');
    }

    public function test_one_company_never_sees_the_gst_number_of_another(): void
    {
        $other = Company::factory()->create();
        $theirs = Customer::factory()->create(['company_id' => $other->id, 'gstin' => self::KA]);

        $this->get(route('customers.show', $theirs))->assertNotFound();
    }
}
