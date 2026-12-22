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
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Profit per trip, the monthly report and supplier statements. */
class ProfitAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Supplier $hotel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(10, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Blue Sail Travels']);
        $this->user = User::factory()->create(['company_id' => $this->company->id, 'name' => 'Priya']);
        $this->user->assignRole('company_user');
        $this->actingAs($this->user);
        $this->hotel = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Lake Hotel', 'phone' => '9845000000']);
    }

    /** @param array<int, array{sell: ?float, cost: ?float, supplier?: bool, status?: BookingItemStatus}> $items */
    private function booking(string $destination, string $start, array $items, ?Company $company = null, string $customer = 'Asha Nair'): Booking
    {
        $own = ['company_id' => ($company ?? $this->company)->id];
        $person = Customer::factory()->create([...$own, 'name' => $customer, 'phone' => '9811122233']);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $person->id, 'destination' => $destination, 'start_date' => $start, 'end_date' => $start]);
        $booking = Booking::factory()->create([...$own, 'customer_id' => $person->id, 'trip_id' => $trip->id, 'owner_id' => $this->user->id]);

        foreach ($items as $i => $item) {
            BookingItem::factory()->create([...$own, 'booking_id' => $booking->id, 'description' => "Service {$i}",
                'sell_price' => $item['sell'], 'cost' => $item['cost'], 'status' => $item['status'] ?? BookingItemStatus::Confirmed,
                'supplier_id' => ($item['supplier'] ?? true) && ! $company ? $this->hotel->id : null]);
        }

        return $booking->fresh();
    }

    public function test_profit_is_known_only_when_every_price_is_in(): void
    {
        $booking = $this->booking('Ooty', '2026-12-20', [['sell' => 10000, 'cost' => 7000], ['sell' => 2000, 'cost' => null]]);
        $this->assertNull($booking->profit());
        $this->assertSame('1 supplier price not known yet', $booking->profitUnknownReason());
        $this->get(route('trips.show', $booking->trip))->assertSee(['Profit not known yet', '1 supplier price not known yet']);

        $booking->items->last()->update(['cost' => 1500]);
        $booking = $booking->fresh();
        $this->assertSame(3500.0, $booking->profit());
        $this->assertSame(29.2, $booking->profitPercent());
        $this->get(route('trips.show', $booking->trip))->assertSee(['Profit 3,500', '29.2%', 'Your profit on this trip']);

        $this->assertSame('1 service without a customer price', $this->booking('Goa', '2026-12-21', [['sell' => null, 'cost' => 100]])->profitUnknownReason());
        $this->assertSame('No supplier costs added yet', $this->booking('Goa', '2026-12-21', [['sell' => 900, 'cost' => null, 'supplier' => false]])->profitUnknownReason());
        $this->assertSame(-200.0, $this->booking('Goa', '2026-12-21', [['sell' => 800, 'cost' => 1000]])->profit());
    }

    public function test_the_monthly_report_counts_trips_travelled_and_money_moved(): void
    {
        $ooty = $this->booking('ooty', '2026-12-05', [['sell' => 10000, 'cost' => 7000]]);
        $this->booking('Ooty ', '2026-12-20', [['sell' => 5000, 'cost' => 4000]]);
        $this->booking('Goa', '2026-12-28', [['sell' => 8000, 'cost' => null]]);
        $this->booking('Goa', '2027-01-03', [['sell' => 99999, 'cost' => 1]]);
        $cancelled = $this->booking('Munnar', '2026-12-10', [['sell' => 7777, 'cost' => 1]]);
        $cancelled->update(['status' => BookingStatus::Cancelled]);
        $this->booking('Elsewhere', '2026-12-10', [['sell' => 55555, 'cost' => 1]], Company::factory()->create());
        $this->booking('Kodaikanal', '2026-11-10', [['sell' => 4000, 'cost' => 3000]]);

        $ooty->payments()->create(['company_id' => $this->company->id, 'amount' => 6000, 'paid_at' => '2026-12-02', 'method' => 'upi']);
        $ooty->payments()->create(['company_id' => $this->company->id, 'amount' => 1000, 'paid_at' => '2026-11-30', 'method' => 'upi']);
        $ooty->refunds()->create(['amount' => 500, 'refunded_at' => '2026-12-03', 'method' => 'upi']);
        $ooty->items->first()->supplierPayments()->create(['company_id' => $this->company->id, 'amount' => 2000, 'paid_at' => '2026-12-04']);

        $page = $this->get(route('reports.monthly', ['month' => '2026-12']))->assertOk();
        $report = $page->viewData('report');

        $this->assertSame(3, $report['trips']);
        $this->assertSame(23000.0, $report['sales']);
        $this->assertSame(4000.0, $report['profit']);
        $this->assertSame(26.7, $report['margin']);
        $this->assertSame(1, $report['profitUnknown']);
        $this->assertSame([6000.0, 500.0, 2000.0, 3500.0], [$report['received'], $report['refunded'], $report['paidOut'], $report['cash']]);
        $this->assertSame(['Ooty', 'Goa'], $report['destinations']->pluck('name')->all());
        $this->assertSame([2, 15000.0, 4000.0], [$report['destinations'][0]['trips'], $report['destinations'][0]['sales'], $report['destinations'][0]['profit']]);
        $this->assertSame('Priya', $report['staff'][0]['name']);
        $page->assertSee(['+300% on Nov', 'Download trips for Excel', '1 supplier price not known yet'])->assertDontSee('Elsewhere');

        $csv = $this->get(route('reports.monthly.export', ['month' => '2026-12']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Trip,Booking,Customer,Destination', $csv);
        $this->assertSame(4, count(explode("\n", trim($csv))));
        $this->assertStringContainsString(',3000,30,', $csv);

        $this->get(route('reports.monthly', ['month' => '2030-01']))->assertOk()->assertSee('No trips travelled in January 2030');
        $this->get(route('dashboard'))->assertSee(route('reports.monthly'), false);
    }

    public function test_the_supplier_statement_shows_what_is_owed_without_customer_money(): void
    {
        $paid = $this->booking('Ooty', '2026-12-05', [['sell' => 10000, 'cost' => 7000]], customer: 'Ravi Kumar');
        $paid->items->first()->supplierPayments()->create(['company_id' => $this->company->id, 'amount' => 7000, 'paid_at' => now()]);
        $open = $this->booking('Ooty', '2026-12-20', [['sell' => 6000, 'cost' => 4000]]);
        $open->items->first()->supplierPayments()->create(['company_id' => $this->company->id, 'amount' => 1500, 'paid_at' => now()]);
        $this->booking('Ooty', '2026-12-22', [['sell' => 3000, 'cost' => null, 'status' => BookingItemStatus::Pending]]);
        $dropped = $this->booking('Ooty', '2026-12-25', [['sell' => 3000, 'cost' => 2000]]);
        $dropped->items->first()->supplierPayments()->create(['company_id' => $this->company->id, 'amount' => 500, 'paid_at' => now()]);
        $dropped->update(['status' => BookingStatus::Cancelled]);

        $page = $this->get(route('suppliers.statement', $this->hotel))->assertOk();
        $statement = $page->viewData('statement');
        $this->assertSame([11000.0, 9000.0, 2500.0, 1], [$statement['charged'], $statement['paid'], $statement['left'], $statement['unknown']]);
        $this->assertSame(3, $statement['rows']->count());
        $page->assertSee(['Supplier statement', 'Lake Hotel', 'Guest: Asha Nair', '2,500.00', 'To confirm', 'Cancelled'])
            ->assertDontSee('Ravi Kumar')->assertDontSee('6,000.00')->assertDontSee('9811122233');

        $this->get(route('suppliers.statement', [$this->hotel, 'show' => 'all']))->assertSee('Ravi Kumar');

        $message = urldecode($page->viewData('whatsApp'));
        $this->assertStringContainsString('Still to pay: 2,500.00', $message);
        $this->assertStringContainsString('2,500.00 to pay', $message);
        $this->assertStringContainsString('amount to confirm', $message);
        $this->assertStringNotContainsString('6,000', $message);
        $this->get(route('suppliers.show', $this->hotel))->assertSee(route('suppliers.statement', $this->hotel), false);
    }
}
