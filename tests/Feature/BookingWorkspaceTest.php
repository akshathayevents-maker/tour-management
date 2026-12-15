<?php

namespace Tests\Feature;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function companyUser(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_user');

        return $user;
    }

    public function test_outstanding_balance_total_sums_correctly_across_bookings(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        $tripA = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $bookingA = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $tripA->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingA->id, 'sell_price' => 10000]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingA->id, 'amount' => 4000]);

        $tripB = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $bookingB = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $tripB->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingB->id, 'sell_price' => 5000]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingB->id, 'amount' => 5000]);

        $response = $this->actingAs($user)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertViewHas('outstandingBalanceTotal', 6000.0);
        $response->assertViewHas('outstandingBalanceCount', 1);
    }

    public function test_voided_payment_excluded_from_outstanding_balance(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 10000]);
        CustomerPayment::factory()->create([
            'company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 10000,
            'voided_at' => now(), 'voided_reason' => 'Duplicate',
        ]);

        $response = $this->actingAs($user)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertViewHas('outstandingBalanceTotal', 10000.0);
    }

    public function test_balance_filter_shows_only_bookings_with_outstanding_amount(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        $tripPaid = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Paid Destination']);
        $bookingPaid = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $tripPaid->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingPaid->id, 'sell_price' => 5000]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingPaid->id, 'amount' => 5000]);

        $tripDue = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Due Destination']);
        $bookingDue = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $tripDue->id]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingDue->id, 'sell_price' => 8000]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $bookingDue->id, 'amount' => 2000]);

        $response = $this->actingAs($user)->get(route('bookings.index', ['balance' => 'outstanding']));

        $response->assertOk()->assertSee('Due Destination')->assertDontSee('Paid Destination');
    }

    public function test_needs_attention_lists_only_confirmed_bookings_with_balance(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Owing Customer']);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Lakshadweep']);
        $booking = Booking::factory()->create([
            'company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id, 'status' => BookingStatus::Confirmed,
        ]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 20000]);
        CustomerPayment::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'amount' => 5000]);

        $response = $this->actingAs($user)->get(route('bookings.index'));

        $response->assertOk()
            ->assertSee('Needs your attention (1)')
            ->assertSee('Owing Customer')
            ->assertSee('Lakshadweep');
    }

    public function test_needs_attention_shows_empty_state_when_all_paid(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);

        $response = $this->actingAs($user)->get(route('bookings.index'));

        $response->assertOk()->assertSee('No outstanding balances');
    }

    public function test_pending_supplier_items_count_only_counts_confirmed_bookings(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        $confirmedTrip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $confirmedBooking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $confirmedTrip->id, 'status' => BookingStatus::Confirmed]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $confirmedBooking->id, 'status' => BookingItemStatus::Pending]);

        $cancelledTrip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $cancelledBooking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $cancelledTrip->id, 'status' => BookingStatus::Cancelled]);
        BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $cancelledBooking->id, 'status' => BookingItemStatus::Pending]);

        $response = $this->actingAs($user)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertViewHas('pendingSupplierItemsCount', 1);
    }

    public function test_search_matches_customer_phone_destination_and_booking_id(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $target = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Target Traveller', 'phone' => '9900011122']);
        $other = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Other Traveller']);
        $tripA = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $target->id, 'destination' => 'Spiti Valley']);
        $bookingA = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $target->id, 'trip_id' => $tripA->id]);
        $tripB = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $other->id, 'destination' => 'Goa']);
        Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $other->id, 'trip_id' => $tripB->id]);

        $this->actingAs($user)->get(route('bookings.index', ['q' => 'Target Traveller']))
            ->assertSee('Target Traveller')->assertDontSee('Other Traveller');

        $this->actingAs($user)->get(route('bookings.index', ['q' => '9900011122']))
            ->assertSee('Target Traveller')->assertDontSee('Other Traveller');

        $this->actingAs($user)->get(route('bookings.index', ['q' => 'Spiti Valley']))
            ->assertSee('Target Traveller')->assertDontSee('Other Traveller');

        // Not assertDontSee('Other Traveller') here — a short numeric query
        // also legitimately matches via the phone LIKE clause if another
        // customer's factory-random phone happens to contain those digits;
        // that's correct fuzzy-search behaviour, not a bug to assert against.
        $this->actingAs($user)->get(route('bookings.index', ['q' => (string) $bookingA->number]))
            ->assertSee('Target Traveller');
    }

    public function test_cross_company_bookings_never_leak(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $userA = $this->companyUser($companyA);

        $customerB = Customer::factory()->create(['company_id' => $companyB->id, 'name' => 'Other Co Customer']);
        $tripB = Trip::factory()->create(['company_id' => $companyB->id, 'customer_id' => $customerB->id, 'destination' => 'Secret Resort']);
        $bookingB = Booking::factory()->create(['company_id' => $companyB->id, 'customer_id' => $customerB->id, 'trip_id' => $tripB->id]);
        BookingItem::factory()->create(['company_id' => $companyB->id, 'booking_id' => $bookingB->id, 'sell_price' => 50000]);

        $response = $this->actingAs($userA)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertDontSee('Other Co Customer')->assertDontSee('Secret Resort');
        $response->assertViewHas('totalBookings', 0);
        $response->assertViewHas('outstandingBalanceTotal', 0.0);
    }

    public function test_index_query_count_does_not_scale_with_booking_count(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        foreach (range(1, 3) as $i) {
            $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
            $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
            BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 1000]);
        }
        \DB::enableQueryLog();
        $this->actingAs($user)->get(route('bookings.index'))->assertOk();
        $small = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        \DB::flushQueryLog();

        foreach (range(1, 17) as $i) {
            $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
            $booking = Booking::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'trip_id' => $trip->id]);
            BookingItem::factory()->create(['company_id' => $company->id, 'booking_id' => $booking->id, 'sell_price' => 1000]);
        }
        \DB::enableQueryLog();
        $this->actingAs($user)->get(route('bookings.index'))->assertOk();
        $large = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        // The old view loaded bookings without eager-loading items/payments,
        // and totalSellPrice()/amountRemaining() lazy-load those per row —
        // a textbook N+1. Query count must stay roughly flat as rows grow.
        $this->assertLessThanOrEqual(8, abs($large - $small));
    }
}
