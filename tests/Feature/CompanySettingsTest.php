<?php

namespace Tests\Feature;

use App\Enums\QuotationVersionStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\QuotationVersion;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** A company's admin edits its contact details and standard quotation terms. */
class CompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Blue Sail Travels', 'phone' => null, 'email' => null]);
        $this->actingAs($this->user('company_admin'));
    }

    private function user(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create(['company_id' => $role === 'super_admin' ? null : ($companyId ?? $this->company->id)]);
        $user->assignRole($role);

        return $user;
    }

    private function save(array $data = []): TestResponse
    {
        return $this->put(route('company-settings.update'), ['phone' => '98450 12345', 'email' => 'hello@example.test', 'address' => "12 Lake Road\nKochi", 'quotation_terms' => 'Half in advance', ...$data]);
    }

    private function trip(): Trip
    {
        $own = ['company_id' => $this->company->id];

        return Trip::factory()->create([...$own, 'customer_id' => Customer::factory()->create($own)->id]);
    }

    public function test_the_admin_saves_settings_and_only_those(): void
    {
        $this->get(route('company-settings.edit'))->assertOk()->assertSee(['Blue Sail Travels', 'Standard quotation terms']);

        $this->save(['name' => 'Renamed', 'is_active' => false])->assertRedirect(route('company-settings.edit'))->assertSessionHasNoErrors();

        $this->company->refresh();
        $this->assertSame(['Blue Sail Travels', true, '98450 12345', 'hello@example.test', "12 Lake Road\nKochi", 'Half in advance'],
            [$this->company->name, $this->company->is_active, $this->company->phone, $this->company->email, $this->company->address, $this->company->quotation_terms]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Company settings changed: phone, email, address, quotation terms.']);

        $this->save();
        $this->assertDatabaseCount('activity_log', 1);
    }

    public function test_wrong_details_are_refused_and_empty_ones_allowed(): void
    {
        $this->save(['phone' => '12', 'email' => 'nope'])->assertRedirect(route('company-settings.edit'))->assertSessionHasErrors(['phone', 'email']);
        $this->assertNull($this->company->refresh()->phone);

        $this->save(['phone' => '', 'email' => '', 'address' => '', 'quotation_terms' => ''])->assertSessionHasNoErrors();
    }

    public function test_only_a_company_admin_gets_in(): void
    {
        $other = Company::factory()->create(['phone' => '9000000000']);
        $this->actingAs($this->user('company_admin', $other->id));
        $this->save(['phone' => '9111111111']);
        $this->assertNull($this->company->refresh()->phone);
        $this->assertSame('9111111111', $other->refresh()->phone);

        foreach (['company_user', 'super_admin'] as $role) {
            $this->actingAs($this->user($role));
            $this->get(route('company-settings.edit'))->assertForbidden();
            $this->save()->assertForbidden();
            $this->get(route('dashboard'))->assertOk()->assertDontSee(route('company-settings.edit'));
        }
    }

    public function test_new_quotations_start_with_the_standard_terms_and_keep_their_own(): void
    {
        $this->save();
        $trip = $this->trip();
        $this->post(route('trips.quotation.store', $trip));
        $version = $trip->quotation()->first()->versions()->sole();
        $this->assertSame('Half in advance', $version->terms);

        $this->save(['quotation_terms' => 'All in advance']);
        $this->assertSame('Half in advance', $version->refresh()->terms);
    }

    public function test_the_address_is_on_the_customers_page_and_on_print(): void
    {
        $this->save();
        $quotation = Quotation::factory()->create(['company_id' => $this->company->id, 'trip_id' => $this->trip()->id]);
        $version = QuotationVersion::factory()->create(['company_id' => $this->company->id, 'quotation_id' => $quotation->id, 'status' => QuotationVersionStatus::Sent]);
        $version->forceFill(['share_token' => Str::random(40)])->save();

        $this->get(route('quotation-versions.print', $version))->assertOk()->assertSee(['12 Lake Road', 'hello@example.test']);
        $this->get(route('quotations.public', $version->share_token))->assertOk()->assertSee(['12 Lake Road', '98450 12345', 'https://wa.me/919845012345'], false);
    }

    public function test_the_dashboard_reminds_the_admin_until_a_phone_is_saved(): void
    {
        $this->get(route('dashboard'))->assertOk()->assertSee('no phone number saved');
        $this->save();
        $this->actingAs(User::query()->find(auth()->id()))->get(route('dashboard'))->assertOk()->assertDontSee('no phone number saved');
    }
}
