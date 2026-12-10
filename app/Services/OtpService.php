<?php

// Declare the service namespace for SMS one-time password (OTP) lifecycle management.
namespace App\Services;

// Import User and UserOtp Eloquent models used to issue, hash, track, and verify phone OTPs.
use App\Models\User;
use App\Models\UserOtp;
// Import DB facade to wrap OTP invalidation/creation and verification updates in atomic transactions.
use Illuminate\Support\Facades\DB;
// Import Hash facade so OTP codes are stored hashed rather than plaintext.
use Illuminate\Support\Facades\Hash;

/**
 * Handles generation, cooldown throttling, SMS dispatch, and verification of 6-digit phone OTPs.
 *
 * Injected into AuthenticatedSessionController, PhoneOtpController, and UserController to enforce
 * phone verification on login, user creation, and profile phone updates via SmsService.
 */
class OtpService
{
    /**
     * OTP validity window in minutes.
     */
    public const EXPIRY_MINUTES = 5;

    /**
     * Minimum cooldown in seconds before a user can request another OTP.
     */
    public const RESEND_COOLDOWN_SECONDS = 60;

    /**
     * Maximum wrong verification attempts allowed per OTP before it is invalidated.
     */
    public const MAX_ATTEMPTS = 5;

    /**
     * Default demo OTP code used in local/demo environments when set.
     */
    public const DEFAULT_DEMO_OTP = '123456';

    /**
     * Inject SmsService for dispatching generated OTP messages to the configured SMS gateway.
     */
    public function __construct(
        protected SmsService $smsService
    ) {}

    /**
     * Resolve the demo OTP code if demo mode is enabled in non-production environments.
     */
    public function getDemoOtp(): ?string
    {
        // Never allow static demo OTP bypasses in production environments.
        if (app()->environment('production')) {
            return null;
        }

        // Read configured demo OTP (defaulting to '123456') and accept only valid 6-digit strings.
        $demoCode = (string) config('services.sms.demo_otp', self::DEFAULT_DEMO_OTP);

        return preg_match('/^\d{6}$/', $demoCode) ? $demoCode : null;
    }

    /**
     * Calculate how many seconds remain in the resend cooldown window for the user.
     *
     * Used by PhoneOtpController to render the resend countdown timer and block premature resends.
     */
    public function getCooldownRemainingSeconds(User $user): int
    {
        // Fetch the user's most recent unverified OTP record.
        $latestOtp = $user->otps()
            ->whereNull('verified_at')
            ->latest('created_at')
            ->first();

        // No prior unverified OTP means the user can request a code immediately.
        if (! $latestOtp || ! $latestOtp->created_at) {
            return 0;
        }

        // Calculate elapsed seconds since the last OTP was issued.
        $elapsed = (int) $latestOtp->created_at->diffInSeconds(now(), false);

        // Guard against clock skew resulting in negative elapsed intervals.
        if ($elapsed < 0) {
            return 0;
        }

        // Return remaining cooldown seconds, clamped at zero once the 60s window expires.
        return max(0, self::RESEND_COOLDOWN_SECONDS - $elapsed);
    }

