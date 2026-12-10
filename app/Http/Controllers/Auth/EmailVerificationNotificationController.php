<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import RedirectResponse for return type hinting on redirect responses.
use Illuminate\Http\RedirectResponse;
// Import Request to access the incoming HTTP request and authenticated user.
use Illuminate\Http\Request;

/**
 * Handles resending email verification notifications for authenticated users.
 * Connected to route `verification.send` in `routes/auth.php` (throttled at 6 requests/minute).
 */
class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     *
     * Triggered when the user submits the resend verification form from `resources/views/auth/verify-email.blade.php`.
     */
    public function store(Request $request): RedirectResponse
    {
        // Check via Laravel's MustVerifyEmail contract whether the authenticated user's email is already verified.
        if ($request->user()->hasVerifiedEmail()) {
            // Skip sending another email and redirect to the intended destination or the `dashboard` route.
            return redirect()->intended(route('dashboard', absolute: false));
        }

        // Dispatch Laravel's built-in email verification notification to the user's email address.
        $request->user()->sendEmailVerificationNotification();

        // Redirect back to the verification prompt view with a session status flash used by `verify-email.blade.php`.
        return back()->with('status', 'verification-link-sent');
    }
}
