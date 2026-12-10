<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import Laravel's Verified event dispatched after marking an email address as verified.
use Illuminate\Auth\Events\Verified;
// Import EmailVerificationRequest which automatically validates the signed URL's `id` and `hash` parameters.
use Illuminate\Foundation\Auth\EmailVerificationRequest;
// Import RedirectResponse for redirecting the user to the dashboard upon completion.
use Illuminate\Http\RedirectResponse;

/**
 * Single-action controller that verifies a user's email address from a signed verification link.
 * Connected to route `verification.verify` (`GET verify-email/{id}/{hash}`) in `routes/auth.php`
 * with `signed` and `throttle:6,1` middleware.
 */
class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        // If the user's email is already verified, skip re-marking and redirect with `?verified=1`.
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
        }

        // Persist `email_verified_at` on the `users` table; returns true only if the timestamp was newly set.
        if ($request->user()->markEmailAsVerified()) {
            // Fire the `Verified` event so listeners (e.g., welcome/audit handlers) can react.
            event(new Verified($request->user()));
        }

        // Redirect to the user's intended page or `dashboard` with `?verified=1` so the UI can show a confirmation banner.
        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
