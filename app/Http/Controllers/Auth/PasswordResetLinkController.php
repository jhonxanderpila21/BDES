<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import the User model for phone normalization (`normalizePhilippinePhone`) and user lookup.
use App\Models\User;
// Import SmsService (`app/Services/SmsService.php`) to dispatch reset URLs via Semaphore or Vonage SMS.
use App\Services\SmsService;
// Import RedirectResponse for returning to the forgot-password form with status or errors.
use Illuminate\Http\RedirectResponse;
// Import Request to read the submitted phone number from the form.
use Illuminate\Http\Request;
// Import DB facade to upsert hashed reset tokens into `password_reset_tokens`.
use Illuminate\Support\Facades\DB;
// Import Hash facade to securely hash the plain reset token before storing it.
use Illuminate\Support\Facades\Hash;
// Import Str helper to generate a cryptographically random 64-character reset token.
use Illuminate\Support\Str;
// Import ValidationException for PHPDoc type documentation.
use Illuminate\Validation\ValidationException;
// Import View for rendering the forgot-password request view.
use Illuminate\View\View;

/**
 * Initiates the SMS-based password reset workflow for guest users.
 * Connected to guest routes `password.request` (GET) and `password.email` (POST) in `routes/auth.php`,
 * paired with `resources/views/auth/forgot-password.blade.php` and completed by `NewPasswordController`.
 */
class PasswordResetLinkController extends Controller
{
    /**
     * Inject the SMS service used to send password reset links to Philippine mobile numbers.
     */
    public function __construct(
        // Promoted protected property bound automatically by Laravel's service container.
        protected SmsService $smsService
    ) {}

    /**
     * Display the password reset link request view (Phone Number based).
     */
    public function create(): View
    {
        // Render `resources/views/auth/forgot-password.blade.php`.
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request via Phone Number SMS.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Read the raw `phone_number` input from the form, defaulting to empty string.
        $rawPhone = (string) $request->input('phone_number', '');
        // Normalize local PH formats (e.g., `09171234567`) to canonical `+639XXXXXXXXX` via `User::normalizePhilippinePhone`.
        $normalizedPhone = User::normalizePhilippinePhone($rawPhone);

        // Merge the normalized phone number back into the request so validation rules evaluate `+639XXXXXXXXX`.
        $request->merge([
            'phone_number' => $normalizedPhone,
        ]);

        // Validate that the normalized phone number is present and matches Philippine mobile format (`+639` + 9 digits).
        $request->validate([
            'phone_number' => ['required', 'string', 'regex:/^\+639\d{9}$/'],
        ], [
            // Custom error message if no phone number was entered.
            'phone_number.required' => 'Please enter your registered Philippine mobile number.',
            // Custom error message if the input cannot be parsed as a valid PH mobile number.
            'phone_number.regex'    => 'Please enter a valid Philippine mobile number (e.g., +639171234567 or 09171234567).',
        ]);

        // Look up the User record matching the normalized phone number.
        $user = User::where('phone_number', $normalizedPhone)->first();

        // If no matching user is found, redirect back preserving input and attaching an error to `phone_number`.
        if (! $user) {
            return back()
                ->withInput($request->only('phone_number'))
                ->withErrors(['phone_number' => 'We could not find an account registered with that phone number.']);
        }

        // Generate a secure reset token and store its hash in password_reset_tokens keyed by phone_number
        $plainToken = Str::random(64);

        // Insert or overwrite the token row for this phone number in Laravel's `password_reset_tokens` table (using its `email` key column).
        DB::table('password_reset_tokens')->updateOrInsert(
            // Match existing row by the user's canonical phone number.
            ['email' => $user->phone_number],
            [
                // Store only the bcrypt hash so database leaks cannot expose active reset tokens.
                'token'      => Hash::make($plainToken),
                // Record creation timestamp used by `NewPasswordController::store` to enforce expiration.
                'created_at' => now(),
            ]
        );

        // Build the signed/parameterized `password.reset` URL pointing to `NewPasswordController::create`.
        $resetUrl = route('password.reset', [
            'token'        => $plainToken,
            'phone_number' => $user->phone_number,
        ]);

        // Read the application name from `config/app.php` (defaults to `BDES`) for the SMS header.
        $appName = config('app.name', 'BDES');
        // Compose the SMS body containing the username, reset URL, and 60-minute expiration notice.
        $smsMessage = "[{$appName}] Password reset link for {$user->username}: {$resetUrl} (Expires in 60 minutes).";

        // Dispatch the SMS via `SmsService::send` (returns true if the gateway accepted the message).
        $sent = $this->smsService->send($user->phone_number, $smsMessage);

        // Prepare the redirect response back to `auth.forgot-password` with a masked phone confirmation message.
        $response = back()->with(
            'status',
            "A password reset link has been sent via SMS to your phone number ({$user->masked_phone})."
        );

        // In local/demo mode when no external SMS gateway API key is configured, surface the reset link for testing
        if (! app()->environment('production') && ! $sent) {
            // Flash `demo_reset_link` so `forgot-password.blade.php` can render a clickable test link locally.
            $response->with('demo_reset_link', $resetUrl);
        }

        // Return the redirect response with status (and optional demo link) to the browser.
        return $response;
    }
}