    /**
     * Determine whether the user currently has an active, unverified, non-expired OTP.
     *
     * Checked by PhoneOtpController before deciding whether to auto-send a fresh OTP on page load.
     */
    public function hasActiveOtp(User $user): bool
    {
        // True when at least one unverified, unexpired OTP remains below the max failed-attempts cap.
        return $user->otps()
            ->whereNull('verified_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->exists();
    }

    /**
     * Generate a cryptographically secure 6-digit OTP, store its hash in user_otps,
     * and dispatch it via the SMS gateway.
     *
     * @return array{sent: bool, cooldown: int, expires_at: \Illuminate\Support\Carbon}
     */
    public function generateAndSend(User $user, bool $enforceCooldown = true): array
    {
        // Return early without creating/sending a new OTP if the resend cooldown is still active.
        if ($enforceCooldown) {
            $cooldown = $this->getCooldownRemainingSeconds($user);
            if ($cooldown > 0) {
                $latest = $user->otps()->whereNull('verified_at')->latest('created_at')->first();

                return [
                    'sent'       => false,
                    'cooldown'   => $cooldown,
                    'expires_at' => $latest?->expires_at ?? now()->addMinutes(self::EXPIRY_MINUTES),
                ];
            }
        }

        // Use demo OTP in non-production if configured; otherwise generate a CSPRNG 6-digit code.
        $demoOtp   = $this->getDemoOtp();
        $plainOtp  = $demoOtp ?? (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(self::EXPIRY_MINUTES);

        // Replace any previous unverified OTPs atomically with the new hashed OTP row.
        DB::transaction(function () use ($user, $plainOtp, $expiresAt) {
            // Invalidate all previous unverified OTPs for this user so they cannot be reused
            $user->otps()
                ->whereNull('verified_at')
                ->delete();

            // Persist hashed OTP code with expiration timestamp and zero attempts counter.
            UserOtp::create([
                'user_id'    => $user->id,
                'otp_hash'   => Hash::make($plainOtp),
                'expires_at' => $expiresAt,
                'attempts'   => 0,
            ]);
        });

        // Dispatch the SMS notification when the user has a destination phone number on file.
        $sent = false;
        if (! empty($user->phone_number)) {
            $appName = config('app.name', 'BDES');
            $message = "[{$appName}] Your verification code is {$plainOtp}. It will expire in " . self::EXPIRY_MINUTES . " minutes. Do not share this code with anyone.";
            $sent    = $this->smsService->send($user->phone_number, $message);
        }

        // Return delivery status, full cooldown window, and expiration timestamp to the controller.
        return [
            'sent'       => $sent,
            'cooldown'   => self::RESEND_COOLDOWN_SECONDS,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Verify a 6-digit OTP submitted by the user.
     *
     * Called by PhoneOtpController to validate input, enforce expiry/attempt limits, and mark
     * `phone_verified_at` on the User model upon success.
     *
     * @return array{success: bool, status: string, message: string}
     */
    public function verify(User $user, string $code): array
    {
        // Retrieve the latest unverified OTP issued for this user.
        $latestOtp = $user->otps()
            ->whereNull('verified_at')
            ->latest('created_at')
            ->first();

        // Fail if no pending OTP exists in the database.
        if (! $latestOtp) {
            return [
                'success' => false,
                'status'  => 'missing',
                'message' => 'No active verification code was found. Please request a new OTP.',
            ];
        }

        // Fail if the OTP has passed its EXPIRY_MINUTES timestamp.
        if ($latestOtp->isExpired()) {
            return [
                'success' => false,
                'status'  => 'expired',
                'message' => 'Your OTP has expired. Please click Resend OTP to receive a new 6-digit code.',
            ];
        }

        // Fail if this OTP has already exhausted MAX_ATTEMPTS wrong guesses.
        if ($latestOtp->attempts >= self::MAX_ATTEMPTS) {
            return [
                'success' => false,
                'status'  => 'locked',
                'message' => 'Maximum verification attempts exceeded for this code. Please request a new OTP.',
            ];
        }

        // Check submitted code against bcrypt hash (or constant-time demo OTP match in non-production).
        $demoOtp = $this->getDemoOtp();
        $isValid = Hash::check($code, $latestOtp->otp_hash) || ($demoOtp !== null && hash_equals($demoOtp, $code));

        // On mismatch, increment attempt counter and report remaining tries or lock status.
        if (! $isValid) {
            $latestOtp->increment('attempts');
            $remaining = max(0, self::MAX_ATTEMPTS - $latestOtp->attempts);

            if ($remaining === 0) {
                return [
                    'success' => false,
                    'status'  => 'locked',
                    'message' => 'Invalid OTP. Maximum attempts reached—please request a new OTP code.',
                ];
            }

            return [
                'success' => false,
                'status'  => 'invalid',
                'message' => "Invalid verification code. You have {$remaining} attempt(s) remaining.",
            ];
        }

        // On valid OTP, mark both the OTP row and user's phone_verified_at inside an atomic transaction.
        DB::transaction(function () use ($user, $latestOtp) {
            $now = now();

            // Record verification timestamp on the matched OTP row.
            $latestOtp->update([
                'verified_at' => $now,
            ]);

            // Remove any other lingering unverified OTP rows
            $user->otps()
                ->where('id', '!=', $latestOtp->id)
                ->whereNull('verified_at')
                ->delete();

            // Stamp phone_verified_at directly via forceFill (bypassing mass-assignment guard if needed).
            $user->forceFill([
                'phone_verified_at' => $now,
            ])->save();
        });

        // Return success result to PhoneOtpController so it can redirect the authenticated user.
        return [
            'success' => true,
            'status'  => 'verified',
            'message' => 'Phone number verified successfully.',
        ];
    }
}
