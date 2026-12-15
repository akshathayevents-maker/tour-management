<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->company = Company::factory()->create();
        $this->admin = User::factory()->create(['company_id' => $this->company->id]);
        $this->admin->assignRole('company_admin');
    }

    public static function listPages(): array
    {
        return collect([
            'leads.index', 'enquiries.index', 'customers.index', 'follow-ups.index', 'trips.index', 'bookings.index',
            'itinerary-templates.index', 'suppliers.index', 'money', 'supplier-calendar', 'admin.users.index',
            'leads.create', 'suppliers.create', 'enquiries.create', 'trips.create', 'search', 'dashboard',
        ])->mapWithKeys(fn (string $name) => [$name => [$name]])->all();
    }

    #[DataProvider('listPages')]
    public function test_nonsense_in_the_address_never_breaks_a_page(string $page): void
    {
        $this->actingAs($this->admin);
        $names = [
            'q', 'status', 'owner', 'type', 'location', 'follow_up', 'travel', 'balance', 'services', 'readiness', 'destination', 'category',
            'booking_status', 'sort', 'customer_sort', 'supplier_sort', 'supplier_id', 'date', 'view', 'month', 'show', 'available_from', 'available_to', 'page',
        ];

        foreach (['x', '-1', '99999999999999999999', "a\0b", "\xC3\x28", '2026-99-99', ['x'], [['x']]] as $value) {
            $this->get(route($page, array_fill_keys($names, $value)))->assertStatus(200);
        }
    }

    public function test_broken_text_is_cleaned_before_it_is_saved(): void
    {
        $this->actingAs($this->admin)->post(route('customers.store'), ['name' => "Asha\0 Rao", 'phone' => '9845012345'])->assertSessionHasNoErrors();

        $this->assertSame('Asha Rao', Customer::sole()->name);
    }

    public function test_pages_tell_the_browser_to_run_only_our_scripts(): void
    {
        $page = $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'same-origin');

        preg_match("/script-src 'self' 'nonce-([^']+)'/", $page->headers->get('Content-Security-Policy'), $found);
        $page->assertSee('<script nonce="'.$found[1].'">', false);
        $this->assertStringContainsString("frame-ancestors 'none'", $page->headers->get('Content-Security-Policy'));
    }

    /** Questions are asked in the page's own dialog, never the browser's alert box. */
    public function test_no_script_uses_the_browser_alert_boxes(): void
    {
        foreach (File::allFiles(resource_path('js')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/\\b(window\\.)?(confirm|alert|prompt)\\(/', $file->getContents(), $file->getRelativePathname());
        }
    }

    /** The browser refuses to run these, so the button would silently do nothing. */
    public function test_no_page_has_code_inside_its_html(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="|href="javascript:|<script>/', $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_a_new_password_signs_out_other_devices(): void
    {
        $this->post(route('login'), ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();

        User::whereKey($this->admin->id)->update(['password' => Hash::make('another-password-1')]);
        $this->app['auth']->forgetGuards();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_people_who_are_switched_off_are_told_why(): void
    {
        $this->admin->update(['is_active' => false]);
        $this->followingRedirects()->post(route('login'), ['email' => $this->admin->email, 'password' => 'password'])
            ->assertOk()->assertSee('Your account is switched off.');
        $this->assertGuest();

        $this->admin->update(['is_active' => true]);
        $this->company->update(['is_active' => false]);
        $this->followingRedirects()->post(route('login'), ['email' => $this->admin->email, 'password' => 'password'])
            ->assertOk()->assertSee('Your company account is switched off.');
        $this->assertGuest();
    }

    public function test_a_switched_off_platform_admin_cannot_work(): void
    {
        $super = User::factory()->create(['company_id' => null, 'is_active' => false]);
        $super->assignRole('super_admin');

        $this->actingAs($super)->get(route('admin.companies.index'))->assertRedirect(route('login'));
    }

    public function test_the_reset_form_does_not_reveal_who_has_an_account(): void
    {
        foreach ([$this->admin->email, 'nobody@example.com'] as $email) {
            $this->post(route('password.update'), [
                'token' => 'wrong', 'email' => $email, 'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1',
            ])->assertSessionHasErrors(['email' => 'This link has expired or was already used. Ask your admin to send a new one.']);
        }
    }

    public function test_weak_passwords_are_refused(): void
    {
        foreach (['short1', 'only-letters-here', '123456789012'] as $password) {
            $this->post(route('password.update'), [
                'token' => 'x', 'email' => $this->admin->email, 'password' => $password, 'password_confirmation' => $password,
            ])->assertSessionHasErrors('password');
        }
    }

    public function test_opening_shared_pages_does_not_use_up_login_attempts(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->get(route('trip-page.public', str_repeat('a', 40)))->assertNotFound();
        }

        $this->post(route('login'), ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    }

    public function test_the_platform_admin_sees_no_link_to_a_page_they_cannot_open(): void
    {
        $super = User::factory()->create(['company_id' => null]);
        $super->assignRole('super_admin');

        $this->actingAs($super)->get(route('admin.companies.index'))->assertOk()->assertDontSee(route('supplier-calendar'));
        $this->actingAs($this->admin)->get(route('dashboard'))->assertSee(route('supplier-calendar'));
    }

    public function test_an_enquiry_never_gets_two_trips(): void
    {
        $this->actingAs($this->admin);
        $enquiry = Enquiry::factory()->create([
            'company_id' => $this->company->id, 'customer_id' => Customer::factory()->create(['company_id' => $this->company->id])->id,
        ]);
        $form = ['enquiry_id' => $enquiry->id, 'customer_id' => $enquiry->customer_id, 'destination' => 'Goa'];

        $this->post(route('trips.store'), $form)->assertSessionHasNoErrors();
        $trip = Trip::sole();

        $this->post(route('trips.store'), $form)->assertRedirect(route('trips.show', $trip));
        $this->get(route('trips.create', ['enquiry_id' => $enquiry->getRouteKey()]))->assertRedirect(route('trips.show', $trip));
        $this->assertSame(1, Trip::count());
        $this->assertSame(0, Booking::count());
    }

    public function test_error_pages_speak_plainly_and_fit_who_is_reading(): void
    {
        $this->get(route('trip-page.public', str_repeat('a', 40)))->assertNotFound()
            ->assertSee('ask your travel company for a new link')->assertDontSee('Go to the start page');

        $this->actingAs($this->admin)->from(route('customers.index'))->get('/customers/1')->assertNotFound()
            ->assertSee(['We could not find this page', 'Go back', route('customers.index'), 'Go to the start page']);
        $this->get(route('admin.companies.index'))->assertForbidden()->assertSee('You cannot open this');
    }
}
