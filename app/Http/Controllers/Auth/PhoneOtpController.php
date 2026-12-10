<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import OtpService (`app/Services/OtpService.php`) to generate, throttle, and verify 6-digit SMS OTPs.
use App\Services\OtpService;
// Import RedirectResponse for redirecting users after verification or when onboarding checks fail.
use Illuminate\Http\RedirectResponse;
// Import Request to inspect the authenticated user and submitted OTP code.
use Illuminate\Http\Request;
// Import View for rendering the OTP entry template.
use Illuminate\View\View;

/**
 * Manages phone number OTP verification during authenticated user onboarding.
 * Connected to routes `otp.notice` (GET), `otp.verify` (POST, throttled 6/min), and `otp.resend` (POST, throttled 3/min)
 * in `routes/auth.php`, and paired with `resources/views/auth/verify-otp.blade.php`.
 */
class PhoneOtpController extends Controller
{
    /**
     * Inject OtpService to handle OTP lifecycle, cooldowns, and SMS delivery.
     */
    public function __construct(
        // Promoted protected property resolved automatically by Laravel's service container.
        protected OtpService $otpService
    ) {}

    /**
     * Display the 6-digit phone OTP verification page.
     */
    public function show(Request $request): View|RedirectResponse
    {
        // Retrieve the authenticated User model instance from the request.
        $user = $request->user();

        // If phone verification is already complete (or not required for legacy accounts), skip this step.
        if (! $user->needsPhoneVerification()) {
            // If the user still has a temporary password, route them to `FirstTimePasswordController::show`.
            if ($user->needsPasswordChange()) {
                return redirect()->route('password.first-time');
            }

            // Otherwise onboarding is finished; redirect to the `dashboard` route.
            return redirect()->route('dashboard');
        }

        // If user has no active unexpired OTP and is outside cooldown, automatically issue one
        if (! $this->otpService->hasActiveOtp($user) && $this->otpService->getCooldownRemainingSeconds($user) === 0) {
            // Create a new hashed `UserOtp` record and dispatch the 6-digit code via `SmsService`.
            $this->otpService->generateAndSend($user);
        }

        // Fetch the user's most recent unverified `UserOtp` record to compute the countdown timer for the UI.
        $latestOtp = $user->otps()->whereNull('verified_at')->latest('created_at')->first();
        // Calculate remaining validity seconds (clamped to 0 if missing or already expired).
        $expiresInSeconds = $latestOtp && ! $latestOtp->isExpired()
            ? max(0, (int) now()->diffInSeconds($latestOtp->expires_at, false))
            : 0;

        // Render `resources/views/auth/verify-otp.blade.php` with masked phone and timer data for JS countdowns.
        return view('auth.verify-otp', [
            // Masked phone accessor (`User::getMaskedPhoneAttribute`), e.g. `+639*****1234`.
            'maskedPhone'      => $user->masked_phone,
            // Remaining seconds before the Resend OTP button becomes enabled.
            'cooldownSeconds'  => $this->otpService->getCooldownRemainingSeconds($user),
            // Remaining seconds before the current 6-digit OTP expires.
            'expiresInSeconds' => $expiresInSeconds,
        ]);
    }

    /**
     * Verify the submitted 6-digit OTP code.
     */
    public function verify(Request $request): RedirectResponse
    {
        // Retrieve the authenticated User model instance from the request.
        $user = $request->user();

        // Guard against duplicate submissions once the user's phone is already verified.
        if (! $user->needsPhoneVerification()) {
            // Send to `password.first-time` (`FirstTimePasswordController`) if required, otherwise `dashboard`.
            return $user->needsPasswordChange()
                ? redirect()->route('password.first-time')
                : redirect()->route('dashboard');
        }

        // Validate that the submitted `otp` input is a numeric 6-digit string.
        $validated = $request->validate([
            'otp' => ['required', 'string', 'digits:6'],
        ], [
            // Custom error message when the OTP field is submitted empty.
            'otp.required' => 'Please enter the 6-digit verification code sent to your phone.',
            // Custom error message when the code is shorter/longer than 6 digits or non-numeric.
            'otp.digits'   => 'The verification code must be an exact 6-digit number.',
        ]);

        // Delegate hash verification, attempt tracking, and `phone_verified_at` timestamp update to `OtpService::verify`.
        $result = $this->otpService->verify($user, $validated['otp']);

        // If verification failed (missing, expired, locked, or wrong code), redirect back with the service's message.
        if (! $result['success']) {
            return back()->withErrors([
                'otp' => $result['message'],
            ]);
        }

        // Reload the user from DB and check if they must still change their initial temporary password.
        if ($user->fresh()->needsPasswordChange()) {
            // Proceed to the second onboarding step (`FirstTimePasswordController::show`).
            return redirect()->route('password.first-time')
                ->with('status', 'Phone number verified! Please change your temporary password to continue.');
        }

        // Otherwise redirect to their originally intended URL or the `dashboard` route.
        return redirect()->intended(route('dashboard', absolute: false))
            ->with('status', 'Phone number verified successfully.');
    }

    /**
     * Resend a fresh 6-digit OTP to the user's registered phone number with cooldown protection.
     */
    public function resend(Request $request): RedirectResponse
    {
        // Retrieve the authenticated User model instance from the request.
        $user = $request->user();

        // Skip resending if the user's phone is already verified, routing them to the next appropriate step.
        if (! $user->needsPhoneVerification()) {
            return $user->needsPasswordChange()
                ? redirect()->route('password.first-time')
                : redirect()->route('dashboard');
        }

        // Check `OtpService::RESEND_COOLDOWN_SECONDS` (60s) to prevent SMS flooding.
        $cooldown = $this->otpService->getCooldownRemainingSeconds($user);
        // If still within the cooldown window, reject and tell the user how many seconds remain.
        if ($cooldown > 0) {
            return back()->withErrors([
                'otp' => "Please wait {$cooldown} seconds before requesting another verification code.",
            ]);
        }

        // Invalidate prior unverified OTPs, generate a new 6-digit code, and send it via SMS.
        $result = $this->otpService->generateAndSend($user);

        // If the SMS gateway confirmed delivery, flash the sent confirmation banner.
        if ($result['sent']) {
            return back()->with('status', 'A new 6-digit verification code has been sent to your registered phone number.');
        }

        // If SMS gateway is unconfigured (e.g. local/demo mode), still confirm generation so the user can proceed.
        return back()->with('status', 'A new 6-digit verification code has been generated. Please check your SMS messages.');
    }
}

