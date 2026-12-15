<?php

namespace Tests\Feature;

use App\Enums\EnquiryStatus;
use App\Enums\LeadStatus;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Lead;
use App\Models\Trip;
use App\Models\User;
use App\Services\DashboardOperationsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lead and enquiry statuses follow trips, quotations and bookings. */
class SalesStageTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);
    }

    private function lead(array $attributes = []): Lead
    {
        return Lead::factory()->create([
            'company_id' => $this->company->id, 'phone' => '9845012345', 'destination' => 'Goa', 'travel_month' => '2027-02-01', ...$attributes,
        ]);
    }

    private function convert(Lead $lead, array $data = []): Lead
    {
        $this->post(route('leads.convert', $lead), $data)->assertSessionHasNoErrors();

        return $lead->refresh();
    }

    private function planTrip(Enquiry $enquiry): Trip
    {
        $this->post(route('trips.store'), [
            'customer_id' => $enquiry->customer_id, 'enquiry_id' => $enquiry->id, 'destination' => $enquiry->destination,
        ])->assertSessionHasNoErrors();

        return Trip::latest('id')->firstOrFail();
    }

    private function book(Trip $trip): Booking
    {
        $this->post(route('bookings.store'), ['customer_id' => $trip->customer_id, 'trip_id' => $trip->id])->assertSessionHasNoErrors();

        return Booking::latest('id')->firstOrFail();
    }

    public function test_converting_reuses_the_customer_with_the_same_number(): void
    {
        $customer = Customer::factory()->create(['company_id' => $this->company->id, 'phone' => '+91 98450-12345']);
        $lead = $this->lead();

        $this->get(route('leads.show', $lead))->assertOk()->assertSee("Add to {$customer->name}");
        $this->convert($lead);

        $this->assertSame($customer->id, $lead->customer_id);
        $this->assertSame(1, Customer::count());
        $this->assertSame($customer->id, Enquiry::firstOrFail()->customer_id);
    }

    public function test_staff_can_still_create_a_separate_customer_for_a_shared_number(): void
    {
        Customer::factory()->create(['company_id' => $this->company->id, 'phone' => '9845012345']);

        $this->convert($this->lead(), ['new_customer' => 1]);

        $this->assertSame(2, Customer::count());
    }

    public function test_converting_never_matches_other_companies_or_partial_numbers(): void
    {
        $other = Company::factory()->create();
        $stranger = Customer::factory()->create(['company_id' => $other->id, 'phone' => '9845012345']);
        Customer::factory()->create(['company_id' => $this->company->id, 'phone' => '0129845012346']);
        $unrelated = Customer::factory()->create(['company_id' => $this->company->id, 'phone' => '9111111111']);

        $lead = $this->convert($this->lead(), ['customer_id' => $stranger->id]);

        $this->assertNotContains($lead->customer_id, [$stranger->id, $unrelated->id]);
        $this->assertSame($lead->name, $lead->customer->name);

        $short = $this->convert($this->lead(['phone' => '1111111']));
        $this->assertNotSame($unrelated->id, $short->customer_id);
    }

    public function test_a_lead_is_won_only_when_booked_and_reopens_when_that_booking_is_cancelled(): void
    {
        $lead = $this->convert($this->lead());
        $enquiry = $lead->enquiries()->firstOrFail();
        $this->assertSame(LeadStatus::Qualified, $lead->status);
        $this->assertSame(EnquiryStatus::New, $enquiry->status);

        $trip = $this->planTrip($enquiry);
        $this->assertSame(EnquiryStatus::Planning, $enquiry->refresh()->status);
        $this->assertSame(LeadStatus::Qualified, $lead->refresh()->status);

        $booking = $this->book($trip);
        $this->assertSame(EnquiryStatus::Confirmed, $enquiry->refresh()->status);
        $this->assertSame(LeadStatus::Won, $lead->refresh()->status);

        $this->post(route('bookings.cancel', $booking), ['cancellation_reason' => 'Changed plans'])->assertSessionHasNoErrors();
        $this->assertSame(EnquiryStatus::Planning, $enquiry->refresh()->status);
        $this->assertSame(LeadStatus::Qualified, $lead->refresh()->status);
    }

    public function test_cancelling_one_of_two_bookings_keeps_the_win(): void
    {
        $lead = $this->convert($this->lead());
        $trip = $this->planTrip($lead->enquiries()->firstOrFail());
        $first = $this->book($trip);
        $this->book($trip);

        $this->post(route('bookings.cancel', $first), ['cancellation_reason' => 'Duplicate']);

        $this->assertSame(LeadStatus::Won, $lead->refresh()->status);
        $this->assertSame(EnquiryStatus::Confirmed, $lead->enquiries()->first()->status);
    }

    public function test_sending_a_quotation_moves_the_lead_forward(): void
    {
        $lead = $this->convert($this->lead());
        $trip = $this->planTrip($lead->enquiries()->firstOrFail());

        $this->post(route('trips.quotation.store', $trip));
        $version = $trip->refresh()->quotation->versions()->firstOrFail();
        $version->lineItems()->create(['description' => 'Hotel', 'sell_price' => 100]);
        $this->post(route('quotation-versions.send', $version))->assertSessionHasNoErrors();

        $this->assertSame(LeadStatus::QuotationSent, $lead->refresh()->status);
    }

    public function test_a_lead_without_a_destination_follows_the_customers_first_enquiry(): void
    {
        $lead = $this->convert($this->lead(['destination' => null]));
        $this->assertSame(0, Enquiry::count());

        $this->post(route('enquiries.store'), ['customer_id' => $lead->customer_id, 'destination' => 'Bali']);
        $enquiry = Enquiry::firstOrFail();
        $this->assertSame($lead->id, $enquiry->lead_id);

        $this->book($this->planTrip($enquiry));
        $this->assertSame(LeadStatus::Won, $lead->refresh()->status);
    }

    public function test_a_lead_without_an_enquiry_is_won_by_a_direct_booking(): void
    {
        $lead = $this->convert($this->lead(['destination' => null]));

        $this->post(route('bookings.store'), ['trip_mode' => 'new', 'customer_id' => $lead->customer_id, 'destination' => 'Bali']);

        $this->assertSame(LeadStatus::Won, $lead->refresh()->status);
    }

    public function test_a_rough_month_never_becomes_an_exact_date(): void
    {
        $enquiry = $this->convert($this->lead())->enquiries()->firstOrFail();

        $this->assertNull($enquiry->start_date);
        $this->assertSame('February 2027', $enquiry->travelLabel());
        $this->get(route('enquiries.show', $enquiry))->assertSee('February 2027, dates not fixed');
        $this->get(route('enquiries.index'))->assertOk()->assertSee('February 2027');
        $this->get(route('enquiries.edit', $enquiry))->assertOk();
        $this->get(route('trips.create', ['enquiry_id' => $enquiry->getRouteKey()]))->assertSee('the exact dates are still open');
    }

    public function test_losing_an_enquiry_needs_a_reason_and_closes_its_lead(): void
    {
        $lead = $this->convert($this->lead());
        $enquiry = $lead->enquiries()->firstOrFail();

        $this->patch(route('enquiries.lost', $enquiry), [])->assertSessionHasErrors('lost_reason');
        $this->assertSame(EnquiryStatus::New, $enquiry->refresh()->status);

        $this->patch(route('enquiries.lost', $enquiry), ['lost_reason' => 'Too expensive'])->assertSessionHasNoErrors();
        $this->assertSame(EnquiryStatus::Lost, $enquiry->refresh()->status);
        $this->assertSame(LeadStatus::Lost, $lead->refresh()->status);
        $this->assertSame('Too expensive', $lead->lost_reason);
        $this->get(route('enquiries.show', $enquiry))->assertSee('Too expensive');

        // Reopening clears the reason and brings the lead back.
        $this->put(route('enquiries.update', $enquiry), ['destination' => 'Goa', 'status' => 'planning', 'lost_reason' => 'Too expensive']);
        $this->assertNull($enquiry->refresh()->lost_reason);
        $this->assertSame(LeadStatus::Qualified, $lead->refresh()->status);
    }

    public function test_a_lead_stays_open_while_another_enquiry_is_open(): void
    {
        $lead = $this->convert($this->lead());
        $first = $lead->enquiries()->firstOrFail();
        Enquiry::factory()->create(['company_id' => $this->company->id, 'customer_id' => $lead->customer_id, 'lead_id' => $lead->id, 'status' => 'new']);

        $this->patch(route('enquiries.lost', $first), ['lost_reason' => 'Dates']);

        $this->assertSame(LeadStatus::Qualified, $lead->refresh()->status);
    }

    public function test_another_companys_enquiry_cannot_be_marked_lost(): void
    {
        $other = Company::factory()->create();
        $enquiry = Enquiry::factory()->create(['company_id' => $other->id, 'customer_id' => Customer::factory()->create(['company_id' => $other->id])->id]);

        $this->patch(route('enquiries.lost', $enquiry), ['lost_reason' => 'x'])->assertNotFound();
    }

    public function test_a_converted_lead_and_its_enquiry_count_as_one_opportunity(): void
    {
        $this->convert($this->lead());

        $this->assertSame(1, app(DashboardOperationsService::class)->opportunities()['total']);
    }

    public function test_the_sync_command_previews_then_corrects_old_records(): void
    {
        $customer = Customer::factory()->create(['company_id' => $this->company->id]);
        $lead = $this->lead(['status' => 'won', 'customer_id' => $customer->id, 'converted_at' => now()]);
        $make = fn (array $attributes) => ['company_id' => $this->company->id, 'customer_id' => $customer->id, ...$attributes];
        $stale = Enquiry::factory()->create($make(['status' => 'new']));
        $trip = Trip::factory()->create($make(['enquiry_id' => $stale->id]));
        Booking::factory()->create($make(['trip_id' => $trip->id]));
        $unbooked = Enquiry::factory()->create($make(['lead_id' => $lead->id, 'status' => 'new']));

        $this->artisan('app:sync-sales-stages')->expectsOutputToContain('2 would change')->assertSuccessful();
        $this->assertSame(EnquiryStatus::New, $stale->refresh()->status);

        $this->artisan('app:sync-sales-stages', ['--apply' => true])->assertSuccessful();
        $this->assertSame(EnquiryStatus::Confirmed, $stale->refresh()->status);
        $this->assertSame(LeadStatus::Qualified, $lead->refresh()->status);
        $this->assertSame(EnquiryStatus::New, $unbooked->refresh()->status);
    }
}
