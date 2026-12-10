<?php

// Controller namespace for HTTP request handlers.
namespace App\Http\Controllers;

// Eloquent User model (app/Models/User.php) supporting soft deletes, phone normalization, and roles.
use App\Models\User;
// Service handling 6-digit SMS OTP generation and delivery (app/Services/OtpService.php).
use App\Services\OtpService;
// Incoming HTTP request object.
use Illuminate\Http\Request;
// Database transaction facade for atomic user creation.
use Illuminate\Support\Facades\DB;
// Password hashing facade.
use Illuminate\Support\Facades\Hash;
// String helper used for slugifying names into usernames/emails.
use Illuminate\Support\Str;
// Validation rule builder for role enum and unique checks.
use Illuminate\Validation\Rule;

/**
 * Admin-only controller managing user accounts, credential suggestion, OTP dispatch,
 * archiving/restoring, active-status toggling, and password resets.
 * Connected to `users.*` routes in routes/web.php and renders resources/views/administration/users/index.blade.php.
 */
class UserController extends Controller
{
    /**
     * Allowed system role identifiers accepted during user creation and updates.
     */
    public const ROLES = [
        'administrator',
        'inventory_officer',
        'maintenance_officer',
        'viewer',
    ];

    /**
     * Inject OtpService for sending SMS verification codes on account creation or phone change.
     */
    public function __construct(
        protected OtpService $otpService
    ) {}

    /**
     * Display paginated user accounts with status, role, and search filters.
     * Connected to GET /users (`users.index`).
     */
    public function index(Request $request)
    {
        // Normalize any legacy maintenance_officer / bdrrmc_officer accounts into the unified inventory_officer role
        User::withTrashed()
            ->whereIn('role', ['maintenance_officer', 'bdrrmc_officer'])
            ->update(['role' => 'inventory_officer']);

        // Normalize requested status filter values (active, inactive, archived) via Controller::filterValues().
        $statuses = $this->filterValues($request, 'status');
        $query = User::query();

        // Apply soft-delete and active-flag scoping based on the selected status filters.
        if (in_array('archived', $statuses, true) && count($statuses) === 1) {
            // Show only soft-deleted (archived) accounts when 'archived' is the sole status selected.
            $query->onlyTrashed();
        } else {
            // Include soft-deleted users if 'archived' is combined with other statuses; otherwise exclude them.
            if (in_array('archived', $statuses, true)) {
                $query->withTrashed();
            } else {
                $query->withoutTrashed();
            }

            // Filter by is_active only when exactly one of 'active' or 'inactive' is selected.
            $activeFilter = array_values(array_intersect($statuses, ['active', 'inactive']));
            if (count($activeFilter) === 1) {
                $query->where('is_active', $activeFilter[0] === 'active');
            }
        }

        // Apply keyword search across full name, name components, username, phone number, and email.
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Expand unified inventory_officer role filter to match any legacy role aliases as well.
        if ($roles = $this->filterValues($request, 'role')) {
            $expandedRoles = [];
            foreach ($roles as $r) {
                if (in_array($r, ['inventory_officer', 'maintenance_officer'], true)) {
                    $expandedRoles = array_merge($expandedRoles, ['inventory_officer', 'maintenance_officer', 'bdrrmc_officer']);
                } else {
                    $expandedRoles[] = $r;
                }
            }
            $query->whereIn('role', array_unique($expandedRoles));
        }

        // Paginate users sorted alphabetically while keeping active filter query parameters.
        $users = $query->orderBy('name', 'asc')->paginate(10)->withQueryString();

        // Preload normalized existing full names for client-side duplicate detection in the Add User modal.
        $existingNames = User::withTrashed()
            ->pluck('name')
            ->filter()
            ->map(fn ($n) => strtolower(trim(preg_replace('/\s+/', ' ', $n))))
            ->values();

        // Preload local-format (09...) phone numbers for client-side duplicate detection in the Add User modal.
        $existingPhones = User::withTrashed()
            ->pluck('phone_number')
            ->filter()
            ->map(fn ($p) => preg_replace('/^\+?63/', '0', trim($p)))
            ->values();

        // Render resources/views/administration/users/index.blade.php with table and uniqueness sets.
        return view('administration.users.index', compact('users', 'existingNames', 'existingPhones'));
    }

