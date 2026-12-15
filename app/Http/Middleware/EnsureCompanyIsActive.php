<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks access for company users whose company (or own account) has been
 * deactivated, and says why. Super admins have no company to check.
 */
class EnsureCompanyIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $problem = match (true) {
            ! $user => null,
            ! $user->is_active => 'Your account is switched off. Ask your company admin to switch it on again.',
            $user->isSuperAdmin() => null,
            ! $user->company?->is_active => 'Your company account is switched off. Please contact support.',
            default => null,
        };

        if ($problem === null) {
            return $next($request);
        }

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            throw new AuthenticationException($problem);
        }

        return redirect()->route('login')->withErrors(['email' => $problem]);
    }
}
