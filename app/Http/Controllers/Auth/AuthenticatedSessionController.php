<?php

// Declare the Auth controllers namespace mapped in routes/auth.php.
namespace App\Http\Controllers\Auth;

// Import the base Controller class.
use App\Http\Controllers\Controller;
// Import LoginRequest (app/Http/Requests/Auth/LoginRequest.php) which handles credential validation, rate limiting, and authentication.
use App\Http\Requests\Auth\LoginRequest;
// Import OtpService (app/Services/OtpService.php) to manage SMS/phone OTP generation and cooldown checks on login.
use App\Services\OtpService;
// Import RedirectResponse for login/logout redirect return types.
use Illuminate\Http\RedirectResponse;
// Import Request for session handling during logout.
use Illuminate\Http\Request;
// Import Auth facade to sign out from the 'web' guard.
use Illuminate\Support\Facades\Auth;
// Import View for the login page return type.
use Illuminate\View\View;

/**
 * Manages user login and logout sessions for the application.
 * Connected to `login` and `logout` routes in routes/auth.php, LoginRequest, OtpService, and auth.login Blade view.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Inject OtpService via constructor property promotion for phone verification checks after login.
     */
    public function __construct(
        protected OtpService $otpService
    ) {}

    /**
     * Display the login view.
     * Invoked by GET /login (`login` route in routes/auth.php).
     */
    public function create(): View
    {
        // Render resources/views/auth/login.blade.php.
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     * Invoked by POST /login in routes/auth.php; enforces phone OTP verification and first-time password change gates.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        // Validate credentials, enforce rate limiting, and log the user in via LoginRequest::authenticate().
        $request->authenticate();

        // Regenerate the session ID immediately after authentication to prevent session fixation attacks.
        $request->session()->regenerate();

        // Retrieve the newly authenticated App\Models\User instance from the request.
        $user = $request->user();

        // Step 1: If account has a registered phone number that is not yet verified, initiate OTP verification
        if ($user && $user->needsPhoneVerification()) {
            // Only issue a new OTP if there is no active OTP or the resend cooldown timer has elapsed.
            if (! $this->otpService->hasActiveOtp($user) || $this->otpService->getCooldownRemainingSeconds($user) === 0) {
                // Generate a 6-digit OTP and dispatch it to the user's registered phone number via OtpService.
                $this->otpService->generateAndSend($user);
            }

            // Redirect to the OTP entry screen (`otp.notice` route in routes/auth.php) with a status banner.
            return redirect()->route('otp.notice')
                ->with('status', 'A 6-digit verification code has been sent to your registered phone number.');
        }

        // Step 2: If account is using a temporary password, require first-time password change
        if ($user && $user->needsPasswordChange()) {
            // Redirect to the forced password update page (`password.first-time` route in routes/auth.php).
            return redirect()->route('password.first-time')
                ->with('status', 'Please set a new password to complete your first-time login.');
        }

        // Redirect to the originally requested protected page, or default to the main `dashboard` route in routes/web.php.
        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     * Invoked by POST /logout (`logout` route in routes/auth.php).
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Log the user out of the 'web' session guard.
        Auth::guard('web')->logout();

        // Invalidate the entire server-side session so old session data cannot be reused.
        $request->session()->invalidate();

        // Regenerate the CSRF token for the new anonymous session.
        $request->session()->regenerateToken();

        // Redirect the visitor back to the `login` route in routes/auth.php.
        return redirect()->route('login');
    }
}
