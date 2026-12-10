<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import RedirectResponse for redirecting already-verified users.
use Illuminate\Http\RedirectResponse;
// Import Request to inspect the current authenticated user.
use Illuminate\Http\Request;
// Import View for returning the verification prompt Blade template.
use Illuminate\View\View;

/**
 * Single-action controller that displays the email verification notice page.
 * Connected to route `verification.notice` (`GET verify-email`) in `routes/auth.php`.
 */
class EmailVerificationPromptController extends Controller
{
    /**
     * Display the email verification prompt.
     *
     * Invoked automatically by Laravel's `verified` middleware when an unverified user accesses a protected route.
     */
    public function __invoke(Request $request): RedirectResponse|View
    {
        // Check if the authenticated user has already verified their email address.
        return $request->user()->hasVerifiedEmail()
                    // If already verified, redirect to their originally intended URL or the `dashboard` route.
                    ? redirect()->intended(route('dashboard', absolute: false))
                    // Otherwise render `resources/views/auth/verify-email.blade.php` prompting them to verify.
                    : view('auth.verify-email');
    }
}
