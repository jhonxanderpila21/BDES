{{-- Wrap the user registration form in `resources/views/layouts/guest.blade.php` (`App\View\Components\GuestLayout`). --}}
<x-guest-layout>
    {{-- Submit registration details via POST to `RegisteredUserController::store` (`route('register')` in `routes/auth.php`). --}}
    <form method="POST" action="{{ route('register') }}">
        {{-- Include Laravel's CSRF token field to protect the POST submission. --}}
        @csrf

        <!-- Name -->
        {{-- Container for the user's full name input and validation errors. --}}
        <div>
            {{-- Render label (`resources/views/components/input-label.blade.php`) for `#name`. --}}
            <x-input-label for="name" :value="__('Name')" />
            {{-- Render text input (`resources/views/components/text-input.blade.php`) retaining `old('name')` on validation failure. --}}
            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            {{-- Display server validation errors for `name` via `resources/views/components/input-error.blade.php`. --}}
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <!-- Email Address -->
        {{-- Container for the email address field spaced below the name field. --}}
        <div class="mt-4">
            {{-- Render localized label for `#email`. --}}
            <x-input-label for="email" :value="__('Email')" />
            {{-- Render email input preserving `old('email')` and hinting `username` autocomplete for credential managers. --}}
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            {{-- Display server validation errors for `email`. --}}
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        {{-- Container for the account password field. --}}
        <div class="mt-4">
            {{-- Render localized label for `#password`. --}}
            <x-input-label for="password" :value="__('Password')" />

            {{-- Render required password input with `new-password` autocomplete behavior. --}}
            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="new-password" />

            {{-- Display server validation errors for `password`. --}}
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        {{-- Container for matching password confirmation required by Laravel's `confirmed` validation rule. --}}
        <div class="mt-4">
            {{-- Render localized label for `#password_confirmation`. --}}
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />

            {{-- Render required confirmation input matching `password`. --}}
            <x-text-input id="password_confirmation" class="block mt-1 w-full"
                            type="password"
                            name="password_confirmation" required autocomplete="new-password" />

            {{-- Display server validation errors for `password_confirmation`. --}}
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        {{-- Footer action bar linking existing users to login and submitting registration. --}}
        <div class="flex items-center justify-end mt-4">
            {{-- Navigation link to `route('login')` (`AuthenticatedSessionController::create`) for already registered users. --}}
            <a class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" href="{{ route('login') }}">
                {{-- Localized link text. --}}
                {{ __('Already registered?') }}
            </a>

            {{-- Primary submit button (`resources/views/components/primary-button.blade.php`) creating the user account. --}}
            <x-primary-button class="ms-4">
                {{-- Localized submit button label. --}}
                {{ __('Register') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
