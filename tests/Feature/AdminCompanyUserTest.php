<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCompanyUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create(['company_id' => null]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function companyAdmin(Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('company_admin');

        return $user;
    }

    public function test_companies_search_filters_by_name(): void
    {
        Company::factory()->create(['name' => 'Smoke Co']);
        Company::factory()->create(['name' => 'Unrelated Tours']);

        $this->actingAs($this->superAdmin())
            ->get(route('admin.companies.index', ['q' => 'Smoke']))
            ->assertOk()
            ->assertSee('Smoke Co')
            ->assertDontSee('Unrelated Tours');
    }

    public function test_companies_index_paginates(): void
    {
        Company::factory()->count(25)->create();

        $response = $this->actingAs($this->superAdmin())
            ->get(route('admin.companies.index'));

        $response->assertOk();
        $this->assertCount(20, $response->viewData('companies'));
        $this->assertSame(25, $response->viewData('companies')->total());
    }

    public function test_users_search_filters_by_name_and_email(): void
    {
        $company = Company::factory()->create();
        $match = User::factory()->create(['company_id' => $company->id, 'name' => 'Priya Sharma', 'email' => 'priya@example.com']);
        $other = User::factory()->create(['company_id' => $company->id, 'name' => 'Someone Else', 'email' => 'someone@example.com']);

        $response = $this->actingAs($this->superAdmin())
            ->get(route('admin.users.index', ['q' => 'priya']));

        $response->assertOk()
            ->assertSee($match->email)
            ->assertDontSee($other->email);
    }

    public function test_users_index_paginates(): void
    {
        $company = Company::factory()->create();
        $superAdmin = $this->superAdmin();
        User::factory()->count(25)->create(['company_id' => $company->id]);

        $response = $this->actingAs($superAdmin)
            ->get(route('admin.users.index'));

        $response->assertOk();
        $this->assertCount(20, $response->viewData('users'));
        // Super admin's own account is also a User row and appears in its own listing.
        $this->assertSame(26, $response->viewData('users')->total());
    }

    public function test_role_label_is_presentation_only_and_does_not_change_underlying_role(): void
    {
        $company = Company::factory()->create();
        $admin = $this->companyAdmin($company);

        $response = $this->actingAs($this->superAdmin())
            ->get(route('admin.users.index'));

        $response->assertOk()->assertSee('Company Admin');
        $this->assertTrue($admin->fresh()->hasRole('company_admin'));
    }

    public function test_super_admin_can_toggle_company_active_state(): void
    {
        $company = Company::factory()->create(['is_active' => true]);

        $this->actingAs($this->superAdmin())
            ->patch(route('admin.companies.toggle-active', $company))
            ->assertRedirect();

        $this->assertFalse($company->fresh()->is_active);
    }

    public function test_company_admin_can_toggle_own_company_user_active_state(): void
    {
        $company = Company::factory()->create();
        $admin = $this->companyAdmin($company);
        $staff = User::factory()->create(['company_id' => $company->id, 'is_active' => true]);
        $staff->assignRole('company_user');

        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-active', $staff))
            ->assertRedirect();

        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_company_admin_cannot_toggle_super_admin_company_state(): void
    {
        $company = Company::factory()->create();
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->patch(route('admin.companies.toggle-active', $company))
            ->assertForbidden();
    }

    public function test_each_company_has_one_toggle_control(): void
    {
        $company = Company::factory()->create(['is_active' => true]);

        $response = $this->actingAs($this->superAdmin())->get(route('admin.companies.index'))->assertOk();

        $this->assertSame(1, substr_count($response->getContent(), route('admin.companies.toggle-active', $company)));
    }

    public function test_each_user_has_one_toggle_control_except_yourself(): void
    {
        $company = Company::factory()->create();
        $staff = User::factory()->create(['company_id' => $company->id, 'is_active' => true]);
        $me = $this->superAdmin();

        $response = $this->actingAs($me)->get(route('admin.users.index'))->assertOk()->assertSee('(you)');

        $this->assertSame(1, substr_count($response->getContent(), route('admin.users.toggle-active', $staff)));
        $response->assertDontSee(route('admin.users.toggle-active', $me));
    }

    public function test_nobody_can_deactivate_their_own_account(): void
    {
        $admin = $this->companyAdmin(Company::factory()->create());

        $this->actingAs($admin)->from(route('admin.users.index'))
            ->patch(route('admin.users.toggle-active', $admin))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('warning');

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_user_counts_cover_the_whole_company_whatever_the_filter_or_page(): void
    {
        $company = Company::factory()->create();
        $admin = $this->companyAdmin($company);
        User::factory()->count(24)->create(['company_id' => $company->id]);
        User::factory()->count(3)->create(['company_id' => $company->id, 'is_active' => false]);
        User::factory()->count(5)->create(['company_id' => Company::factory()->create()->id]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'inactive']))->assertOk();

        $this->assertSame(3, $response->viewData('users')->total());
        $this->assertSame(28, $response->viewData('totalUsers'));
        $this->assertSame(25, $response->viewData('activeUsers'));
        $this->get(route('admin.users.index'))->assertSee('Showing 1 to 20 of 28');
    }

    public function test_company_list_filters_by_status_and_counts_people(): void
    {
        $on = Company::factory()->create(['name' => 'Open Tours']);
        Company::factory()->create(['name' => 'Closed Tours', 'is_active' => false]);
        User::factory()->count(2)->create(['company_id' => $on->id]);
        User::factory()->create(['company_id' => $on->id, 'is_active' => false]);
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.companies.index', ['status' => 'active']))->assertOk()
            ->assertSee(['Open Tours', '2 active', '1 inactive'])->assertDontSee('Closed Tours');
        $this->get(route('admin.companies.index', ['status' => 'inactive']))->assertOk()
            ->assertSee(['Closed Tours', 'Add the first user'])->assertDontSee('Open Tours');
        $this->get(route('admin.companies.index', ['q' => 'nothing like this']))->assertOk()
            ->assertSee('Nothing matches this view')->assertDontSee('No companies yet');
    }

    public function test_first_company_gets_a_real_empty_state(): void
    {
        $this->actingAs($this->superAdmin())->get(route('admin.companies.index'))->assertOk()
            ->assertSee('No companies yet')->assertDontSee('Nothing matches this view');
    }

    public function test_confirm_question_survives_an_apostrophe_in_the_name(): void
    {
        $company = Company::factory()->create(['name' => "O'Hara Travel"]);
        User::factory()->create(['company_id' => $company->id, 'name' => "Sam O'Reilly"]);
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.companies.index'))->assertSee('O\\u0027Hara Travel', false);
        $this->get(route('admin.users.index'))->assertSee('Sam O\\u0027Reilly', false);
    }

    public function test_company_phone_can_be_saved_and_is_shown_on_the_edit_page(): void
    {
        $company = Company::factory()->create(['phone' => null]);

        $this->actingAs($this->superAdmin())
            ->put(route('admin.companies.update', $company), ['name' => 'Renamed Tours', 'phone' => '+91 98400 00000'])
            ->assertRedirect(route('admin.companies.index'));

        $this->assertSame('+91 98400 00000', $company->fresh()->phone);
        $this->get(route('admin.companies.edit', $company))->assertOk()->assertSee(['Renamed Tours', '+91 98400 00000']);
    }

    public function test_add_user_page_offers_company_and_role_only_to_the_platform_admin(): void
    {
        $company = Company::factory()->create(['name' => 'Picked Tours']);

        $this->actingAs($this->superAdmin())->get(route('admin.users.create', ['company' => $company->id]))->assertOk()
            ->assertSee('<option value="'.$company->id.'" selected>', false)->assertSee('Company admin');
        $this->actingAs($this->companyAdmin($company))->get(route('admin.users.create'))->assertOk()
            ->assertDontSee('name="company_id"', false)->assertSee('name="role" value="company_user"', false);
    }
}
