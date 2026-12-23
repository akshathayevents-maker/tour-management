<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Support\TwoFactor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Account lockout, two-step login and signing out other devices. */
class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create([
            'company_id' => Company::factory()->create()->id,
            'email' => 'asha@example.com',
            'password' => 'secret-pass-1',
        ]);
        $this->user->assignRole('company_admin');
    }

    private function login(string $password = 'secret-pass-1', string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('login'), ['email' => 'asha@example.com', 'password' => $password]);
    }

    private function codeNow(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    private function switchOnTwoFactor(): string
    {
        $secret = (new TwoFactor)->newSecret();
        $this->user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['aaaaa-bbbbb', 'ccccc-ddddd']])->save();

        return $secret;
    }

    public function test_guessing_from_many_places_locks_the_account(): void
    {
        foreach (range(1, 15) as $i) {
            $this->login('wrong', "10.0.1.{$i}")->assertSessionHasErrors('email');
        }

        // The right password from a fresh place is still refused while locked.
        $this->login('secret-pass-1', '10.0.9.9')->assertSessionHasErrors(['email' => 'This account is locked for 15 minutes after too many wrong passwords. Ask your admin to reset your password if you have forgotten it.']);
        $this->assertGuest();
        $this->assertDatabaseHas('activity_log', ['description' => 'Login locked for 15 minutes after too many wrong passwords.', 'subject_id' => $this->user->id]);

        $this->travel(16)->minutes();
        $this->login()->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_two_step_login_asks_for_a_code_after_the_password(): void
    {
        $secret = $this->switchOnTwoFactor();

        $this->login()->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login.two-factor'))->assertOk()->assertSee('Type the code from your app');

        $this->post(route('login.two-factor'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('login.two-factor'), ['code' => $this->codeNow($secret)])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_a_code_works_only_once(): void
    {
        $secret = $this->switchOnTwoFactor();
        $code = $this->codeNow($secret);

        $this->login();
        $this->post(route('login.two-factor'), ['code' => $code]);
        $this->assertAuthenticated();
        $this->post(route('logout'));

        $this->login();
        $this->post(route('login.two-factor'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $this->switchOnTwoFactor();

        $this->login();
        $this->post(route('login.two-factor'), ['code' => ' AAAAA-bbbbb '])->assertRedirect(route('account.edit'));
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(['ccccc-ddddd'], $this->user->fresh()->two_factor_recovery_codes);
        $this->post(route('logout'));

        $this->login();
        $this->post(route('login.two-factor'), ['code' => 'aaaaa-bbbbb'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_code_step_expires_and_cannot_be_skipped(): void
    {
        $secret = $this->switchOnTwoFactor();

        $this->get(route('login.two-factor'))->assertRedirect(route('login'));
        $this->post(route('login.two-factor'), ['code' => $this->codeNow($secret)])->assertRedirect(route('login'));

        $this->login();
        $this->travel(11)->minutes();
        $this->post(route('login.two-factor'), ['code' => $this->codeNow($secret)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_setting_up_two_step_login_from_my_account(): void
    {
        $this->actingAs($this->user);
        $this->get(route('account.edit'))->assertOk()->assertSee(['You are an admin', 'Set up two-step login']);

        $this->post(route('account.two-factor.start'))->assertRedirect();
        $user = $this->user->fresh();
        $this->assertFalse($user->hasTwoFactor());
        $this->assertNotSame($user->two_factor_secret, $user->getRawOriginal('two_factor_secret'));
        $this->get(route('account.edit'))->assertSee(['scan this code', '<svg'], false);

        $this->post(route('account.two-factor.confirm'), ['code' => '111111'])->assertSessionHasErrors('code', null, 'twoFactor');
        $this->post(route('account.two-factor.confirm'), ['code' => $this->codeNow($user->two_factor_secret)])
            ->assertSessionHas('recovery_codes');

        $user = $user->fresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->get(route('account.edit'))->assertSee('8 recovery codes left');

        $this->delete(route('account.two-factor.disable'), ['current_password' => 'nope'])->assertSessionHasErrors('current_password', null, 'twoFactorOff');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->delete(route('account.two-factor.disable'), ['current_password' => 'secret-pass-1']);
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_changing_the_password_and_signing_out_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs($this->user);
        DB::table('sessions')->insert([
            ['id' => 'other-phone', 'user_id' => $this->user->id, 'ip_address' => '10.1.1.1', 'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile Safari/537', 'payload' => '', 'last_activity' => now()->subHour()->timestamp],
            ['id' => 'someone-else', 'user_id' => User::factory()->create()->id, 'ip_address' => null, 'user_agent' => '', 'payload' => '', 'last_activity' => now()->timestamp],
        ]);

        $this->get(route('account.edit'))->assertSee(['Chrome on Android', '10.1.1.1']);

        $this->put(route('account.password'), ['current_password' => 'wrong', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22'])
            ->assertSessionHasErrors('current_password', null, 'password');
        $this->put(route('account.password'), ['current_password' => 'secret-pass-1', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password', null, 'password');

        $token = $this->user->fresh()->remember_token;
        $this->put(route('account.password'), ['current_password' => 'secret-pass-1', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-pass-22', $this->user->fresh()->password));
        $this->assertNotSame($token, $this->user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-phone']);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-else']);
    }
}
