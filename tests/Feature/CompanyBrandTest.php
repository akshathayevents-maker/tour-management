<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each company works under its own name, never the app name from .env. */
class CompanyBrandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        config(['app.name' => 'EnvAppName']);
    }

    private function user(string $role, ?Company $company): User
    {
        $user = User::factory()->create(['company_id' => $company?->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_each_company_sees_its_own_name(): void
    {
        $blue = Company::factory()->create(['name' => 'Blue Sail Travels']);
        $red = Company::factory()->create(['name' => 'Red Fort Tours']);

        foreach ([[$blue, $red], [$red, $blue]] as [$own, $other]) {
            $this->actingAs($this->user('company_admin', $own))->get(route('dashboard'))->assertOk()
                ->assertSee("· {$own->name}</title>", false)
                ->assertSee('title="'.$own->name.'">'.$own->name.'</span>', false)
                ->assertDontSee($other->name)->assertDontSee('EnvAppName');
        }
    }

    public function test_pages_without_a_company_do_not_show_the_app_name(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('EnvAppName');

        $this->actingAs($this->user('super_admin', null))->get(route('dashboard'))->assertOk()
            ->assertSee('· Super Admin</title>', false)->assertDontSee('EnvAppName');
    }

    public function test_a_printed_booking_is_titled_with_the_company(): void
    {
        $company = Company::factory()->create(['name' => 'Blue Sail Travels']);
        $own = ['company_id' => $company->id];
        $trip = Trip::factory()->create([...$own, 'customer_id' => Customer::factory()->create($own)->id]);
        $booking = Booking::factory()->create([...$own, 'customer_id' => $trip->customer_id, 'trip_id' => $trip->id]);

        $this->actingAs($this->user('company_user', $company))->get(route('bookings.print', $booking))->assertOk()
            ->assertSee('· Blue Sail Travels</title>', false)->assertDontSee('EnvAppName');
    }

    public function test_the_password_email_comes_from_the_company(): void
    {
        $user = User::factory()->create(['company_id' => Company::factory()->create(['name' => 'Blue Sail Travels'])->id]);
        $mail = (new ResetPassword('abc'))->toMail($user);

        $this->assertSame('Choose your password for Blue Sail Travels', $mail->subject);
        $this->assertSame([config('mail.from.address'), 'Blue Sail Travels'], $mail->from);

        $body = strstr((string) $mail->render(), '<body');
        $this->assertStringContainsString('Blue Sail Travels', $body);
        $this->assertStringNotContainsString('EnvAppName', $body);

        $platform = (new ResetPassword('abc'))->toMail(User::factory()->create(['company_id' => null]));
        $this->assertSame('Choose your password', $platform->subject);
        $this->assertStringNotContainsString('EnvAppName', strstr((string) $platform->render(), '<body'));
    }
}
