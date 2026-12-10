<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Trait enabling `UserOtp::factory()` in automated tests and seeders.
use Illuminate\Database\Eloquent\Factories\HasFactory;
// Base Eloquent Model class providing ORM persistence and attribute casting.
use Illuminate\Database\Eloquent\Model;
// Eloquent relationship type linking each OTP record to its owning User.
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model representing a hashed 6-digit SMS one-time passcode (`user_otps` table).
 *
 * Created, checked, incremented, and marked verified by `App\Services\OtpService` during phone verification
 * flows triggered from `PhoneOtpController` (`routes/auth.php` `otp.notice`, `otp.verify`, `otp.resend`).
 */
class UserOtp extends Model
{
    // Enable Laravel model factory support on UserOtp.
    use HasFactory;

    // Explicitly bind this model to the `user_otps` database table.
    protected $table = 'user_otps';

    // Columns permitted for mass assignment in `OtpService::generateAndSend()` and `OtpService::verify()`.
    protected $fillable = [
        // Foreign key (`users.id`) of the account verifying its mobile number.
        'user_id',
        // Bcrypt/Argon hash of the 6-digit OTP generated via `Hash::make($plainOtp)` in `OtpService`.
        'otp_hash',
        // Expiration timestamp (`OtpService::EXPIRY_MINUTES`, 5 minutes after issuance).
        'expires_at',
        // Timestamp stamped when the OTP is successfully verified (prevents replay).
        'verified_at',
        // Counter of failed verification guesses, locked out at `OtpService::MAX_ATTEMPTS` (5).
        'attempts',
    ];

    // Hide the sensitive OTP hash if a `UserOtp` model is ever serialized to JSON/arrays.
    protected $hidden = [
        // Exclude `otp_hash` from array/JSON serialization.
        'otp_hash',
    ];

    /**
     * Define attribute type conversions for expiration checks and attempt counting.
     */
    protected function casts(): array
    {
        return [
            // Cast `expires_at` to Carbon so `isPast()` can be called directly in `isExpired()`.
            'expires_at'  => 'datetime',
            // Cast `verified_at` to Carbon (or null when unverified).
            'verified_at' => 'datetime',
            // Cast `attempts` to integer for attempt-limit comparisons in `OtpService`.
            'attempts'    => 'integer',
        ];
    }

    /**
     * The user that owns the OTP record.
     */
    public function user(): BelongsTo
    {
        // Inverse one-to-many relationship back to `User`.
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether this OTP has expired.
     */
    public function isExpired(): bool
    {
        // Return true if the `expires_at` timestamp is earlier than the current time.
        return $this->expires_at->isPast();
    }

    /**
     * Determine whether this OTP has already been verified/used.
     */
    public function isVerified(): bool
    {
        // Return true once `verified_at` is non-null.
        return $this->verified_at !== null;
    }
}

