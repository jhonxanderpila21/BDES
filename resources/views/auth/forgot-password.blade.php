{{-- Wrap the SMS password reset request form in `resources/views/layouts/guest.blade.php` (`App\View\Components\GuestLayout`). --}}
<x-guest-layout>
    <!-- Session Status -->
    {{-- Display any flashed session `status` message (such as SMS dispatch confirmation from `PasswordResetLinkController::store`) via `resources/views/components/auth-session-status.blade.php`. --}}
    <x-auth-session-status class="mb-4" :status="session('status')" />

    {{-- When running in demo/non-production SMS mode, `PasswordResetLinkController::store` flashes `demo_reset_link` so testers can click the reset URL directly. --}}
    @if (session('demo_reset_link'))
        {{-- Highlighted callout box displaying the generated password reset URL for local/demo testing. --}}
        <div class="mb-4 p-3.5 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900 space-y-1.5">
            {{-- Header label with flask icon denoting demo mode. --}}
            <div class="font-bold flex items-center gap-1.5 text-blue-800">
                {{-- Font Awesome flask icon. --}}
                <i class="fas fa-flask"></i>
                {{-- Demo link title. --}}
                <span>Demo SMS Password Reset Link:</span>
            </div>
            {{-- Clickable reset link pointing to `route('password.reset')` (`NewPasswordController::create`). --}}
            <a href="{{ session('demo_reset_link') }}" class="block break-all text-blue-600 hover:text-blue-800 font-semibold underline">
                {{-- Output the flashed reset URL string. --}}
                {{ session('demo_reset_link') }}
            </a>
        </div>
    @endif

    {{-- Centered page heading explaining the SMS-based password reset flow. --}}
    <div class="mb-6 text-center">
        {{-- Circular icon container with blue styling matching the BDES guest theme. --}}
        <div class="w-12 h-12 rounded-full bg-blue-50 border border-blue-100 flex items-center justify-center mx-auto mb-3 text-blue-600">
            {{-- Font Awesome mobile phone icon indicating SMS delivery. --}}
            <i class="fas fa-mobile-screen-button text-lg"></i>
        </div>
        {{-- Form title. --}}
        <h2 class="text-xl font-bold text-gray-900">Forgot your password?</h2>
        {{-- Explanatory instructions telling the user a reset link will be sent via SMS. --}}
        <p class="text-sm text-gray-600 mt-1">
            Enter your registered phone number and we will send a password reset link directly to your phone via SMS.
        </p>
    </div>

    {{-- Form submitting the user's phone number via POST to `PasswordResetLinkController::store` (`route('password.email')` in `routes/auth.php`). --}}
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        {{-- Include Laravel's CSRF token field for POST request validation. --}}
        @csrf

        <!-- Phone Number -->
        {{-- Field group for entering the registered Philippine mobile number. --}}
        <div>
            {{-- Accessible label bound to `#phone_number`. --}}
            <label for="phone_number" class="block text-sm font-medium text-gray-700 mb-1.5">
                Phone Number
            </label>
            {{-- Telephone input pre-populated with previous input or `+63`, normalized server-side by `User::normalizePhilippinePhone()`. --}}
            <input
                id="phone_number"
                type="tel"
                name="phone_number"
                value="{{ old('phone_number', '+63') }}"
                required
                autofocus
                placeholder="+639171234567 or 09171234567"
                class="w-full px-3.5 py-2.5 bg-white border border-gray-300 rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
            />
            {{-- Render validation errors for `phone_number` (missing, invalid format, or unregistered number) via `resources/views/components/input-error.blade.php`. --}}
            <x-input-error :messages="$errors->get('phone_number')" class="mt-1.5 text-xs text-red-600" />
        </div>

        {{-- Action wrapper for the SMS reset request button. --}}
        <div class="pt-2">
            {{-- Full-width submit button dispatching the SMS reset link via `App\Services\SmsService`. --}}
            <button
                type="submit"
                class="w-full flex justify-center items-center gap-2 py-2.5 px-4 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-sm font-semibold rounded-lg shadow-sm hover:shadow transition-all focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
            >
                {{-- Font Awesome paper-plane send icon. --}}
                <i class="fas fa-paper-plane text-sm"></i>
                {{-- Submit button text. --}}
                <span>Send Password Reset Link via SMS</span>
            </button>
        </div>
    </form>

    {{-- Footer navigation link returning to the login page (`route('login')`). --}}
    <div class="mt-6 pt-4 border-t border-gray-100 text-center">
        {{-- Anchor navigating back to `AuthenticatedSessionController::create` (`resources/views/auth/login.blade.php`). --}}
        <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-600 hover:text-blue-800 transition-colors">
            {{-- Font Awesome left-arrow icon. --}}
            <i class="fas fa-arrow-left text-xs"></i>
            {{-- Link label. --}}
            <span>Back to Sign In</span>
        </a>
    </div>
</x-guest-layout>
