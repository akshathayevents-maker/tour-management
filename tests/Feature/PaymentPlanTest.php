<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\PaymentInstalment;
use App\Models\Trip;
use App\Models\User;
use App\Services\PaymentDueService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Agreed payment dates on a booking, and what they add up to on Money. */
class PaymentPlanTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $this->actingAs($this->staff($this->company));
    }

    private function staff(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    /** @param array<int, array{0: float, 1: int}> $plan amount and days from today */
    private function booking(float $total = 1000, array $plan = [], ?Company $company = null): Booking
    {
        $own = ['company_id' => ($company ?? $this->company)->id];
        $customer = Customer::factory()->create([...$own, 'phone' => '9845012345']);
        $trip = Trip::factory()->create([...$own, 'customer_id' => $customer->id, 'start_date' => now()->addDays(40), 'end_date' => now()->addDays(44)]);
        $booking = Booking::factory()->create([...$own, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create([...$own, 'booking_id' => $booking->id, 'sell_price' => $total]);

        foreach ($plan as [$amount, $days]) {
            (new PaymentInstalment)->forceFill([...$own, 'booking_id' => $booking->id, 'amount' => $amount, 'due_on' => now()->addDays($days)->toDateString()])->save();
        }

        return $booking->refresh();
    }

    private function pay(Booking $booking, float $amount): CustomerPayment
    {
        return CustomerPayment::factory()->create(['company_id' => $booking->company_id, 'booking_id' => $booking->id, 'amount' => $amount]);
    }

    private function save(Booking $booking, array $rows): TestResponse
    {
        return $this->put(route('payment-plan.update', $booking), ['instalments' => $rows]);
    }

    /** @return array<int, array{0: string, 1: float}> */
    private function states(Booking $booking): array
    {
        return $booking->fresh()->paymentPlan()->map(fn ($row) => [$row['state'], $row['open']])->all();
    }

    public function test_a_plan_is_saved_replaced_and_removed(): void
    {
        $booking = $this->booking();

        $this->save($booking, [
            ['label' => 'Advance', 'amount' => '300', 'due_on' => now()->toDateString()],
            ['label' => '', 'amount' => '', 'due_on' => ''],
            ['label' => 'Balance', 'amount' => '700', 'due_on' => now()->addDays(20)->toDateString()],
        ])->assertSessionHasNoErrors()->assertRedirect(route('bookings.show', $booking));
        $this->assertSame([['today', 300.0], ['upcoming', 700.0]], $this->states($booking));
        $this->followingRedirects()->get(route('bookings.show', $booking))->assertOk()->assertSee(['Due today', 'Remind on WhatsApp', 'wa.me/919845012345']);

        $this->save($booking, [['amount' => '1000', 'due_on' => now()->toDateString()]])->assertSessionHasNoErrors();
        $this->assertSame([['today', 1000.0]], $this->states($booking));

        $this->save($booking, [])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payment_instalments', 0);
        $this->followingRedirects()->get(route('bookings.show', $booking))->assertOk()->assertSee('No due dates agreed yet');
    }

    public function test_wrong_plans_are_refused_and_the_old_one_stays(): void
    {
        $booking = $this->booking(1000, [[400, 5]]);
        $date = now()->toDateString();

        $this->save($booking, [['amount' => '600', 'due_on' => $date], ['amount' => '500', 'due_on' => $date]])->assertSessionHasErrors('instalments');
        $this->save($booking, [['amount' => '600', 'due_on' => '']])->assertSessionHasErrors('instalments.0.due_on');
        $this->save($booking, [['amount' => '-5', 'due_on' => $date]])->assertSessionHasErrors('instalments.0.amount');

        $this->assertSame([['upcoming', 400.0]], $this->states($booking));
    }

    public function test_money_received_settles_the_earliest_date_first(): void
    {
        $booking = $this->booking(1000, [[300, -3], [300, 0], [400, 10]]);
        $this->assertSame([['late', 300.0], ['today', 300.0], ['upcoming', 400.0]], $this->states($booking));

        $payment = $this->pay($booking, 450);
        $this->assertSame([['paid', 0.0], ['today', 150.0], ['upcoming', 400.0]], $this->states($booking));

        $payment->forceFill(['voided_at' => now()])->save();
        $this->assertSame('late', $this->states($booking)[0][0]);
    }

    public function test_a_cancelled_service_lowers_what_is_asked_for(): void
    {
        $booking = $this->booking(600, [[600, 1], [400, 10]]);
        BookingItem::factory()->create(['company_id' => $this->company->id, 'booking_id' => $booking->id, 'sell_price' => 400, 'status' => BookingItemStatus::Cancelled]);

        $this->assertSame([['upcoming', 600.0], ['paid', 0.0]], $this->states($booking));
        $this->followingRedirects()->get(route('bookings.show', $booking))->assertOk()->assertSee('more than the booking total');
    }

    public function test_a_closed_booking_and_another_company_cannot_change_the_plan(): void
    {
        $closed = $this->booking(1000, [[1000, 5]]);
        $closed->forceFill(['status' => BookingStatus::Completed])->save();
        $this->save($closed, [])->assertStatus(422);
        $this->followingRedirects()->get(route('bookings.show', $closed))->assertOk()->assertSee('Payment plan')->assertDontSee('Edit plan');

        $this->save($this->booking(1000, [[1000, 5]], Company::factory()->create()), [])->assertNotFound();
        $this->assertDatabaseCount('payment_instalments', 2);
    }

    public function test_money_adds_up_late_and_soon_amounts(): void
    {
        $late = $this->booking(1000, [[300, -2], [200, 3], [500, 30]]);
        $this->pay($late, 100);
        $this->booking(800, [[800, 7]]);
        $this->booking(500, [[500, 8]]);
        $this->pay($this->booking(400, [[400, -5]]), 400);
        $this->booking(250);
        $this->booking(9999, [[9999, -9]], Company::factory()->create());

        $due = app(PaymentDueService::class)->summary();

        $this->assertSame([200.0, 1], [$due['late'], $due['lateCount']]);
        $this->assertSame([1000.0, 2], [$due['soon'], $due['soonCount']]);
        $this->assertSame([2, 1], [$due['total'], $due['unplanned']]);
        $this->assertSame($late->id, $due['rows']->first()->id);
        $this->get(route('money'))->assertOk()->assertSee(['Customer payments due', 'Remind on WhatsApp', '1 booking with money owed has no due dates']);
    }

    public function test_money_shows_eight_bookings_but_counts_them_all(): void
    {
        foreach (range(1, 10) as $days) {
            $this->booking(100, [[100, -$days]]);
        }

        $due = app(PaymentDueService::class)->summary();

        $this->assertCount(8, $due['rows']);
        $this->assertSame([10, 1000.0], [$due['total'], $due['late']]);
        $this->get(route('money'))->assertOk()->assertSee('Showing the 8 earliest of 10 bookings');
    }

    public function test_money_never_asks_for_more_than_is_owed(): void
    {
        $this->booking(100, [[500, -1]]);

        $this->assertSame(100.0, app(PaymentDueService::class)->summary()['late']);
    }

    public function test_the_sql_due_date_matches_the_one_on_the_page(): void
    {
        $booking = $this->booking(1000, [[300, -3], [300, 2], [400, 10]]);

        foreach ([0, 300, 250, 500] as $amount) {
            if ($amount > 0) {
                $this->pay($booking, $amount);
            }
            $fresh = Booking::query()->selectRaw('bookings.*, '.Booking::nextDueSql().' as next_due')->find($booking->id);
            $expected = $fresh->nextPaymentDue();
            $this->assertSame($expected ? $expected['instalment']->due_on->toDateString() : null, $fresh->next_due ? substr($fresh->next_due, 0, 10) : null);
        }
    }

    public function test_money_is_calm_without_any_plans(): void
    {
        $this->get(route('money'))->assertOk()->assertSee('Nothing is late or due in the next 7 days.');
    }

    public function test_the_dashboard_puts_late_payments_before_unplanned_balances(): void
    {
        $unplanned = $this->booking(5000);
        $late = $this->booking(1000, [[1000, -2]]);

        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder([
            "Collect payment from {$late->customer->name}", 'Payment was due',
            "Collect balance from {$unplanned->customer->name}", 'Trip starts',
        ]);
    }
}
