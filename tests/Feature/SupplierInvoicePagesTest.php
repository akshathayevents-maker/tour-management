<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Invoice;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierInvoicePagesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);
        $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id]);
    }

    private function booking(array $trip = []): Booking
    {
        $customer = Customer::factory()->create(['company_id' => $this->company->id]);
        $trip = Trip::factory()->create(['company_id' => $this->company->id, 'customer_id' => $customer->id, ...$trip]);

        return Booking::factory()->create(['company_id' => $this->company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id, 'status' => BookingStatus::Confirmed]);
    }

    private function service(Booking $booking, array $attributes = []): BookingItem
    {
        return BookingItem::factory()->create([
            'company_id' => $this->company->id, 'booking_id' => $booking->id, 'supplier_id' => $this->supplier->id,
            'status' => BookingItemStatus::Confirmed, 'cost' => 1000, 'start_at' => null, 'end_at' => null, ...$attributes,
        ]);
    }

    private function invoice(Booking $booking, array $data = []): Invoice
    {
        $this->post(route('invoices.store', $booking), $data)->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_supplier_totals_leave_out_cancelled_work_like_the_money_page(): void
    {
        $this->service($this->booking(), ['cost' => 5000]);
        $this->service($this->booking(), ['cost' => 700, 'status' => BookingItemStatus::Cancelled]);
        $dropped = $this->booking();
        $advance = $this->service($dropped, ['cost' => 900]);
        SupplierPayment::factory()->create(['company_id' => $this->company->id, 'booking_item_id' => $advance->id, 'amount' => 400]);
        $dropped->update(['status' => BookingStatus::Cancelled]);

        $page = $this->get(route('suppliers.show', $this->supplier))->assertOk()->assertSee('400 was paid for cancelled services');

        $this->assertSame([5000.0, 0.0, 5000.0], [$page->viewData('totalCost'), $page->viewData('totalPaid'), $page->viewData('totalPayable')]);
        $this->assertSame($this->get(route('money'))->viewData('supplierTotal'), $page->viewData('totalPayable'));
    }

    public function test_supplier_services_are_sorted_by_when_they_happen(): void
    {
        $now = $this->service($this->booking(), ['start_at' => now()->subDay(), 'end_at' => now()->addDay()]);
        $later = $this->service($this->booking(), ['start_at' => now()->addDays(30)]);
        $sooner = $this->service($this->booking(), ['start_at' => now()->addDays(5)]);
        $done = $this->service($this->booking(), ['start_at' => now()->subDays(9)]);
        // No date of its own: the trip's dates decide.
        $byTrip = $this->service($this->booking(['start_date' => today()->addDays(10), 'end_date' => today()->addDays(12)]));

        $stages = $this->get(route('suppliers.show', $this->supplier))->assertOk()->viewData('stages')->map->modelKeys()->all();

        $this->assertSame(['now' => [$now->id], 'upcoming' => [$sooner->id, $byTrip->id, $later->id], 'taken' => [$done->id]], $stages);
    }

    public function test_supplier_services_are_capped_with_the_real_total(): void
    {
        $booking = $this->booking();
        foreach (range(1, 43) as $number) {
            $this->service($booking, ['description' => "Room {$number}."]);
        }

        $this->assertSame(40, substr_count($this->get(route('suppliers.show', $this->supplier))->assertSee('Showing 40 of 43')->getContent(), 'svc-name'));
        $this->assertSame(43, substr_count($this->get(route('suppliers.show', ['supplier' => $this->supplier, 'services' => 'all']))->getContent(), 'svc-name'));
    }

    public function test_invoice_page_follows_the_booking_payments(): void
    {
        $booking = $this->booking();
        $this->service($booking, ['sell_price' => 10000]);
        $invoice = $this->invoice($booking);

        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee(['10,000.00 still to collect', 'No payments yet']);

        CustomerPayment::factory()->create(['company_id' => $this->company->id, 'booking_id' => $booking->id, 'amount' => 10000]);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Paid in full');
    }

    public function test_invoice_page_says_when_the_booking_price_moved_on(): void
    {
        $booking = $this->booking();
        $item = $this->service($booking, ['sell_price' => 10000]);
        $invoice = $this->invoice($booking, ['tax_rate' => 5]);
        $page = fn () => $this->get(route('invoices.show', $invoice))->assertOk();

        $page()->assertSee(['10,500.00', 'Includes 500.00 tax', '10,500.00 still to collect', 'Tax included'])->assertDontSee('The booking price has changed');

        $item->update(['sell_price' => 12000]);
        $page()->assertSee(['The booking price has changed', '12,000.00']);

        $this->invoice($booking);
        $page()->assertSee('This booking has 2 active invoices');

        $this->post(route('invoices.cancel', $invoice), ['cancellation_reason' => 'Old price'])->assertRedirect();
        $page()->assertSee(['This invoice was cancelled', 'Old price'])->assertDontSee(['Cancel invoice', 'active invoices']);
    }
}
