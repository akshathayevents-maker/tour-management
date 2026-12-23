<?php

namespace App\Http\Controllers;

use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** A person's own sign-in safety: password, two-step login and the devices they are signed in on. */
class AccountController extends Controller
{
    public function edit(Request $request, TwoFactor $twoFactor): View
    {
        $user = $request->user();
        // Set up but not confirmed yet: show the QR code to scan.
        $pending = ! $user->hasTwoFactor() && filled($user->two_factor_secret) ? $user->two_factor_secret : null;

        return view('account.edit', [
            'user' => $user,
            'pendingSecret' => $pending,
            'pendingQr' => $pending ? $twoFactor->qr($user, $pending) : null,
            'recoveryCodes' => $request->session()->get('recovery_codes'),
            'sessions' => $this->sessions($request),
        ]);
    }

    public function password(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['current_password.current_password' => 'That is not your current password.']);

        $user = $request->user();
        $user->forceFill(['password' => $validated['password']])->save();
        // Other devices must sign in again with the new password.
        $this->endOtherSessions($request);
        activity()->performedOn($user)->causedBy($user)->log('Password changed.');

        return back()->with('status', 'Password changed. Other devices were signed out.');
    }

    public function startTwoFactor(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactor()) {
            $user->forceFill(['two_factor_secret' => $twoFactor->newSecret(), 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        }

        return redirect()->to(route('account.edit').'#two-factor');
    }

    public function confirmTwoFactor(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['code' => ['required', 'string', 'max:10']], ['code.required' => 'Type the 6-digit code from your app.']);
        $user = $request->user();

        if ($user->hasTwoFactor() || blank($user->two_factor_secret)) {
            return redirect()->route('account.edit');
        }

        if (! $twoFactor->verify($user, $user->two_factor_secret, (string) $request->input('code'))) {
            return redirect()->to(route('account.edit').'#two-factor')
                ->withErrors(['code' => 'That code is not right. Check the time on your phone and try the newest code.'], 'twoFactor');
        }

        $codes = $twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();
        activity()->performedOn($user)->causedBy($user)->log('Two-step login switched on.');

        return redirect()->to(route('account.edit').'#two-factor')
            ->with('recovery_codes', $codes)
            ->with('status', 'Two-step login is on. Save the recovery codes below.');
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactorOff', ['current_password' => ['required', 'current_password']],
            ['current_password.current_password' => 'That is not your current password.']);

        $user = $request->user();
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        activity()->performedOn($user)->causedBy($user)->log('Two-step login switched off.');

        return redirect()->to(route('account.edit').'#two-factor')->with('status', 'Two-step login is off.');
    }

    public function recoveryCodes(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validateWithBag('recovery', ['current_password' => ['required', 'current_password']],
            ['current_password.current_password' => 'That is not your current password.']);
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 404);

        $codes = $twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        activity()->performedOn($user)->causedBy($user)->log('New recovery codes made.');

        return redirect()->to(route('account.edit').'#two-factor')->with('recovery_codes', $codes)->with('status', 'New recovery codes made. The old ones no longer work.');
    }

    public function signOutOthers(Request $request): RedirectResponse
    {
        $request->validateWithBag('sessions', ['current_password' => ['required', 'current_password']],
            ['current_password.current_password' => 'That is not your current password.']);

        $count = $this->endOtherSessions($request);
        activity()->performedOn($request->user())->causedBy($request->user())->log('Signed out of all other devices.');

        return redirect()->to(route('account.edit').'#devices')->with('status', $count ? "Signed out of {$count} other ".Str::plural('device', $count).'.' : 'No other devices were signed in.');
    }

    /** Ends every other session and invalidates "remember me" cookies elsewhere. */
    private function endOtherSessions(Request $request): int
    {
        $user = $request->user();
        $user->setRememberToken(Str::random(60));
        $user->save();

        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }

    /** @return Collection<int, array{current: bool, ip: ?string, device: string, last: Carbon}> */
    private function sessions(Request $request): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->getAuthIdentifier())
            // Sessions past their lifetime can no longer be used.
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get()
            ->map(fn ($row) => [
                'current' => $row->id === $request->session()->getId(),
                'ip' => $row->ip_address,
                'device' => $this->device((string) $row->user_agent),
                'last' => Carbon::createFromTimestamp($row->last_activity),
            ]);
    }

    /** "Chrome on Windows" from a browser's user agent; enough to recognise a device. */
    private function device(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'A browser',
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iPhone or iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? "{$browser} on {$system}" : $browser;
    }
}
