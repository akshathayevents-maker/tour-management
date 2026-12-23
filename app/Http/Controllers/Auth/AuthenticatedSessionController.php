<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /** Wrong passwords from one place before a one-minute pause. */
    private const PER_DEVICE = 5;

    /** Wrong passwords for one account, from anywhere, before it is locked for a while. */
    private const PER_ACCOUNT = 15;

    private const ACCOUNT_LOCK_SECONDS = 900;

    /** How long the code step may take after the password. */
    private const CHALLENGE_SECONDS = 600;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower($credentials['email']);
        $deviceKey = $email.'|'.$request->ip();
        $accountKey = 'login-account|'.$email;

        // Guessing from many addresses at once still hits the account lock.
        if (RateLimiter::tooManyAttempts($accountKey, self::PER_ACCOUNT)) {
            $minutes = (int) ceil(RateLimiter::availableIn($accountKey) / 60);

            throw ValidationException::withMessages([
                'email' => "This account is locked for {$minutes} ".str('minute')->plural($minutes).' after too many wrong passwords. Ask your admin to reset your password if you have forgotten it.',
            ]);
        }

        if (RateLimiter::tooManyAttempts($deviceKey, self::PER_DEVICE)) {
            $seconds = RateLimiter::availableIn($deviceKey);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials(['email' => $credentials['email']]);

        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            RateLimiter::hit($deviceKey, 60);
            RateLimiter::hit($accountKey, self::ACCOUNT_LOCK_SECONDS);

            if ($user && RateLimiter::attempts($accountKey) === self::PER_ACCOUNT) {
                activity()->performedOn($user)->log('Login locked for 15 minutes after too many wrong passwords.');
            }

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($deviceKey);

        // The password was right; the authenticator code comes next.
        if ($user instanceof User && $user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('login.two_factor', [
                'id' => $user->getKey(),
                'remember' => $request->boolean('remember'),
                'until' => now()->addSeconds(self::CHALLENGE_SECONDS)->timestamp,
            ]);

            return redirect()->route('login.two-factor');
        }

        RateLimiter::clear($accountKey);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function twoFactorForm(Request $request): View|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login');
        }

        return view('auth.two-factor');
    }

    public function twoFactor(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'That took too long. Please sign in again.']);
        }

        $request->validate(['code' => ['required', 'string', 'max:30']], ['code.required' => 'Type the code from your app.']);
        $key = 'login-code|'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $code = (string) $request->input('code');
        $byRecovery = ! preg_match('/^\s*\d[\d\s]*$/', $code);
        $valid = $byRecovery
            ? $twoFactor->useRecoveryCode($user, $code)
            : $twoFactor->verify($user, $user->two_factor_secret, $code);

        if (! $valid) {
            RateLimiter::hit($key, 300);
            RateLimiter::hit('login-account|'.strtolower($user->email), self::ACCOUNT_LOCK_SECONDS);

            throw ValidationException::withMessages(['code' => 'That code is not right. Codes change every 30 seconds.']);
        }

        RateLimiter::clear($key);
        RateLimiter::clear('login-account|'.strtolower($user->email));
        $remember = (bool) $request->session()->pull('login.two_factor')['remember'];
        Auth::login($user, $remember);
        $request->session()->regenerate();

        if ($byRecovery) {
            activity()->performedOn($user)->causedBy($user)->log('Signed in with a recovery code.');

            return redirect()->route('account.edit')->with('status', 'Signed in with a recovery code. '.count($user->two_factor_recovery_codes ?? []).' left. Make new ones if you are running out.');
        }

        return redirect()->intended(route('dashboard'));
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('login.two_factor');

        if (! is_array($pending) || ($pending['until'] ?? 0) < now()->timestamp) {
            $request->session()->forget('login.two_factor');

            return null;
        }

        $user = User::withoutGlobalScopes()->find($pending['id'] ?? 0);

        return $user?->hasTwoFactor() ? $user : null;
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // The Back button must not bring company pages back on a shared computer.
        return redirect()->route('login')->withHeaders(['Clear-Site-Data' => '"cache"']);
    }
}
