<?php

// HTTP middleware namespace.
namespace App\Http\Middleware;

// Closure type hint representing the next middleware/controller handler in the pipeline.
use Closure;
// Incoming HTTP request instance carrying route context and authenticated user.
use Illuminate\Http\Request;
// Symfony base HTTP response returned by Laravel middleware pipelines.
use Symfony\Component\HttpFoundation\Response;

/**
 * Onboarding gate middleware registered in `bootstrap/app.php` (on the `web` group and aliased as `verified.onboarding`).
 * Ensures newly provisioned users verify their phone via OTP (`PhoneOtpController`) and change temporary passwords (`FirstTimePasswordController`) before accessing app routes.
 */
class EnsurePhoneVerifiedAndPasswordChanged
{
    /**
     * Handle an incoming request.
     *
     * Enforces two-step onboarding for newly provisioned accounts:
     * 1. Phone number OTP verification (if phone_number is set and phone_verified_at is null)
     * 2. First-time temporary password change (if must_change_password is true)
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Resolve the currently authenticated `App\Models\User` (null for guest requests).
        $user = $request->user();

        // Allow unauthenticated guests through so `auth` middleware or public routes handle them normally.
        if (! $user) {
            return $next($request);
        }

        // Always allow logout (`AuthenticatedSessionController::destroy`) so users are never trapped in onboarding.
        if ($request->routeIs('logout')) {
            return $next($request);
        }

        // Step 1: Require Phone OTP Verification via `User::needsPhoneVerification()` (`phone_number` set & `phone_verified_at` null).
        if ($user->needsPhoneVerification()) {
            // Redirect any non-OTP route to `otp.notice` (`routes/auth.php`) while permitting `otp.*` routes (`otp.notice`, `otp.verify`, `otp.resend`).
            if (! $request->routeIs('otp.*')) {
                return redirect()->route('otp.notice');
            }

            // Allow OTP verification requests to reach `PhoneOtpController`.
            return $next($request);
        }

        // Step 2: Require First-Time Password Change via `User::needsPasswordChange()` (`must_change_password` flag).
        if ($user->needsPasswordChange()) {
            // Redirect any other route to `password.first-time` (`routes/auth.php`) while allowing the form view and update POST route.
            if (! $request->routeIs('password.first-time', 'password.first-time.update')) {
                return redirect()->route('password.first-time');
            }

            // Allow first-time password setup requests to reach `FirstTimePasswordController`.
            return $next($request);
        }

        // User has completed all required onboarding steps; continue to the requested route.
        return $next($request);
    }
}

