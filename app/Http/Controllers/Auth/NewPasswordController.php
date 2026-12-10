<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import the User model for phone normalization (`normalizePhilippinePhone`) and user lookup.
use App\Models\User;
// Import Carbon to evaluate token expiration timestamps against `now()`.
use Carbon\Carbon;
// Import Laravel's PasswordReset event fired after a successful password reset.
use Illuminate\Auth\Events\PasswordReset;
// Import RedirectResponse for redirecting back on errors or to `login` on success.
use Illuminate\Http\RedirectResponse;
// Import Request to read token, phone number, and password fields from the reset form.
use Illuminate\Http\Request;
// Import DB facade to query and delete rows in the `password_reset_tokens` table.
use Illuminate\Support\Facades\DB;
// Import Hash facade to verify the hashed reset token and hash the new password.
use Illuminate\Support\Facades\Hash;
// Import Str helper to generate a fresh `remember_token` on password reset.
use Illuminate\Support\Str;
// Import password validation rules (`Rules\Password::defaults()`).
use Illuminate\Validation\Rules;
// Import ValidationException for PHPDoc type documentation.
use Illuminate\Validation\ValidationException;
// Import View for rendering the password reset form.
use Illuminate\View\View;

/**
 * Completes the SMS-based password reset flow initiated by `PasswordResetLinkController`.
 * Connected to guest routes `password.reset` (GET) and `password.store` (POST) in `routes/auth.php`,
 * and renders/receives input from `resources/views/auth/reset-password.blade.php`.
 */
class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        // Render `resources/views/auth/reset-password.blade.php`, passing the request so the view can read the route `token` and query `phone_number`.
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Handle an incoming new password request using the SMS reset link token and phone number.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Read the raw `phone_number` input from the submitted reset form, defaulting to empty string.
        $rawPhone = (string) $request->input('phone_number', '');
        // Convert local formats (e.g., `09171234567`, `639...`) into canonical `+639XXXXXXXXX` format via `User::normalizePhilippinePhone`.
        $normalizedPhone = User::normalizePhilippinePhone($rawPhone);

        // Replace `phone_number` on the request with the normalized value so validation rules run against `+639XXXXXXXXX`.
        $request->merge([
            'phone_number' => $normalizedPhone,
        ]);

        // Validate the hidden reset `token`, normalized `phone_number`, and confirmed `password`.
        $request->validate([
            // Reset token from the SMS URL must be present as a string.
            'token'        => ['required', 'string'],
            // Phone number must match standard Philippine mobile E.164 format (`+639` + 9 digits).
            'phone_number' => ['required', 'string', 'regex:/^\+639\d{9}$/'],
            // Password must be present, confirmed via `password_confirmation`, and satisfy `AppServiceProvider` default rules.
            'password'     => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            // Friendly error message when the phone field is omitted.
            'phone_number.required' => 'Please enter your registered phone number.',
            // Friendly error message when the normalized number is not a valid PH mobile number.
            'phone_number.regex'    => 'Please enter a valid Philippine mobile number (e.g., +639171234567 or 09171234567).',
        ]);

        // Look up the user account matching the normalized phone number in the `users` table.
        $user = User::where('phone_number', $normalizedPhone)->first();

        // If no account exists for that phone number, return to the form with an error and preserved phone input.
        if (! $user) {
            return back()
                // Keep the submitted `phone_number` value in the form input.
                ->withInput($request->only('phone_number'))
                // Attach the validation error to the `phone_number` field.
                ->withErrors(['phone_number' => 'We could not find a user with that phone number.']);
        }

        // Fetch the reset token row stored by `PasswordResetLinkController::store` (stored in the `email` column keyed by `phone_number`).
        $record = DB::table('password_reset_tokens')
            ->where('email', $user->phone_number)
            ->first();

        // Reject if no token record exists or if the submitted plain token does not match the stored bcrypt hash.
        if (! $record || ! Hash::check((string) $request->input('token'), $record->token)) {
            return back()
                // Preserve `phone_number` input so the user does not have to retype it.
                ->withInput($request->only('phone_number'))
                // Inform the user that the reset link is invalid or already consumed.
                ->withErrors(['phone_number' => 'This password reset link is invalid or has already been used.']);
        }

        // Read the token TTL (in minutes) from `config/auth.php` (`auth.passwords.users.expire`, defaulting to 60 minutes).
        $expireMinutes = (int) config('auth.passwords.users.expire', 60);
        // Check if `created_at` plus the expiration window is already in the past.
        if ($record->created_at && Carbon::parse($record->created_at)->addMinutes($expireMinutes)->isPast()) {
            // Clean up the expired token record from `password_reset_tokens`.
            DB::table('password_reset_tokens')->where('email', $user->phone_number)->delete();

            // Redirect back prompting the user to request a fresh reset link via `PasswordResetLinkController`.
            return back()
                ->withInput($request->only('phone_number'))
                ->withErrors(['phone_number' => 'This password reset link has expired. Please request a new one.']);
        }

        // Update the user's password and clear onboarding/verification flags in a single save.
        $user->forceFill([
            // Hash the newly chosen password before saving.
            'password'             => Hash::make($request->password),
            // Clear `must_change_password` since the user has just set a personal password.
            'must_change_password' => false,
            // Mark phone as verified if it was not already, because possession of the SMS reset link proves phone ownership.
            'phone_verified_at'    => $user->phone_verified_at ?? now(),
            // Rotate the remember token to invalidate stale "remember me" sessions.
            'remember_token'       => Str::random(60),
        ])->save();

        // Delete the consumed reset token from `password_reset_tokens` so the link cannot be reused.
        DB::table('password_reset_tokens')->where('email', $user->phone_number)->delete();

        // Dispatch Laravel's `PasswordReset` event for any registered listeners or audit hooks.
        event(new PasswordReset($user));

        // Redirect to the `login` route (`AuthenticatedSessionController::create`) with a success banner.
        return redirect()->route('login')
            ->with('status', 'Your password has been reset successfully! You can now sign in with your new password.');
    }
}
