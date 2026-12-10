<?php

// Declare the Eloquent model namespace under App\Models.
namespace App\Models;

// Optional Laravel email verification interface (unused here because phone OTP verification is used).
// use Illuminate\Contracts\Auth\MustVerifyEmail;
// Factory class for seeding and testing User records (`database/factories/UserFactory.php`).
use Database\Factories\UserFactory;
// Trait enabling `User::factory()` in seeders and PHPUnit tests.
use Illuminate\Database\Eloquent\Factories\HasFactory;
// Imported SoftDeletes (actual soft-delete & audit behavior is pulled in via `\App\Traits\Archivable`).
use Illuminate\Database\Eloquent\SoftDeletes;
// Laravel base Authenticatable user class providing session auth, password retrieval, and authorization hooks.
use Illuminate\Foundation\Auth\User as Authenticatable;
// Trait enabling Laravel notifications (e.g. database/mail notifications) on the User model.
use Illuminate\Notifications\Notifiable;

/**
 * Eloquent Authenticatable model representing a system user account (`users` table).
 *
 * Connected to `UserController` (`routes/web.php` `users.*`), Breeze/custom Auth controllers (`routes/auth.php`,
 * `PhoneOtpController`, `FirstTimePasswordController`), `EnsurePhoneVerifiedAndPasswordChanged` middleware,
 * `OtpService`, `Archivable`, and personnel assignment pivots (`maintenance_user`, `reported_asset_user`).
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    // Enable model factories, notifications, and soft-delete archiving with audit logging (`Archivable`).
    use HasFactory, Notifiable, \App\Traits\Archivable;

    // Temporary initial password assigned by `UserController` when provisioning or resetting accounts.
    public const DEFAULT_TEMP_PASSWORD = 'temp_pass_123';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        // Full display name (automatically composed from first/middle/last/suffix on save when name parts are set).
        'name',
        // User's given name.
        'first_name',
        // Optional middle name or initial.
        'middle_name',
        // User's family/surname.
        'last_name',
        // Optional name suffix (e.g. 'Jr.', 'III').
        'suffix',
        // Unique login handle normalized to lowercase in `UserController`.
        'username',
        // User's email address (optional/unique depending on account provisioning).
        'email',
        // Philippine mobile number normalized to `+639XXXXXXXXX` for SMS OTP verification via `SmsService`.
        'phone_number',
        // Timestamp set by `OtpService::verify()` once the user's mobile number is verified via OTP.
        'phone_verified_at',
        // Hashed login password (automatically hashed via `'password' => 'hashed'` cast).
        'password',
        // Flag forcing redirect to `FirstTimePasswordController` (`password.first-time`) after initial/reset login.
        'must_change_password',
        // Authorization role key (e.g. 'administrator', 'barangay_captain', 'inventory_officer', 'viewer', legacy roles).
        'role',
        // Active/disabled account status toggled via `UserController::toggleActive()`.
        'is_active',
        // Foreign key (`users.id`) populated by `Archivable` when the user account is archived.
        'deleted_by',
        // Archive reason populated by `Archivable` when the user account is soft-deleted.
        'deletion_reason',
    ];

    /**
     * Register Eloquent model lifecycle hooks.
     */
    protected static function booted(): void
    {
        // Keep the composite `name` column synchronized whenever `first_name` or `last_name` is present on save.
        static::saving(function (User $user) {
            // Only rebuild `name` when structured name parts are supplied so legacy direct `name` writes still work.
            if ($user->first_name || $user->last_name) {
                // Collect non-empty primary name components in standard order.
                $parts = array_filter([
                    $user->first_name,
                    $user->middle_name,
                    $user->last_name,
                ]);
                // Join non-empty name parts with single spaces.
                $fullName = implode(' ', $parts);
                // Append suffix (e.g. 'Jr.') if provided.
                if ($user->suffix) {
                    $fullName .= ' ' . $user->suffix;
                }
                // Trim surrounding whitespace and assign to `name`.
                $user->name = trim($fullName);
            }
        });
    }

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        // Never expose password hashes in JSON responses or array exports.
        'password',
        // Never expose remember-me tokens in serialized payloads.
        'remember_token',
    ];

    /**
     * Default attribute values (mirrors DB defaults so new in-memory models are consistent).
     */
    protected $attributes = [
        // Newly instantiated users default to active.
        'is_active'            => true,
        // Newly instantiated users default to not requiring a forced password change unless explicitly flagged.
        'must_change_password' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Cast email verification timestamp to Carbon.
            'email_verified_at'    => 'datetime',
            // Cast phone verification timestamp to Carbon for OTP checks.
            'phone_verified_at'    => 'datetime',
            // Automatically hash plain-text passwords assigned to `$user->password` using Laravel's Hash facade.
            'password'             => 'hashed',
            // Cast forced password-change flag to boolean.
            'must_change_password' => 'boolean',
            // Cast account activation status to boolean.
            'is_active'            => 'boolean',
        ];
    }

    /**
     * OTP records generated for this user.
     */
    public function otps(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        // One-to-many relationship to `UserOtp` (`user_otps.user_id`), queried by `OtpService`.
        return $this->hasMany(UserOtp::class);
    }

    /**
     * Normalize a Philippine mobile number into +639XXXXXXXXX format.
     */
    public static function normalizePhilippinePhone(?string $phone): ?string
    {
        // Preserve null input when no phone number was supplied.
        if ($phone === null) {
            return null;
        }

        // Strip spaces, dashes, and parentheses from the raw phone input.
        $cleaned = preg_replace('/[\s\-\(\)]+/', '', trim($phone));

        // Treat whitespace/punctuation-only strings as null.
        if ($cleaned === '') {
            return null;
        }

        // Convert local `09XXXXXXXXX` (11-digit) format to `+639XXXXXXXXX`.
        if (preg_match('/^09(\d{9})$/', $cleaned, $matches)) {
            return '+639' . $matches[1];
        }

        // Convert `639XXXXXXXXX` (missing leading `+`) to `+639XXXXXXXXX`.
        if (preg_match('/^639(\d{9})$/', $cleaned, $matches)) {
            return '+639' . $matches[1];
        }

        // Convert 10-digit `9XXXXXXXXX` format to `+639XXXXXXXXX`.
        if (preg_match('/^9(\d{9})$/', $cleaned, $matches)) {
            return '+639' . $matches[1];
        }

        // Keep numbers already in canonical `+639XXXXXXXXX` format as-is.
        if (preg_match('/^\+639(\d{9})$/', $cleaned)) {
            return $cleaned;
        }

        // Return unrecognized formats cleaned so validation rules can handle/reject them.
        return $cleaned;
    }

    /**
     * Determine whether the user's phone number is verified (or not required for legacy accounts without phone).
     */
    public function hasVerifiedPhone(): bool
    {
        // Legacy or email-only accounts without a `phone_number` do not require phone OTP verification.
        if (empty($this->phone_number)) {
            return true;
        }

        // Verified once `phone_verified_at` is populated by `OtpService::verify()`.
        return $this->phone_verified_at !== null;
    }

    /**
     * Determine whether the user must complete phone OTP verification before accessing the system.
     */
    public function needsPhoneVerification(): bool
    {
        // Checked by `EnsurePhoneVerifiedAndPasswordChanged` middleware to redirect unverified users to `otp.notice`.
        return ! empty($this->phone_number) && $this->phone_verified_at === null;
    }

    /**
     * Determine whether the user must change their temporary password before accessing the dashboard.
     */
    public function needsPasswordChange(): bool
    {
        // Checked by `EnsurePhoneVerifiedAndPasswordChanged` middleware to redirect to `password.first-time`.
        return (bool) $this->must_change_password;
    }

    /**
     * Return a masked representation of the user's phone number (e.g. +639*****1234).
     */
    public function getMaskedPhoneAttribute(): string
    {
        // Return fallback label when no phone number is stored on the account.
        if (empty($this->phone_number)) {
            return 'N/A';
        }

        // Cache phone string and character length for slicing.
        $phone = $this->phone_number;
        $length = strlen($phone);

        // For short numbers (<= 7 chars), mask everything except the last 2 digits.
        if ($length <= 7) {
            return str_repeat('*', max(0, $length - 2)) . substr($phone, -2);
        }

        // Keep the first 4 characters (`+639`) and last 4 digits visible, masking the middle digits in OTP UI views.
        return substr($phone, 0, 4) . str_repeat('*', max(4, $length - 8)) . substr($phone, -4);
    }

    /**
     * Check if the user has any of the given roles.
     */
    public function hasRole(string ...$roles): bool
    {
        // Perform strict comparison of `$this->role` against the variadic list of allowed role strings.
        return in_array($this->role, $roles, true);
    }

    /**
     * Check if the user is an administrator or executive barangay captain.
     */
    public function isAdmin(): bool
    {
        // Both 'administrator' and 'barangay_captain' carry full administrative privileges across controllers and routes.
        return $this->hasRole('administrator', 'barangay_captain');
    }

    /**
     * Check if the user is an operational member / editor.
     */
    public function isMember(): bool
    {
        // True for any non-admin role (officers and staff/viewers).
        return !$this->isAdmin();
    }

    /**
     * Check if the user is an Inventory & Maintenance Officer.
     */
    public function isInventoryOfficer(): bool
    {
        // Supports current 'inventory_officer' as well as legacy 'maintenance_officer' and 'bdrrmc_officer' values.
        return $this->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Check if the user is an Inventory & Maintenance Officer.
     */
    public function isMaintenanceOfficer(): bool
    {
        // Alias matching `isInventoryOfficer()` so legacy maintenance-role checks remain backward-compatible.
        return $this->hasRole('inventory_officer', 'maintenance_officer', 'bdrrmc_officer');
    }

    /**
     * Return human-readable role label.
     */
    public function getRoleLabelAttribute(): string
    {
        // Map internal role slugs (including legacy names) to standardized UI display labels.
        return match ($this->role) {
            'administrator', 'barangay_captain' => 'Admin',
            'inventory_officer', 'maintenance_officer', 'bdrrmc_officer' => 'Inventory & Maintenance',
            'viewer', 'staff' => 'Staff (Viewing)',
            default => ucwords(str_replace('_', ' ', (string) $this->role)),
        };
    }

    /**
     * Check if the user is a read-only viewer / staff member.
     */
    public function isViewer(): bool
    {
        // Used in controller `authorizeEditor()` guards to block write actions for 'viewer' and legacy 'staff' accounts.
        return $this->hasRole('viewer', 'staff');
    }

    /**
     * Reported assets this user is assigned to.
     */
    public function assignedReportedAssets(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        // Inverse many-to-many relationship via `reported_asset_user` pivot table.
        return $this->belongsToMany(ReportedAsset::class, 'reported_asset_user', 'user_id', 'reported_asset_id')
            ->withTimestamps();
    }

    /**
     * Maintenance work orders this user is assigned to.
     */
    public function assignedMaintenances(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        // Inverse many-to-many relationship via `maintenance_user` pivot table.
        return $this->belongsToMany(Maintenance::class, 'maintenance_user', 'user_id', 'maintenance_id')
            ->withTimestamps();
    }
}