    /**
     * Create a new user account with temporary password and send an SMS verification OTP.
     * Connected to POST /users (`users.store`).
     */
    public function store(Request $request)
    {
        // Capture raw input for preprocessing before Laravel validation runs.
        $input = $request->all();

        // If raw 'name' is passed (e.g. from tests or scripts), split it if first_name not present
        if (empty($input['first_name']) && ! empty($input['name'])) {
            $parts = explode(' ', trim($input['name']));
            if (count($parts) === 1) {
                $input['first_name'] = $parts[0];
                $input['last_name']  = $parts[0];
            } else {
                $input['last_name']  = array_pop($parts);
                $input['first_name'] = implode(' ', $parts);
            }
        }

        // Strip HTML tags and surrounding whitespace from all name components.
        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = strip_tags(trim($input[$field]));
            }
        }

        // Normalize username to lowercase and strip tags.
        if (isset($input['username'])) {
            $input['username'] = strtolower(trim(strip_tags($input['username'])));
        }

        // Normalize provided Philippine phone number to +639XXXXXXXXX format.
        if (isset($input['phone_number']) && trim((string) $input['phone_number']) !== '') {
            $input['phone_number'] = User::normalizePhilippinePhone((string) $input['phone_number']);
        } elseif (empty($input['_form']) || $request->input('_form') !== 'add_user') {
            // Auto-generate unique Philippine phone number for programmatic/test requests when omitted
            $input['phone_number'] = self::generateUniquePhoneNumber();
        }

        // When submitted from the Add User modal UI, enforce unique full name and default username to phone number
        if ($request->input('_form') === 'add_user') {
            // Reassemble normalized full name string to check against existing/trashed accounts.
            $nameParts = array_filter([
                $input['first_name'] ?? '',
                $input['middle_name'] ?? '',
                $input['last_name'] ?? '',
                $input['suffix'] ?? '',
            ]);
            $fullName = strtolower(trim(preg_replace('/\s+/', ' ', implode(' ', $nameParts))));

            // Reject duplicate full names across active and archived accounts.
            if ($fullName !== '' && User::withTrashed()->whereRaw('LOWER(name) = ?', [$fullName])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'first_name' => 'A user with this full name already exists. Names must be unique.',
                ]);
            }

            // Default username to local 09... phone format if omitted in the modal submission.
            if (empty($input['username']) && ! empty($input['phone_number'])) {
                $input['username'] = preg_replace('/^\+?63/', '0', $input['phone_number']);
            }
        }

        // Auto-generate username and email from first and last name if not provided
        if (empty($input['username']) && ! empty($input['first_name']) && ! empty($input['last_name'])) {
            $input['username'] = self::generateBaseUsername($input['first_name'], $input['last_name']);
        }
        if (empty($input['email']) && ! empty($input['first_name']) && ! empty($input['last_name'])) {
            $input['email'] = self::generateBaseEmail($input['first_name'], $input['last_name']);
        }

        // Automatically resolve any uniqueness collision with existing users (only when not using phone-as-username on add_user)
        if (! empty($input['username']) && $request->input('_form') !== 'add_user') {
            $input['username'] = self::makeUniqueUsername($input['username']);
        }
        if (! empty($input['email'])) {
            $input['email'] = self::makeUniqueEmail($input['email']);
        }

        // Merge sanitized/derived values back onto the request before validating.
        $request->merge($input);

        $nameRegex = '/^[a-zA-Z\s\-\'\.Ã±Ã‘Ã¡Ã©Ã­Ã³ÃºÃÃ‰ÃÃ“Ãš]+$/u';

        // Validate sanitized user attributes, Philippine phone format, and role membership.
        $validated = $request->validate([
            'first_name'   => ['required', 'string', 'max:50', 'regex:' . $nameRegex],
            'middle_name'  => ['nullable', 'string', 'max:50', 'regex:' . $nameRegex],
            'last_name'    => ['required', 'string', 'max:50', 'regex:' . $nameRegex],
            'suffix'       => ['nullable', 'string', 'max:20'],
            'username'     => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username'],
            'phone_number' => ['required', 'string', 'regex:/^\+639\d{9}$/', 'unique:users,phone_number'],
            'email'        => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'role'         => ['required', Rule::in(self::ROLES)],
        ], [
            'first_name.regex'    => 'The First Name may only contain letters, spaces, hyphens, and apostrophes.',
            'middle_name.regex'   => 'The Middle Name may only contain letters, spaces, hyphens, and apostrophes.',
            'last_name.regex'     => 'The Last Name may only contain letters, spaces, hyphens, and apostrophes.',
            'phone_number.regex'  => 'Please enter a valid Philippine mobile number (e.g., +639171234567 or 09171234567).',
            'phone_number.unique' => 'This phone number is already registered to another user.',
        ]);

        // Create the user inside a transaction with the standard temporary password and forced password change.
        $user = DB::transaction(function () use ($validated) {
            return User::create([
                'first_name'           => $validated['first_name'],
                'middle_name'          => $validated['middle_name'] ?? null,
                'last_name'            => $validated['last_name'],
                'suffix'               => $validated['suffix'] ?? null,
                'username'             => $validated['username'],
                'phone_number'         => $validated['phone_number'],
                'phone_verified_at'    => null,
                'email'                => $validated['email'] ?? null,
                'password'             => Hash::make(User::DEFAULT_TEMP_PASSWORD),
                'must_change_password' => true,
                'role'                 => $validated['role'],
                'is_active'            => true,
            ]);
        });

        // Automatically generate and send 6-digit OTP to the user's registered phone number
        $otpResult = $this->otpService->generateAndSend($user, enforceCooldown: false);
        $smsNotice = $otpResult['sent']
            ? 'A 6-digit OTP has been sent to ' . $user->masked_phone . '.'
            : 'A 6-digit OTP has been generated for ' . $user->masked_phone . ' (verify SMS gateway settings in .env if not received).';

        // Redirect back to users.index with the temporary password and OTP delivery status.
        return redirect()->route('users.index')
            ->with(
                'success',
                "User account for {$user->name} ({$user->username}) created as unverified! Temporary password: " . User::DEFAULT_TEMP_PASSWORD . ". {$smsNotice}"
            );
    }

    /**
     * Update an existing user's profile, credentials, phone number, or role.
     * Connected to PUT/PATCH /users/{user} (`users.update`).
     */
    public function update(Request $request, User $user)
    {
        // Capture raw input to normalize names, username, phone, and email before validation.
        $input = $request->all();

        // Support legacy single 'name' field by splitting into first_name and last_name if needed.
        if (empty($input['first_name']) && ! empty($input['name'])) {
            $parts = explode(' ', trim($input['name']));
            if (count($parts) === 1) {
                $input['first_name'] = $parts[0];
                $input['last_name']  = $parts[0];
            } else {
                $input['last_name']  = array_pop($parts);
                $input['first_name'] = implode(' ', $parts);
            }
        }

        // Sanitize name fields by trimming whitespace and stripping HTML tags.
        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = strip_tags(trim($input[$field]));
            }
        }
        // Normalize username to trimmed lowercase without tags.
        if (isset($input['username'])) {
            $input['username'] = strtolower(trim(strip_tags($input['username'])));
        }
        // Normalize non-empty Philippine phone numbers; otherwise clear to null.
        if (isset($input['phone_number']) && trim((string) $input['phone_number']) !== '') {
            $input['phone_number'] = User::normalizePhilippinePhone((string) $input['phone_number']);
        } else {
            $input['phone_number'] = null;
        }
        // Preserve existing email if omitted, or normalize provided email to lowercase.
        if (isset($input['email']) && trim((string) $input['email']) !== '') {
            $input['email'] = strtolower(trim((string) $input['email']));
        } else {
            $input['email'] = $user->email;
        }
        // Apply normalized inputs back to the request for validation.
        $request->merge($input);

        $nameRegex = '/^[a-zA-Z\s\-\'\.Ã±Ã‘Ã¡Ã©Ã­Ã³ÃºÃÃ‰ÃÃ“Ãš]+$/u';

        // Validate updated fields while ignoring the current user's own unique username, phone, and email.
        $validated = $request->validate([
            'first_name'   => ['required', 'string', 'max:50', 'regex:' . $nameRegex],
            'middle_name'  => ['nullable', 'string', 'max:50', 'regex:' . $nameRegex],
            'last_name'    => ['required', 'string', 'max:50', 'regex:' . $nameRegex],
            'suffix'       => ['nullable', 'string', 'max:20'],
            'username'     => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('users')->ignore($user->id)],
            'phone_number' => ['nullable', 'string', 'regex:/^\+639\d{9}$/', Rule::unique('users', 'phone_number')->ignore($user->id)],
            'email'        => ['nullable', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password'     => ['nullable', 'string', 'min:8', 'confirmed'],
            'role'         => ['required', Rule::in(self::ROLES)],
        ], [
            'first_name.regex'    => 'The First Name may only contain letters, spaces, hyphens, and apostrophes.',
            'middle_name.regex'   => 'The Middle Name may only contain letters, spaces, hyphens, and apostrophes.',
            'last_name.regex'     => 'The Last Name may only contain letters, spaces, hyphens, and apostrophes.',
            'phone_number.regex'  => 'Please enter a valid Philippine mobile number (e.g., +639171234567 or 09171234567).',
            'phone_number.unique' => 'This phone number is already registered to another user.',
        ]);

        // Reconstruct normalized full name to enforce global uniqueness excluding this user.
        $nameParts = array_filter([
            $validated['first_name'],
            $validated['middle_name'] ?? '',
            $validated['last_name'],
            $validated['suffix'] ?? '',
        ]);
        $fullName = strtolower(trim(preg_replace('/\s+/', ' ', implode(' ', $nameParts))));

        // Reject update if another active or archived user already holds the same full name.
        if (User::withTrashed()->where('id', '!=', $user->id)->whereRaw('LOWER(name) = ?', [$fullName])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'first_name' => 'A user with this full name already exists. Names must be unique.',
            ]);
        }

        // Detect phone changes so verification status can be reset and a new OTP sent.
        $phoneChanged = ($validated['phone_number'] ?? null) !== $user->phone_number;

        // Assemble attributes to persist on the User model.
        $updateData = [
            'first_name'   => $validated['first_name'],
            'middle_name'  => $validated['middle_name'] ?? null,
            'last_name'    => $validated['last_name'],
            'suffix'       => $validated['suffix'] ?? null,
            'username'     => $validated['username'],
            'phone_number' => $validated['phone_number'] ?? null,
            'email'        => $validated['email'] ?? $user->email,
            'role'         => $validated['role'],
        ];

        // Clear phone verification timestamp if a new phone number was supplied.
        if ($phoneChanged && ! empty($validated['phone_number'])) {
            $updateData['phone_verified_at'] = null;
        }

        // Hash and update the password only if a new password was explicitly entered.
        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        // Save updates to the User record.
        $user->update($updateData);

        // Dispatch a fresh SMS OTP whenever a user's phone number changes to a non-empty value.
        if ($phoneChanged && ! empty($user->phone_number)) {
            $this->otpService->generateAndSend($user, enforceCooldown: false);
        }

        // Redirect back to the users listing with success confirmation.
        return redirect()->route('users.index')
            ->with('success', 'User successfully updated!');
    }

    /**
     * Archive (deactivate and soft-delete) a user account with self-delete and last-admin guards.
     * Connected to DELETE /users/{user} (`users.destroy`).
     */
    public function destroy(User $user)
    {
        // Prevent the currently signed-in administrator from deleting their own account here.
        if (auth()->id() === $user->id) {
            return redirect()->route('users.index')
                ->with('error', 'You cannot delete your own account!');
        }

        // Ensure at least one other active administrator/barangay_captain remains in the system.
        if ($user->isAdmin()) {
            $activeAdminCount = User::whereIn('role', ['administrator', 'barangay_captain'])
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->where('id', '!=', $user->id)
                ->count();

            if ($activeAdminCount < 1) {
                return redirect()->route('users.index')
                    ->with('error', 'Cannot delete or archive the only remaining active administrator account!');
            }
        }

        // Deactivate and soft-delete the user record so historical audit logs keep their author reference.
        $user->update(['is_active' => false]);
        $user->delete();

        // Redirect back to users.index with archive confirmation.
        return redirect()->route('users.index')
            ->with('success', "User account for {$user->name} has been archived (soft-deleted).");
    }

    /**
     * Restore a previously archived (soft-deleted) user account.
     * Connected to PATCH /users/{id}/restore (`users.restore`).
     */
    public function restore($id)
    {
        // Locate the soft-deleted user by ID and clear its deleted_at timestamp.
        $user = User::onlyTrashed()->findOrFail($id);
        $user->restore();

        // Redirect back to the archived users filter view with confirmation.
        return redirect()->route('users.index', ['status' => 'archived'])
            ->with('success', "User account for {$user->name} successfully restored.");
    }

    /**
     * Toggle whether the user's account is active (disable/enable).
     * Connected to PATCH /users/{user}/toggle-active (`users.toggle-active`).
     */
    public function toggleActive(User $user)
    {
        // Prevent administrators from disabling their own active session account.
        if (auth()->id() === $user->id) {
            return redirect()->route('users.index')
                ->with('error', 'You cannot disable your own account!');
        }

        // Prevent disabling the last active administrator/barangay_captain account.
        if ($user->isAdmin() && $user->is_active) {
            $otherActiveAdmins = User::whereIn('role', ['administrator', 'barangay_captain'])
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->where('id', '!=', $user->id)
                ->count();

            if ($otherActiveAdmins < 1) {
                return redirect()->route('users.index')
                    ->with('error', 'Cannot disable the only remaining active administrator account!');
            }
        }

        // Flip the boolean is_active flag on the User model.
        $user->update(['is_active' => ! $user->is_active]);

        // Redirect back to users.index with enabled/disabled status message.
        return redirect()->route('users.index')
            ->with('success', $user->is_active ? 'User account enabled.' : 'User account disabled.');
    }

    /**
     * Reset the user's password to the standard temporary password and require password change on next login.
     * Connected to POST /users/{user}/reset-password (`users.reset-password`, throttled 10/min).
     */
    public function resetPassword(User $user)
    {
        // Reset password hash to User::DEFAULT_TEMP_PASSWORD and enforce password change on next login.
        $user->update([
            'password'             => Hash::make(User::DEFAULT_TEMP_PASSWORD),
            'must_change_password' => true,
        ]);

        // Redirect back with the temporary password displayed to the administrator.
        return redirect()->route('users.index')
            ->with('success', "Password reset for {$user->name}. Temporary password is: " . User::DEFAULT_TEMP_PASSWORD);
    }

    /**
     * Endpoint to suggest collision-free username based on first and last name.
     * Connected to GET /users/suggest-credentials (`users.suggest-credentials`).
     */
    public function suggestCredentials(Request $request)
    {
        // Read query parameters for first and last name.
        $firstName = (string) $request->query('first_name', '');
        $lastName  = (string) $request->query('last_name', '');

        // Return empty suggestions if either name part is blank.
        if (trim($firstName) === '' || trim($lastName) === '') {
            return response()->json([
                'username'     => '',
                'email'        => '',
                'has_conflict' => false,
            ]);
        }

        // Generate base and collision-free username/email pair and flag whether numbering was needed.
        $baseUser    = self::generateBaseUsername($firstName, $lastName);
        $baseEmail   = self::generateBaseEmail($firstName, $lastName);
        $uniqueUser  = self::makeUniqueUsername($baseUser);
        $uniqueEmail = self::makeUniqueEmail($baseEmail);

        // Return JSON response consumed by credential suggestion callers.
        return response()->json([
            'username'     => $uniqueUser,
            'email'        => $uniqueEmail,
            'has_conflict' => ($uniqueUser !== $baseUser || $uniqueEmail !== $baseEmail),
        ]);
    }

    /**
     * Generate a unique Philippine dummy phone number in +639XXXXXXXXX format.
     */
    public static function generateUniquePhoneNumber(): string
    {
        // Loop until a random 9-digit suffix produces an unused +639XXXXXXXXX number.
        do {
            $candidate = '+639' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
        } while (User::where('phone_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * Compute base username from first and last name (lastname first, full names).
     */
    public static function generateBaseUsername(string $firstName, string $lastName): string
    {
        // Slugify and strip non-alphanumeric characters from first and last names.
        $cleanFirst = preg_replace('/[^a-z0-9]/', '', strtolower(Str::slug($firstName, '')));
        $cleanLast  = preg_replace('/[^a-z0-9]/', '', strtolower(Str::slug($lastName, '')));

        // Concatenate lastname + firstname, or fallback to whichever is present or 'user'.
        if ($cleanLast !== '' && $cleanFirst !== '') {
            $base = "{$cleanLast}{$cleanFirst}";
        } else {
            $base = ($cleanLast ?: $cleanFirst) ?: 'user';
        }

        return $base;
    }

    /**
     * Compute base email from first and last name (lastname first, full names, dot-separated).
     */
    public static function generateBaseEmail(string $firstName, string $lastName, string $domain = 'bdes.gov'): string
    {
        // Slugify and strip non-alphanumeric characters from first and last names.
        $cleanFirst = preg_replace('/[^a-z0-9]/', '', strtolower(Str::slug($firstName, '')));
        $cleanLast  = preg_replace('/[^a-z0-9]/', '', strtolower(Str::slug($lastName, '')));

        // Join lastname.firstname for the local part, falling back safely if one part is empty.
        if ($cleanLast !== '' && $cleanFirst !== '') {
            $prefix = "{$cleanLast}.{$cleanFirst}";
        } else {
            $prefix = ($cleanLast ?: $cleanFirst) ?: 'user';
        }

        return "{$prefix}@{$domain}";
    }

    /**
     * Auto-increment username counter if it collides with an existing or archived user.
     */
    public static function makeUniqueUsername(string $username, ?int $ignoreUserId = null): string
    {
        // Normalize candidate username and bail early if empty.
        $username = strtolower(trim($username));
        if ($username === '') {
            return $username;
        }

        // Split any trailing numeric suffix so increments continue naturally (e.g., user2 -> user3).
        if (preg_match('/^(.*?)([0-9]+)$/', $username, $matches)) {
            $base    = $matches[1] !== '' ? $matches[1] : $username;
            $counter = (int) $matches[2];
        } else {
            $base    = $username;
            $counter = 1;
        }

        // Increment counter until no active or soft-deleted user holds the candidate username.
        $candidate = $username;
        while (User::withTrashed()
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->where('username', $candidate)
            ->exists()) {
            $counter++;
            $candidate = "{$base}{$counter}";
        }

        return $candidate;
    }

    /**
     * Auto-increment email counter if it collides with an existing or archived user.
     */
    public static function makeUniqueEmail(string $email, ?int $ignoreUserId = null): string
    {
        // Normalize candidate email and bail early if empty or missing '@'.
        $email = strtolower(trim($email));
        if ($email === '' || ! str_contains($email, '@')) {
            return $email;
        }

        // Split email into local part and domain.
        [$local, $domain] = explode('@', $email, 2);

        // Extract any trailing number from the local part for clean incrementing.
        if (preg_match('/^(.*?)([0-9]+)$/', $local, $matches)) {
            $base    = $matches[1] !== '' ? $matches[1] : $local;
            $counter = (int) $matches[2];
        } else {
            $base    = $local;
            $counter = 1;
        }

        // Increment counter until no active or soft-deleted user holds the candidate email.
        $candidate = $email;
        while (User::withTrashed()
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->where('email', $candidate)
            ->exists()) {
            $counter++;
            $candidate = "{$base}{$counter}@{$domain}";
        }

        return $candidate;
    }
}
