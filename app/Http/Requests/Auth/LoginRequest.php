<?php

// Authentication FormRequest namespace.
namespace App\Http\Requests\Auth;

// User Eloquent model queried during multi-identifier login lookup.
use App\Models\User;
// Event dispatched when a client exceeds the failed login rate limit.
use Illuminate\Auth\Events\Lockout;
// Validation rule contract used in PHPDoc return type annotations.
use Illuminate\Contracts\Validation\ValidationRule;
// Laravel base FormRequest handling validation and error redirection.
use Illuminate\Foundation\Http\FormRequest;
// Auth facade used to establish the authenticated session (`Auth::login`).
use Illuminate\Support\Facades\Auth;
// Hash facade used to verify plaintext passwords against stored bcrypt/argon hashes.
use Illuminate\Support\Facades\Hash;
// RateLimiter facade used to throttle brute-force login attempts per username+IP.
use Illuminate\Support\Facades\RateLimiter;
// String helpers for normalizing the throttle key.
use Illuminate\Support\Str;
// Exception thrown on authentication or lockout failure to populate `$errors` in `auth/login.blade.php`.
use Illuminate\Validation\ValidationException;

/**
 * FormRequest handling login validation, throttling, and multi-identifier authentication
 * for `AuthenticatedSessionController::store()`.
 */
class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Any unauthenticated guest is permitted to attempt login.
        return true;
    }

    /**
     * Prepare the data for validation.
     * Supports `username` as the primary login identifier while remaining backward-compatible if `email` is passed.
     */
    protected function prepareForValidation(): void
    {
        // If a form or client submitted `email` instead of `username`, copy it into `username` before rules run.
        if (! $this->filled('username') && $this->filled('email')) {
            // Merge the `email` value into the `username` key on the request payload.
            $this->merge([
                'username' => $this->input('email'),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Require non-empty string credentials for both `username` and `password`.
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Custom validation messages for empty login credentials.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        // Provide user-friendly prompts displayed in `resources/views/auth/login.blade.php`.
        return [
            'username.required' => 'Please enter your username.',
            'password.required' => 'Please enter your password.',
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        // Abort early with a throttle error if the user+IP has already hit 5 failed attempts.
        $this->ensureIsNotRateLimited();

        // Trim leading/trailing whitespace from the submitted login identifier.
        $identifier = trim((string) $this->input('username'));
        // Read the raw password input as a string for hash comparison.
        $password   = (string) $this->input('password');
        // Attach identifier/lockout errors to `email` only when `email` was posted without `username`.
        $errorField = $this->has('email') && ! $this->has('username') ? 'email' : 'username';

        // Look up the user by `username`, `phone_number`, or (if formatted like an email) `email`.
        $user = User::where('username', $identifier)
            ->orWhere('phone_number', $identifier)
            ->orWhere(function ($query) use ($identifier) {
                // Only query the `email` column when the input passes PHP email format validation.
                if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                    $query->where('email', $identifier);
                }
            })
            ->first();

        // 1. Username / identifier does not match any record
        if (! $user) {
            // Record a failed attempt against this username+IP throttle key.
            RateLimiter::hit($this->throttleKey());

            // Redirect back with a field-specific validation error on `username` (or `email`).
            throw ValidationException::withMessages([
                $errorField => 'Incorrect username',
            ]);
        }

        // 2. Username exists, check if password matches
        if (! Hash::check($password, $user->password)) {
            // Increment failed-attempt counter on password mismatch.
            RateLimiter::hit($this->throttleKey());

            // Attach the failure specifically to the `password` input field.
            throw ValidationException::withMessages([
                'password' => 'Incorrect Password',
            ]);
        }

        // 3. Check if account is deactivated
        if (! $user->is_active) {
            // Count deactivated-account login attempts toward rate limiting as well.
            RateLimiter::hit($this->throttleKey());

            // Deny login and inform the user to contact an administrator.
            throw ValidationException::withMessages([
                $errorField => 'This account has been deactivated. Please contact your system administrator.',
            ]);
        }

        // Log the verified, active user into the session (honoring the "Remember me" checkbox).
        Auth::login($user, $this->boolean('remember'));

        // Reset the rate-limiter counter after a successful authentication.
        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        // Allow up to 5 failed attempts per throttle key before locking out.
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        // Broadcast Laravel's `Lockout` event for any listeners/logging.
        event(new Lockout($this));

        // Calculate remaining cooldown seconds until the rate limit expires.
        $seconds    = RateLimiter::availableIn($this->throttleKey());
        // Target the appropriate input field (`email` or `username`) for the throttle error message.
        $errorField = $this->has('email') && ! $this->has('username') ? 'email' : 'username';

        // Throw a localized `auth.throttle` validation error showing remaining wait time.
        throw ValidationException::withMessages([
            $errorField => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        // Combine ASCII-transliterated lowercase username and client IP to scope lockouts per account+IP.
        return Str::transliterate(Str::lower($this->string('username')).'|'.$this->ip());
    }
}
