{{-- Wrap the email verification prompt in `resources/views/layouts/guest.blade.php` (`App\View\Components\GuestLayout`). --}}
<x-guest-layout>
    {{-- Introductory message rendered by `EmailVerificationPromptController` (`route('verification.notice')`) explaining the email verification step. --}}
    <div class="mb-4 text-sm text-gray-600">
        {{-- Localized instructions prompting the newly registered user to click the emailed verification link. --}}
        {{ __('Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.') }}
    </div>

    {{-- Show confirmation banner when `EmailVerificationNotificationController::store` flashes `status = 'verification-link-sent'`. --}}
    @if (session('status') == 'verification-link-sent')
        {{-- Green status message confirming a fresh verification link was dispatched. --}}
        <div class="mb-4 font-medium text-sm text-green-600">
            {{-- Localized confirmation text. --}}
            {{ __('A new verification link has been sent to the email address you provided during registration.') }}
        </div>
    @endif

    {{-- Action row placing the resend-verification form and logout form on opposite sides. --}}
    <div class="mt-4 flex items-center justify-between">
        {{-- Form submitting POST to `EmailVerificationNotificationController::store` (`route('verification.send')` in `routes/auth.php`). --}}
        <form method="POST" action="{{ route('verification.send') }}">
            {{-- Include Laravel's CSRF token field for POST request protection. --}}
            @csrf

            {{-- Wrapper around the resend button. --}}
            <div>
                {{-- Primary submit button (`resources/views/components/primary-button.blade.php`) requesting another verification email. --}}
                <x-primary-button>
                    {{-- Localized button text. --}}
                    {{ __('Resend Verification Email') }}
                </x-primary-button>
            </div>
        </form>

        {{-- Form submitting POST to `AuthenticatedSessionController::destroy` (`route('logout')` in `routes/auth.php`). --}}
        <form method="POST" action="{{ route('logout') }}">
            {{-- Include CSRF token required for logout POST submission. --}}
            @csrf

            {{-- Link-styled submit button allowing the user to sign out of their unverified session. --}}
            <button type="submit" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                {{-- Localized logout label. --}}
                {{ __('Log Out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
