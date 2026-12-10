{{-- Wrap the mandatory first-time password change view in `resources/views/layouts/guest.blade.php` (`App\View\Components\GuestLayout`). --}}
<x-guest-layout>
    <!-- Session Status -->
    {{-- Display any flashed session status banner (e.g., prompt from `AuthenticatedSessionController::store` when `must_change_password` is true) via `resources/views/components/auth-session-status.blade.php`. --}}
    <x-auth-session-status class="mb-4" :status="session('status')" />

    {{-- Centered page header with key icon, heading, and security explanation for users logging in with an admin-issued temporary password. --}}
    <div class="mb-6 text-center">
        {{-- Circular icon badge styled with indigo accents. --}}
        <div class="w-12 h-12 rounded-full bg-indigo-50 border border-indigo-100 flex items-center justify-center mx-auto mb-3 text-indigo-600">
            {{-- Font Awesome key icon indicating password setup. --}}
            <i class="fas fa-key text-lg"></i>
        </div>
        {{-- Page heading shown to users redirected by `EnsurePasswordChanged` middleware or `AuthenticatedSessionController`. --}}
        <h2 class="text-xl font-bold text-gray-900">Change Temporary Password</h2>
        {{-- Subheading explaining that setting a personal password is required before accessing the dashboard. --}}
        <p class="text-sm text-gray-500 mt-1">
            For your security, please set a new personal password before accessing your dashboard.
        </p>
    </div>

    {{-- Form submitting the new personal password via POST to `FirstTimePasswordController::update` (`route('password.first-time.update')` in `routes/auth.php`). --}}
    <form method="POST" action="{{ route('password.first-time.update') }}" class="space-y-4">
        {{-- Include Laravel's CSRF token field for POST request protection. --}}
        @csrf

        <!-- New Password -->
        {{-- Field group for the new password input, interactive strength checklist, and non-strength validation errors. --}}
        <div>
            {{-- Accessible label associated with the `#password` input. --}}
            <label for="password" class="block text-sm font-medium text-gray-700 mb-1.5">
                New Password
            </label>
            {{-- Required new password field with autofocus and `new-password` autocomplete hint for password managers. --}}
            <input
                id="password"
                type="password"
                name="password"
                required
                autofocus
                autocomplete="new-password"
                placeholder="Enter new strong password"
                class="w-full px-3.5 py-2.5 bg-white border border-gray-300 rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
            />

            {{-- Filter out password-strength rule messages because `<x-password-checklist>` already highlights them inline. --}}
            @php
                // Collect `password` validation errors and exclude rules represented in `x-password-checklist` so they are not duplicated below.
                $otherPasswordErrors = collect($errors->get('password'))->reject(function ($msg) {
                    // Normalize message text to lowercase for case-insensitive substring matching.
                    $lower = strtolower((string) $msg);
                    // Exclude errors about 8-character minimum, uppercase, lowercase, number, or letter requirements.
                    return str_contains($lower, 'at least 8 characters')
                        || str_contains($lower, 'uppercase')
                        || str_contains($lower, 'lowercase')
                        || str_contains($lower, 'one number')
                        || str_contains($lower, 'one letter');
                // Re-index the filtered collection into a plain array for `<x-input-error>`.
                })->values()->all();
            @endphp

            {{-- Render the live client- and server-aware password rules checklist (`resources/views/components/password-checklist.blade.php`) bound to `#password`. --}}
            <x-password-checklist input-id="password" :errors="$errors->get('password')" />

            {{-- Display remaining `password` errors (e.g., confirmation mismatch or reusing the temporary password) via `resources/views/components/input-error.blade.php`. --}}
            <x-input-error :messages="$otherPasswordErrors" class="mt-1.5 text-xs text-red-600" />
        </div>

        <!-- Confirm New Password -->
        {{-- Field group for confirming the new password (`password_confirmation` validated by `confirmed` rule in `FirstTimePasswordController::update`). --}}
        <div>
            {{-- Accessible label associated with `#password_confirmation`. --}}
            <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1.5">
                Confirm Password
            </label>
            {{-- Required confirmation input matching the `new-password` autocomplete context. --}}
            <input
                id="password_confirmation"
                type="password"
                name="password_confirmation"
                required
                autocomplete="new-password"
                placeholder="Re-enter new password"
                class="w-full px-3.5 py-2.5 bg-white border border-gray-300 rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
            />
            {{-- Render any validation errors targeted specifically at `password_confirmation`. --}}
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1.5 text-xs text-red-600" />
        </div>

        <!-- Submit Button -->
        {{-- Submit action wrapper to save the new password and clear `must_change_password`. --}}
        <div class="pt-2">
            {{-- Full-width primary submit button triggering `FirstTimePasswordController::update`. --}}
            <button
                type="submit"
                class="w-full flex justify-center items-center gap-2 py-2.5 px-4 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-sm font-semibold rounded-lg shadow-sm hover:shadow transition-all focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
            >
                {{-- Font Awesome save icon. --}}
                <i class="fas fa-floppy-disk text-sm"></i>
                {{-- Button label indicating saving the password unlocks dashboard access. --}}
                <span>Save New Password &amp; Continue</span>
            </button>
        </div>
    </form>

    {{-- Footer section allowing the user to log out instead of completing the temporary password change now. --}}
    <div class="mt-6 pt-4 border-t border-gray-100 text-center">
        {{-- Logout form submitting POST to `AuthenticatedSessionController::destroy` (`route('logout')` in `routes/auth.php`). --}}
        <form method="POST" action="{{ route('logout') }}">
            {{-- Include CSRF token required for logout POST submission. --}}
            @csrf
            {{-- Subtle sign-out button styled as a text link with an exit icon. --}}
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-500 hover:text-gray-800 transition-colors"
            >
                {{-- Font Awesome sign-out arrow icon. --}}
                <i class="fas fa-arrow-right-from-bracket text-xs"></i>
                {{-- Sign-out action label. --}}
                <span>Sign out</span>
            </button>
        </form>
    </div>
</x-guest-layout>
