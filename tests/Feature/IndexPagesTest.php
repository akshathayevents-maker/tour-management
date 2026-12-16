<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\LeadStatus;
use App\Enums\SupplierAvailabilityType;
use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\ItineraryTemplate;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\SupplierAvailability;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The list pages promise that every number shown describes exactly the rows
 * it sits beside or links to. These tests hold them to it.
 */
class IndexPagesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo(now()->setTime(12, 0));

        $this->company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);
    }

    private function make(string $model, array $attributes = [])
    {
        // Factories would otherwise place related records in another company.
        if (in_array($model, [Enquiry::class, Trip::class, Booking::class], true)) {
            $attributes['customer_id'] ??= $this->make(Customer::class)->id;
        }
        if ($model === Booking::class) {
            $attributes['trip_id'] ??= $this->make(Trip::class, ['customer_id' => $attributes['customer_id']])->id;
        }

        return $model::factory()->create(['company_id' => $this->company->id, ...$attributes]);
    }

    private function followUp($subject, $dueAt, array $attributes = []): FollowUp
    {
        return $this->make(FollowUp::class, [
            'followupable_type' => $subject::class, 'followupable_id' => $subject->id, 'due_at' => $dueAt, ...$attributes,
        ]);
    }

    public function test_every_index_page_renders_for_a_company_with_no_records(): void
    {
        foreach (['leads', 'enquiries', 'customers', 'follow-ups', 'trips', 'bookings', 'itinerary-templates', 'suppliers'] as $page) {
            $this->get(route("{$page}.index"))->assertOk();
            $this->get(route("{$page}.index", ['q' => 'zzz']))->assertOk()->assertSee('Nothing matches this view');
        }
    }

    public function test_lead_contact_counts_match_the_filters_they_label(): void
    {
        $late = $this->make(Lead::class, ['name' => 'Late Lead', 'status' => LeadStatus::Contacted]);
        $this->followUp($late, now()->subDay());
        $planned = $this->make(Lead::class, ['name' => 'Planned Lead', 'status' => LeadStatus::New]);
        $this->followUp($planned, now()->addDays(3));
        $this->make(Lead::class, ['name' => 'Forgotten Lead', 'status' => LeadStatus::New]);
        $this->make(Lead::class, ['name' => 'Won Lead', 'status' => LeadStatus::Won]);

        $this->get(route('leads.index'))->assertOk()
            ->assertViewHas('totalLeads', 4)->assertViewHas('openLeads', 3)
            ->assertViewHas('overdueCount', 1)->assertViewHas('unplannedCount', 1)
            ->assertViewHas('toContactTotal', 1);

        $this->assertSame(['Late Lead'], $this->get(route('leads.index', ['follow_up' => 'overdue']))->viewData('leads')->pluck('name')->all());
        $this->assertSame(['Forgotten Lead'], $this->get(route('leads.index', ['follow_up' => 'none']))->viewData('leads')->pluck('name')->all());
    }

    public function test_lead_index_query_count_does_not_grow_with_rows(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('leads.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $this->followUp($this->make(Lead::class), now()->addDay());
        $count(); // warms the role and permission cache
        $few = $count();
        foreach (range(1, 12) as $i) {
            $this->followUp($this->make(Lead::class), now()->addDays($i));
        }

        $this->assertSame($few, $count());
    }

    public function test_enquiry_travel_filter_matches_its_count(): void
    {
        $this->make(Enquiry::class, ['destination' => 'Soon Place', 'status' => 'new', 'start_date' => now()->addDays(7)]);
        $this->make(Enquiry::class, ['destination' => 'Later Place', 'status' => 'new', 'start_date' => now()->addDays(8)]);

        $response = $this->get(route('enquiries.index', ['travel' => 'soon']))->assertOk()->assertViewHas('upcomingTravelCount', 1);

        $this->assertSame(['Soon Place'], $response->viewData('enquiries')->pluck('destination')->all());
    }

    public function test_customer_shows_the_nearest_upcoming_trip(): void
    {
        $customer = $this->make(Customer::class);
        foreach ([40, 0, 10] as $days) {
            $this->make(Trip::class, ['customer_id' => $customer->id, 'destination' => "In {$days}", 'start_date' => today()->addDays($days)]);
        }

        $this->assertSame('In 0', $this->get(route('customers.index'))->viewData('customers')->first()->upcomingTrip->destination);
    }

    public function test_follow_up_missed_earlier_today_is_listed_once_as_overdue(): void
    {
        $customer = $this->make(Customer::class);
        $this->followUp($customer, now()->subHours(2));
        $this->followUp($customer, now()->addHours(2));

        $response = $this->get(route('follow-ups.index'))->assertOk();

        $this->assertSame(1, $response->viewData('overdue')->total());
        $this->assertSame(1, $response->viewData('dueToday')->total());
    }

    public function test_follow_up_search_finds_the_person_and_the_place(): void
    {
        $customer = $this->make(Customer::class, ['name' => 'Meera Iyer']);
        $this->followUp($this->make(Trip::class, ['customer_id' => $customer->id, 'destination' => 'Coorg']), now()->addDay());
        $this->followUp($this->make(Lead::class, ['name' => 'Someone Else', 'destination' => 'Goa']), now()->addDay());

        foreach (['Meera', 'Coorg'] as $term) {
            $this->assertSame(1, $this->get(route('follow-ups.index', ['q' => $term]))->viewData('upcoming')->total());
        }
    }

    public function test_trip_attention_lists_a_ready_trip_without_itinerary_however_far_away(): void
    {
        $this->make(Trip::class, ['destination' => 'Far Trip', 'status' => TripStatus::Ready, 'start_date' => now()->addDays(60)]);

        $this->get(route('trips.index'))->assertOk()
            ->assertViewHas('attentionTotal', 1)->assertViewHas('attentionShown', 1)
            ->assertDontSee('All journeys are on track');
    }

    public function test_trips_are_listed_with_the_next_departure_first(): void
    {
        $this->make(Trip::class, ['destination' => 'Past', 'status' => TripStatus::Ready, 'start_date' => now()->subDays(20), 'end_date' => now()->subDays(15)]);
        $this->make(Trip::class, ['destination' => 'Undated', 'status' => TripStatus::Planning, 'start_date' => null, 'end_date' => null]);
        $this->make(Trip::class, ['destination' => 'Cancelled', 'status' => TripStatus::Cancelled, 'start_date' => now()->addDay(), 'end_date' => now()->addDays(2)]);
        $this->make(Trip::class, ['destination' => 'Later', 'status' => TripStatus::Ready, 'start_date' => now()->addDays(9), 'end_date' => now()->addDays(12)]);
        $this->make(Trip::class, ['destination' => 'Next', 'status' => TripStatus::Ready, 'start_date' => now()->addDays(2), 'end_date' => now()->addDays(5)]);

        $this->assertSame(
            ['Next', 'Later', 'Undated', 'Cancelled', 'Past'],
            $this->get(route('trips.index'))->viewData('trips')->pluck('destination')->all(),
        );
    }

    public function test_booking_attention_counts_every_open_balance_and_ranks_the_largest_first(): void
    {
        foreach (range(1, 10) as $i) {
            $this->make(BookingItem::class, ['booking_id' => $this->make(Booking::class, ['status' => BookingStatus::Confirmed])->id, 'sell_price' => $i * 100]);
        }
        $this->make(BookingItem::class, ['booking_id' => $this->make(Booking::class, ['status' => BookingStatus::Completed])->id, 'sell_price' => 950]);
        $this->make(BookingItem::class, ['booking_id' => $this->make(Booking::class, ['status' => BookingStatus::Cancelled])->id, 'sell_price' => 9000]);

        $response = $this->get(route('bookings.index'))->assertOk()->assertViewHas('attentionTotal', 11)->assertSee('See all 11');

        $this->assertSame(
            [1000.0, 950.0, 900.0, 800.0, 700.0, 600.0, 500.0, 400.0],
            $response->viewData('attentionItems')->map(fn ($b) => (float) $b->amountRemaining())->all(),
        );
    }

    public function test_template_destination_filter(): void
    {
        $this->make(ItineraryTemplate::class, ['name' => 'Beach Plan', 'destination' => 'Goa']);
        $this->make(ItineraryTemplate::class, ['name' => 'Tea Plan', 'destination' => 'Munnar']);

        $this->get(route('itinerary-templates.index', ['destination' => 'Goa']))->assertOk()->assertSee('Beach Plan')->assertDontSee('Tea Plan');
    }

    public function test_supplier_availability_groups_add_up_to_the_active_total(): void
    {
        foreach ([true, false] as $active) {
            $supplier = $this->make(Supplier::class, ['is_active' => $active]);
            $this->make(SupplierAvailability::class, [
                'supplier_id' => $supplier->id, 'type' => SupplierAvailabilityType::Unavailable,
                'starts_on' => today()->toDateString(), 'ends_on' => today()->toDateString(),
            ]);
        }
        $this->make(Supplier::class, ['is_active' => true]);

        $this->get(route('suppliers.index'))->assertOk()
            ->assertViewHas('activeSuppliers', 2)->assertViewHas('notAvailableCount', 1)->assertViewHas('openCount', 1);
    }

    public function test_a_cancelled_booking_shows_nothing_due_everywhere(): void
    {
        $enquiry = $this->make(Enquiry::class);
        $trip = $this->make(Trip::class, ['customer_id' => $enquiry->customer_id, 'enquiry_id' => $enquiry->id]);
        $booking = $this->make(Booking::class, ['customer_id' => $enquiry->customer_id, 'trip_id' => $trip->id, 'status' => BookingStatus::Confirmed]);
        $this->make(BookingItem::class, ['booking_id' => $booking->id, 'sell_price' => 7321]);

        $this->get(route('bookings.index'))->assertSee('<span class="ix-owe">7,321</span>', false);
        $this->get(route('enquiries.show', $enquiry))->assertSee('7,321.00 due');

        $booking->update(['status' => BookingStatus::Cancelled]);

        $this->get(route('bookings.index'))->assertSee('Nothing due')->assertDontSee('<span class="ix-owe">', false);
        $this->get(route('enquiries.show', $enquiry))->assertSee('Nothing due')->assertDontSee('7,321.00 due');
        $this->followingRedirects()->get(route('bookings.show', $booking))->assertSee('Nothing due')->assertDontSee('7,321.00 due');
        $this->get(route('dashboard'))->assertSee('Nothing due')->assertDontSee('7,321 due');
    }
}
