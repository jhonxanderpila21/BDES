<?php
// Authentication & onboarding route definitions, loaded at the bottom of routes/web.php.

// Import Breeze and custom authentication controllers under App\Http\Controllers\Auth.
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\FirstTimePasswordController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\PhoneOtpController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
// Route facade used to register HTTP endpoints in Laravel's router.
use Illuminate\Support\Facades\Route;

// Guest-only routes: accessible only when no user session is active (redirects authenticated users via 'guest' middleware).
Route::middleware('guest')->group(function () {
    // Render the registration form view (resources/views/auth/register.blade.php) via RegisteredUserController::create.
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    // Handle registration form submission, create the User record, and start a session.
    Route::post('register', [RegisteredUserController::class, 'store']);

    // Render the login page (resources/views/auth/login.blade.php) via AuthenticatedSessionController::create.
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    // Authenticate credentials, regenerate the session, and redirect toward onboarding or the dashboard.
    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    // Display the forgot-password form to request a password reset link.
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    // Validate the submitted email and dispatch a password reset notification link.
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    // Render the password reset form using the signed token from the reset email URL.
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    // Validate the reset token and persist the user's new password.
    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

// Authenticated routes: require an active logged-in session ('auth' middleware).
// Note: EnsureUserIsActive and EnsurePhoneVerifiedAndPasswordChanged from bootstrap/app.php also run on the 'web' group.
Route::middleware('auth')->group(function () {
    // Invokable controller showing the email verification prompt view when email is unverified.
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    // Verify the user's email address from a signed URL; rate-limited to 6 attempts per minute.
    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    // Resend the email verification notification link; throttled to 6 requests per minute.
    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // Prompt the user to re-enter their password before sensitive actions.
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    // Verify the entered password and store the confirmation timestamp in session.
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    // Update the authenticated user's password from the profile settings page (routes/web.php -> ProfileController).
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    // Phone Number OTP Verification Routes (enforced during onboarding by EnsurePhoneVerifiedAndPasswordChanged)
    // Display the SMS OTP entry screen for unverified phone numbers.
    Route::get('verify-otp', [PhoneOtpController::class, 'show'])
        ->name('otp.notice');

    // Validate the submitted OTP code against the user's stored OTP; throttled to 6 attempts per minute.
    Route::post('verify-otp', [PhoneOtpController::class, 'verify'])
        ->middleware('throttle:6,1')
        ->name('otp.verify');

    // Generate and dispatch a fresh SMS OTP code; throttled to 3 resends per minute.
    Route::post('verify-otp/resend', [PhoneOtpController::class, 'resend'])
        ->middleware('throttle:3,1')
        ->name('otp.resend');

    // First-Time Temporary Password Change Routes (required for admin-created accounts with temporary passwords)
    // Display the mandatory first-time password change view.
    Route::get('first-time-password', [FirstTimePasswordController::class, 'show'])
        ->name('password.first-time');

    // Persist the user's chosen permanent password and clear the temporary password flag; throttled to 6/min.
    Route::post('first-time-password', [FirstTimePasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.first-time.update');

    // Log out the user, invalidate the session, regenerate the CSRF token, and redirect to login.
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
