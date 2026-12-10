{{-- Wrap the form in the guest card layout (`resources/views/layouts/guest.blade.php` via `App\View\Components\GuestLayout`). --}}
<x-guest-layout>
    {{-- Inform the authenticated user why secondary password confirmation is required before accessing a sensitive route. --}}
    <div class="mb-4 text-sm text-gray-600">
        {{-- Render localized security prompt text via Laravel's `__()` translation helper. --}}
        {{ __('This is a secure area of the application. Please confirm your password before continuing.') }}
    </div>

    {{-- Submit the password confirmation form via POST to `ConfirmablePasswordController::store` (`route('password.confirm')` in `routes/auth.php`). --}}
    <form method="POST" action="{{ route('password.confirm') }}">
        {{-- Include Laravel's hidden CSRF token field (`_token`) required for POST request verification. --}}
        @csrf

        <!-- Password -->
        {{-- Container for the current password input field and its validation feedback. --}}
        <div>
            {{-- Render the accessible label (`resources/views/components/input-label.blade.php`) bound to the `password` input. --}}
            <x-input-label for="password" :value="__('Password')" />

            {{-- Render the styled password input (`resources/views/components/text-input.blade.php`) with browser current-password autofill enabled. --}}
            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            {{-- Display any server-side validation errors returned for the `password` field (`resources/views/components/input-error.blade.php`). --}}
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        {{-- Right-aligned action row containing the confirmation submit button. --}}
        <div class="flex justify-end mt-4">
            {{-- Render the primary submit button (`resources/views/components/primary-button.blade.php`) to verify the password and proceed to the intended URL. --}}
            <x-primary-button>
                {{-- Localized label for the confirm submit button. --}}
                {{ __('Confirm') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
