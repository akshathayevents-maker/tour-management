<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\EnquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\QuotationVersionStatus;
use App\Enums\TripStatus;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Trip;
use App\Models\User;
use App\Services\TripJourneyService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The lead, enquiry, quotation and trip pages: how far it has come, and what to do next. */
class TripJourneyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Enquiry $enquiry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('company_user');
        $this->actingAs($user);

        $this->customer = Customer::factory()->create(['company_id' => $this->company->id]);
        $this->enquiry = Enquiry::factory()->create([
            'company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'destination' => 'Munnar',
            'status' => EnquiryStatus::Planning, 'budget' => 10000, 'start_date' => today()->addDays(20), 'end_date' => today()->addDays(22),
        ]);
    }

    private function trip(array $attributes = []): Trip
    {
        return Trip::factory()->create([
            'company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'enquiry_id' => $this->enquiry->id,
            'destination' => 'Munnar', 'start_date' => today()->addDays(20), 'end_date' => today()->addDays(22),
            'status' => TripStatus::Planning, ...$attributes,
        ]);
    }

    private function quote(Trip $trip, QuotationVersionStatus $status, array $attributes = [], float $price = 12500)
    {
        $quotation = $trip->quotation()->firstOrCreate([]);
        $version = $quotation->versions()->create(['version_number' => $quotation->versions()->count() + 1, 'status' => $status, ...$attributes]);
        $version->lineItems()->create(['description' => 'Stay', 'sell_price' => $price]);

        return $version;
    }

    private function journey(?Trip $trip): array
    {
        return app(TripJourneyService::class)->for($this->enquiry->fresh(), $trip?->fresh());
    }

    private function states(?Trip $trip): array
    {
        return collect($this->journey($trip)['steps'])->pluck('state', 'label')->all();
    }

    public function test_next_step_follows_the_quotation(): void
    {
        $this->assertSame('Book now', $this->journey(null)['next']['label']);
        $this->assertSame('Start planning', $this->journey(null)['next']['other']['label']);

        $trip = $this->trip();
        $this->assertSame('Create quotation', $this->journey($trip)['next']['label']);

        $version = $this->quote($trip, QuotationVersionStatus::Draft);
        $this->assertSame('Send quotation V1', $this->journey($trip)['next']['title']);

        $version->update(['status' => QuotationVersionStatus::Sent, 'sent_at' => now(), 'valid_until' => today()]);
        $this->assertSame('Waiting for their answer', $this->journey($trip)['next']['title']);
        $this->assertSame(['Enquired' => 'done', 'Planned' => 'done', 'Quotation sent' => 'done', 'Booked' => 'current', 'Travelled' => 'todo'], $this->states($trip));

        $version->update(['valid_until' => today()->subDay()]);
        $this->assertSame('Quotation V1 has expired', $this->journey($trip)['next']['title']);

        $version->update(['status' => QuotationVersionStatus::Rejected]);
        $this->assertSame('They said no to V1', $this->journey($trip)['next']['title']);

        $version->update(['status' => QuotationVersionStatus::Accepted]);
        $next = $this->journey($trip)['next'];
        $this->assertSame('Create booking', $next['label']);
        $this->post($next['url'])->assertRedirect();
        $this->assertSame(1, $trip->bookings()->count());
        $this->assertSame('Get the booking ready', $this->journey($trip)['next']['title']);
    }

    public function test_booking_without_a_quotation_skips_that_step(): void
    {
        $trip = $this->trip();
        $booking = Booking::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'trip_id' => $trip->id, 'status' => BookingStatus::Confirmed]);

        $this->assertSame(['Enquired' => 'done', 'Planned' => 'done', 'Quotation sent' => 'skipped', 'Booked' => 'done', 'Travelled' => 'current'], $this->states($trip));

        $booking->update(['status' => BookingStatus::Cancelled]);
        $this->assertSame('The booking was cancelled', $this->journey($trip)['next']['title']);
        $this->get(route('trips.show', $trip))->assertOk()->assertSee(['Book again', 'Nothing due']);
    }

    public function test_closed_records_have_nothing_to_do_next(): void
    {
        $this->enquiry->update(['status' => EnquiryStatus::Lost, 'lost_reason' => 'Chose another agency']);
        $next = $this->journey(null)['next'];
        $this->assertNull($next['label']);
        $this->assertSame('Chose another agency', $next['text']);
        $this->get(route('enquiries.show', $this->enquiry))->assertOk()->assertSee('Chose another agency')->assertDontSee('Start planning');

        $this->enquiry->update(['status' => EnquiryStatus::Planning, 'lost_reason' => null]);
        $this->assertSame('This trip was cancelled', $this->journey($this->trip(['status' => TripStatus::Cancelled]))['next']['title']);
    }

    public function test_enquiry_page_shows_gaps_and_a_price_over_budget(): void
    {
        $this->enquiry->update(['hotel_category' => '4 star', 'meal_plan' => null, 'transport_required' => null]);
        $this->quote($this->trip(), QuotationVersionStatus::Sent, ['sent_at' => now()]);

        $this->get(route('enquiries.show', $this->enquiry))->assertOk()
            ->assertSee(['3 days', '2 nights', '4 star', 'Not asked yet', 'meals and transport', '2,500 over budget', '12,500.00']);
    }

    public function test_trip_page_lists_every_quotation_version_and_what_is_ready(): void
    {
        $trip = $this->trip(['travellers_count' => 2]);
        $this->quote($trip, QuotationVersionStatus::Rejected, [], 15000);
        $this->quote($trip, QuotationVersionStatus::Sent, ['sent_at' => now()], 9000);
        $itinerary = $trip->itinerary()->create([]);
        $itinerary->days()->create(['day_number' => 1])->items()->create(['title' => 'Boat ride', 'time' => '09:30', 'sort_order' => 0]);
        $itinerary->days()->create(['day_number' => 2]);

        $this->get(route('trips.show', $trip))->assertOk()
            ->assertSee(['1 of 3 days planned', 'Boat ride', '9:30 AM', today()->addDays(21)->format('D j M'), 'Quotation V1', 'Quotation V2', '15,000.00', '9,000.00', 'Book without waiting']);
    }

    public function test_adding_an_activity_returns_to_that_day_ready_for_the_next_one(): void
    {
        $trip = $this->trip();
        $day = $trip->itinerary()->create([])->days()->create(['day_number' => 1]);

        $this->post(route('itinerary-items.store', $day), ['title' => 'Tea factory', 'time' => '10:00'])
            ->assertRedirect(route('trips.show', $trip)."#day-{$day->id}")
            ->assertSessionHas('adding_to_day', $day->id);
        $this->get(route('trips.show', $trip))->assertSee(['Tea factory', 'autofocus'], false);
    }

    public function test_long_follow_up_lists_are_capped_but_counted_in_full(): void
    {
        $trip = $this->trip();
        FollowUp::factory()->count(23)->create(['company_id' => $this->company->id, 'followupable_type' => $trip->getMorphClass(), 'followupable_id' => $trip->id, 'due_at' => now()->addDay()]);

        $this->get(route('trips.show', $trip))->assertOk()->assertSee('Showing 20 of 23 waiting');
    }

    private function lead(array $attributes = []): Lead
    {
        return Lead::factory()->create([
            'company_id' => $this->company->id, 'name' => 'Kavya', 'phone' => '9811122233',
            'status' => LeadStatus::New, 'destination' => 'Hampi', ...$attributes,
        ]);
    }

    public function test_lead_page_guides_from_the_first_call_to_the_enquiry(): void
    {
        $lead = $this->lead(['budget' => null]);
        $this->get(route('leads.show', $lead))->assertOk()
            ->assertSee(['Call Kavya', 'Mark as contacted', 'Convert to customer', 'Still to ask', 'Their budget']);

        $lead->update(['status' => LeadStatus::Contacted]);
        $this->get(route('leads.show', $lead))->assertOk()->assertSee('Also opens an enquiry for Hampi')->assertDontSee('Mark as contacted');

        $this->post(route('leads.convert', $lead))->assertRedirect();
        $enquiry = $lead->enquiries()->firstOrFail();
        $this->get(route('leads.show', $lead))->assertOk()
            ->assertSee(['What came of it', 'Open enquiry', route('enquiries.show', $enquiry)])
            ->assertDontSee(['Mark as lost', 'Still to ask']);
    }

    public function test_mark_as_contacted_keeps_everything_else_on_the_lead(): void
    {
        $lead = $this->lead(['budget' => 25000, 'travellers_count' => 3, 'notes' => 'Window seat', 'travel_month' => '2027-02-01']);
        $html = $this->get(route('leads.show', $lead))->getContent();

        // Send exactly what the button on the page would send.
        $form = str($html)->before('Mark as contacted')->afterLast('<form')->value();
        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $form, $fields);
        $this->post(route('leads.update', $lead), array_combine($fields[1], array_map('html_entity_decode', $fields[2])))->assertSessionHasNoErrors();

        $fresh = $lead->fresh();
        $this->assertSame(LeadStatus::Contacted, $fresh->status);
        $this->assertSame(['25000.00', 3, 'Window seat', '2027-02-01'], [$fresh->budget, $fresh->travellers_count, $fresh->notes, $fresh->travel_month->toDateString()]);
    }

    public function test_quotation_page_shows_profit_budget_and_the_right_answer_buttons(): void
    {
        $version = $this->quote($this->trip(['travellers_count' => 4]), QuotationVersionStatus::Draft);
        $version->lineItems()->first()->update(['cost' => 9000]);
        $page = fn () => $this->get(route('quotation-versions.show', $version))->assertOk();

        $page()->assertSee(['2,500 over their budget', '3,125.00', '3,500.00', 'Mark as sent', 'Add item'])->assertDontSee('They said yes');

        $version->update(['status' => QuotationVersionStatus::Sent, 'sent_at' => now()]);
        $page()->assertSee(['They said yes', 'They said no', 'Prices are locked'])->assertDontSee('Add item');

        $version->update(['valid_until' => today()->subDay()]);
        $page()->assertSee(['V1 has expired', 'Make a new version'])->assertDontSee('They said yes');
    }

    public function test_quotation_page_warns_when_costs_are_missing_on_some_items(): void
    {
        $version = $this->quote($this->trip(), QuotationVersionStatus::Draft);
        $version->lineItems()->first()->update(['cost' => 9000]);
        $version->lineItems()->create(['description' => 'Cab', 'sell_price' => 2000]);

        $this->get(route('quotation-versions.show', $version))->assertSee('Cost missing on 1 item');
    }

    public function test_an_older_version_points_to_the_accepted_one(): void
    {
        $trip = $this->trip();
        $old = $this->quote($trip, QuotationVersionStatus::Superseded);
        $this->quote($trip, QuotationVersionStatus::Accepted);

        $this->get(route('quotation-versions.show', $old))->assertOk()->assertSee(['V1 is an older version', 'Open V2']);
    }

    public function test_an_accepted_version_does_not_offer_a_second_booking(): void
    {
        $trip = $this->trip();
        Booking::factory()->create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'trip_id' => $trip->id, 'status' => BookingStatus::Confirmed]);
        $version = $this->quote($trip, QuotationVersionStatus::Accepted);

        $this->get(route('quotation-versions.show', $version))->assertOk()->assertSee(['This trip is already booked', 'Open booking'])->assertDontSee('Create booking');
    }
}
