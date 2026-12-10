<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import the User model to reference `User::DEFAULT_TEMP_PASSWORD` and user onboarding helpers.
use App\Models\User;
// Import RedirectResponse for redirecting users through onboarding or to the dashboard.
use Illuminate\Http\RedirectResponse;
// Import Request to read the authenticated user and form inputs.
use Illuminate\Http\Request;
// Import Hash facade to verify against the current password hash and hash the new password.
use Illuminate\Support\Facades\Hash;
// Import Password validation rule builder to enforce strong password complexity requirements.
use Illuminate\Validation\Rules\Password;
// Import View for rendering the first-time password change Blade view.
use Illuminate\View\View;

/**
 * Enforces mandatory password replacement for newly created accounts provisioned with a temporary password.
 * Connected to routes `password.first-time` (GET) and `password.first-time.update` (POST) in `routes/auth.php`,
 * and paired with `resources/views/auth/first-time-password.blade.php`.
 */
class FirstTimePasswordController extends Controller
{
    /**
     * Show the First-Time Password Change form for newly created accounts.
     */
    public function show(Request $request): View|RedirectResponse
    {
        // Retrieve the currently authenticated User model instance from the request.
        $user = $request->user();

        // Enforce onboarding order: phone OTP verification (`PhoneOtpController`) must happen before password change.
        if ($user->needsPhoneVerification()) {
            // Redirect to the `otp.notice` route handled by `PhoneOtpController::show`.
            return redirect()->route('otp.notice');
        }

        // If `must_change_password` is already false, prevent re-entering the onboarding screen.
        if (! $user->needsPasswordChange()) {
            // Send the user straight to the main `dashboard` route.
            return redirect()->route('dashboard');
        }

        // Render the `resources/views/auth/first-time-password.blade.php` view.
        return view('auth.first-time-password');
    }

    /**
     * Validate and update the user's password, completing first-time login onboarding.
     */
    public function update(Request $request): RedirectResponse
    {
        // Retrieve the currently authenticated User model instance from the request.
        $user = $request->user();

        // Guard POST submissions so users cannot bypass unverified phone numbers via direct form submission.
        if ($user->needsPhoneVerification()) {
            // Redirect back to `otp.notice` (`PhoneOtpController::show`) until OTP verification succeeds.
            return redirect()->route('otp.notice');
        }

        // Validate the submitted `password` and `password_confirmation` fields with complexity and uniqueness checks.
        $validated = $request->validate([
            'password' => [
                // Password input must be present and non-empty.
                'required',
                // Must be a string value.
                'string',
                // Must match the `password_confirmation` form field.
                'confirmed',
                // Require at least 8 characters containing letters, mixed case, and numbers.
                Password::min(8)->letters()->mixedCase()->numbers(),
                // Custom closure preventing reuse of `User::DEFAULT_TEMP_PASSWORD` or the user's existing password.
                function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                    // Reject exact temp password match, case-insensitive temp password match, or hash match with current password.
                    if (
                        $value === User::DEFAULT_TEMP_PASSWORD ||
                        strtolower((string) $value) === strtolower(User::DEFAULT_TEMP_PASSWORD) ||
                        Hash::check((string) $value, $user->password)
                    ) {
                        // Fail validation with a clear message instructing the user to choose a new password.
                        $fail('Your new password cannot be the same as your temporary password.');
                    }
                },
            ],
        ], [
            // Custom error message when `password` and `password_confirmation` do not match.
            'password.confirmed' => 'The password confirmation does not match.',
        ]);

        // Persist the new hashed password and clear the `must_change_password` flag (bypasses mass-assignment guard safely).
        $user->forceFill([
            // Hash the validated plain-text password using the application's configured hashing driver.
            'password'             => Hash::make($validated['password']),
            // Mark first-time password onboarding as completed on the `users` table.
            'must_change_password' => false,
        ])->save();

        // Redirect to the `dashboard` route with a welcome status banner.
        return redirect()->route('dashboard')
            ->with('status', 'Your password has been successfully updated. Welcome to BDES!');
    }
}

