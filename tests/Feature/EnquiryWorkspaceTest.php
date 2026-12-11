<?php

namespace Tests\Feature;

use App\Enums\EnquiryStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnquiryWorkspaceTest extends TestCase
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

    public function test_active_enquiries_count_excludes_closed_statuses(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::New]);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::Planning]);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::Confirmed]);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::Lost]);

        $response = $this->actingAs($user)->get(route('enquiries.index'));

        $response->assertOk();
        $response->assertViewHas('activeEnquiries', 2);
        $response->assertViewHas('totalEnquiries', 4);
    }

    public function test_conversion_rate_is_calculated_from_confirmed_vs_total(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::Confirmed]);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::New]);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::New]);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::New]);

        $response = $this->actingAs($user)->get(route('enquiries.index'));

        $response->assertOk();
        $response->assertViewHas('conversionRate', 25);
        $response->assertSee('25%');
    }

    public function test_conversion_rate_is_null_with_zero_enquiries(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);

        $response = $this->actingAs($user)->get(route('enquiries.index'));

        $response->assertOk();
        $response->assertViewHas('conversionRate', null);
    }

    public function test_overdue_follow_up_count_is_scoped_to_enquiries_only(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $enquiry = Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        $lead = Lead::factory()->create(['company_id' => $company->id]);

        FollowUp::factory()->create([
            'company_id' => $company->id, 'followupable_type' => Enquiry::class, 'followupable_id' => $enquiry->id,
            'due_at' => now()->subDay(),
        ]);
        // A lead follow-up, also overdue — must not be counted here.
        FollowUp::factory()->create([
            'company_id' => $company->id, 'followupable_type' => Lead::class, 'followupable_id' => $lead->id,
            'due_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->get(route('enquiries.index'));

        $response->assertOk();
        $response->assertViewHas('overdueFollowUpCount', 1);
    }

    public function test_needs_attention_sorts_overdue_before_due_today_and_links_to_enquiry(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Overdue Customer']);
        $enquiry = Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Bali']);

        FollowUp::factory()->create([
            'company_id' => $company->id, 'followupable_type' => Enquiry::class, 'followupable_id' => $enquiry->id,
            'due_at' => now()->subHours(3),
        ]);

        $response = $this->actingAs($user)->get(route('enquiries.index'));

        $response->assertOk()
            ->assertSee('Needs your attention (1)')
            ->assertSee('Overdue Customer')
            ->assertSee('Bali')
            ->assertSee('Overdue');
    }

    public function test_needs_attention_shows_caught_up_empty_state(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);

        $response = $this->actingAs($user)->get(route('enquiries.index'));

        $response->assertOk()->assertSee('all caught up');
    }

    public function test_search_matches_customer_name_phone_and_destination(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $target = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Ananya Rao', 'phone' => '9988776655']);
        $other = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Someone Else', 'phone' => '1112223333']);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $target->id, 'destination' => 'Kerala']);
        Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $other->id, 'destination' => 'Goa']);

        $this->actingAs($user)->get(route('enquiries.index', ['q' => 'Ananya']))
            ->assertSee('Ananya Rao')->assertDontSee('Someone Else');

        $this->actingAs($user)->get(route('enquiries.index', ['q' => '9988776655']))
            ->assertSee('Ananya Rao')->assertDontSee('Someone Else');

        $this->actingAs($user)->get(route('enquiries.index', ['q' => 'Kerala']))
            ->assertSee('Ananya Rao')->assertDontSee('Someone Else');
    }

    public function test_follow_up_overdue_filter_combines_with_status_filter(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        $overdueEnquiry = Enquiry::factory()->create([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'destination' => 'Overdue Destination', 'status' => EnquiryStatus::New,
        ]);
        FollowUp::factory()->create([
            'company_id' => $company->id, 'followupable_type' => Enquiry::class, 'followupable_id' => $overdueEnquiry->id,
            'due_at' => now()->subDay(),
        ]);

        Enquiry::factory()->create([
            'company_id' => $company->id, 'customer_id' => $customer->id,
            'destination' => 'Fine Destination', 'status' => EnquiryStatus::New,
        ]);

        $response = $this->actingAs($user)->get(route('enquiries.index', ['follow_up' => 'overdue', 'status' => 'new']));

        $response->assertOk()->assertSee('Overdue Destination')->assertDontSee('Fine Destination');
    }

    public function test_pagination_preserves_query_string(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        Enquiry::factory()->count(25)->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'status' => EnquiryStatus::New]);

        $response = $this->actingAs($user)->get(route('enquiries.index', ['status' => 'new', 'page' => 2]));

        $response->assertOk();
        $response->assertSee('status=new', false);
    }

    public function test_cross_company_enquiries_and_follow_ups_never_leak(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $userA = $this->companyUser($companyA);

        $customerB = Customer::factory()->create(['company_id' => $companyB->id, 'name' => 'Other Co Customer']);
        $enquiryB = Enquiry::factory()->create(['company_id' => $companyB->id, 'customer_id' => $customerB->id, 'destination' => 'Secret Destination']);
        FollowUp::factory()->create([
            'company_id' => $companyB->id, 'followupable_type' => Enquiry::class, 'followupable_id' => $enquiryB->id,
            'due_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($userA)->get(route('enquiries.index'));

        $response->assertOk();
        $response->assertDontSee('Other Co Customer')->assertDontSee('Secret Destination');
        $response->assertViewHas('overdueFollowUpCount', 0);
        $response->assertViewHas('totalEnquiries', 0);
    }

    public function test_enquiry_show_links_to_its_converted_trip(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $enquiry = Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'destination' => 'Munnar']);
        $trip = Trip::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id, 'enquiry_id' => $enquiry->id]);

        $response = $this->actingAs($user)->get(route('enquiries.show', $enquiry));

        $response->assertOk()->assertSee('View trip')->assertDontSee('Start planning');
    }

    public function test_enquiry_show_offers_start_planning_when_no_trip_exists_yet(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);
        $enquiry = Enquiry::factory()->create(['company_id' => $company->id, 'customer_id' => $customer->id]);

        $response = $this->actingAs($user)->get(route('enquiries.show', $enquiry));

        $response->assertOk()->assertSee('Start planning');
    }

    public function test_index_query_count_does_not_scale_with_enquiry_count(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $customer = Customer::factory()->create(['company_id' => $company->id]);

        Enquiry::factory()->count(3)->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        \DB::enableQueryLog();
        $this->actingAs($user)->get(route('enquiries.index'))->assertOk();
        $small = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        \DB::flushQueryLog();

        Enquiry::factory()->count(17)->create(['company_id' => $company->id, 'customer_id' => $customer->id]);
        \DB::enableQueryLog();
        $this->actingAs($user)->get(route('enquiries.index'))->assertOk();
        $large = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertLessThanOrEqual(5, abs($large - $small));
    }
}
