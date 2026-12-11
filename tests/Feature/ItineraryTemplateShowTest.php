<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ItineraryTemplate;
use App\Models\ItineraryTemplateDay;
use App\Models\ItineraryTemplateItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItineraryTemplateShowTest extends TestCase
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

    public function test_show_page_displays_days_and_items_in_order(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $template = ItineraryTemplate::factory()->create(['company_id' => $company->id, 'name' => 'Relaxed Goa', 'destination' => 'Goa']);

        $day2 = ItineraryTemplateDay::factory()->create(['company_id' => $company->id, 'itinerary_template_id' => $template->id, 'day_number' => 2]);
        $day1 = ItineraryTemplateDay::factory()->create(['company_id' => $company->id, 'itinerary_template_id' => $template->id, 'day_number' => 1]);
        ItineraryTemplateItem::factory()->create(['company_id' => $company->id, 'itinerary_template_day_id' => $day1->id, 'title' => 'Beach arrival', 'sort_order' => 0]);
        ItineraryTemplateItem::factory()->create(['company_id' => $company->id, 'itinerary_template_day_id' => $day2->id, 'title' => 'Old Goa tour', 'sort_order' => 0]);

        $response = $this->actingAs($user)->get(route('itinerary-templates.show', $template));

        $response->assertOk();
        $response->assertSee('Relaxed Goa');
        $response->assertSeeInOrder(['Day 1', 'Beach arrival', 'Day 2', 'Old Goa tour']);
    }

    public function test_show_page_has_empty_state_for_template_with_no_days(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $template = ItineraryTemplate::factory()->create(['company_id' => $company->id]);

        $response = $this->actingAs($user)->get(route('itinerary-templates.show', $template));

        $response->assertOk()->assertSee('No days added yet');
    }

    public function test_cross_company_template_cannot_be_viewed(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();
        $userA = $this->companyUser($companyA);
        $templateB = ItineraryTemplate::factory()->create(['company_id' => $companyB->id]);

        $response = $this->actingAs($userA)->get(route('itinerary-templates.show', $templateB));

        $response->assertNotFound();
    }

    public function test_index_links_to_show_page(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);
        $template = ItineraryTemplate::factory()->create(['company_id' => $company->id, 'name' => 'Linked Template']);

        $response = $this->actingAs($user)->get(route('itinerary-templates.index'));

        $response->assertOk();
        $response->assertSee(route('itinerary-templates.show', $template), false);
    }

    public function test_index_metrics_reflect_real_counts(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);

        ItineraryTemplate::factory()->create(['company_id' => $company->id, 'destination' => 'Goa', 'is_active' => true]);
        ItineraryTemplate::factory()->create(['company_id' => $company->id, 'destination' => 'Goa', 'is_active' => false]);
        ItineraryTemplate::factory()->create(['company_id' => $company->id, 'destination' => 'Munnar', 'is_active' => true]);

        $response = $this->actingAs($user)->get(route('itinerary-templates.index'));

        $response->assertOk();
        $response->assertViewHas('totalTemplates', 3);
        $response->assertViewHas('activeCount', 2);
        $response->assertViewHas('destinationCount', 2);
    }

    public function test_status_filter_on_index(): void
    {
        $company = Company::factory()->create();
        $user = $this->companyUser($company);

        ItineraryTemplate::factory()->create(['company_id' => $company->id, 'name' => 'Active Template', 'is_active' => true]);
        ItineraryTemplate::factory()->create(['company_id' => $company->id, 'name' => 'Inactive Template', 'is_active' => false]);

        $response = $this->actingAs($user)->get(route('itinerary-templates.index', ['status' => 'active']));

        $response->assertOk()->assertSee('Active Template')->assertDontSee('Inactive Template');
    }
}
