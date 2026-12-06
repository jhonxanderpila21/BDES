<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @if (session('error'))
        <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-xs font-medium text-red-700 flex items-center gap-2">
            <i class="fas fa-circle-exclamation text-red-500"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <div class="mb-6 text-center">
        <h2 class="text-xl font-bold text-gray-900">Sign in to your account</h2>
        <p class="text-sm text-gray-500 mt-1">Welcome back! Please enter your credentials</p>
    </div>

    <form id="loginForm" method="POST" action="{{ route('login') }}" novalidate class="space-y-4">
        @csrf

        <!-- Username -->
        <div>
            <label for="username" class="block text-sm font-medium text-gray-700 mb-1.5">
                Phone Number / Username
            </label>
            <input
                id="username"
                type="text"
                name="username"
                value="{{ old('username') }}"
                {{ $errors->has('password') && !$errors->has('username') ? '' : 'autofocus' }}
                autocomplete="username"
                placeholder="Enter your phone number or username"
                class="w-full px-3.5 py-2.5 bg-white border {{ $errors->has('username') || $errors->has('email') ? 'border-red-500 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-blue-500 focus:border-blue-500' }} rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 transition-colors"
            />
            <p id="username-client-error" class="mt-1.5 text-xs text-red-600 hidden">Please enter your username.</p>
            <x-input-error id="username-server-error" :messages="$errors->get('username')" class="mt-1.5 text-xs text-red-600" />
            <x-input-error :messages="$errors->get('email')" class="mt-1.5 text-xs text-red-600" />
        </div>

        <!-- Password -->
        <div>
            <label for="password" class="block text-sm font-medium text-gray-700 mb-1.5">
                Password
            </label>
            <input
                id="password"
                type="password"
                name="password"
                {{ $errors->has('password') && !$errors->has('username') ? 'autofocus' : '' }}
                autocomplete="current-password"
                placeholder="Enter your password"
                class="w-full px-3.5 py-2.5 bg-white border {{ $errors->has('password') ? 'border-red-500 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-blue-500 focus:border-blue-500' }} rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 transition-colors"
            />
            <p id="password-client-error" class="mt-1.5 text-xs text-red-600 hidden">Please enter your password.</p>
            <x-input-error id="password-server-error" :messages="$errors->get('password')" class="mt-1.5 text-xs text-red-600" />
        </div>

        <!-- Remember Me & Forgot Password -->
        <div class="flex items-center justify-between pt-1">
            <label for="remember_me" class="inline-flex items-center cursor-pointer select-none">
                <input
                    id="remember_me"
                    type="checkbox"
                    name="remember"
                    class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 cursor-pointer"
                />
                <span class="ml-2.5 text-sm text-gray-600">
                    Remember me
                </span>
            </label>

            @if (Route::has('password.request'))
                <a class="text-xs text-blue-600 hover:text-blue-800 font-medium transition-colors" href="{{ route('password.request') }}">
                    Forgot password?
                </a>
            @endif
        </div>

        <!-- Submit Button -->
        <div class="pt-2">
            <button
                type="submit"
                class="w-full flex justify-center items-center gap-2 py-2.5 px-4 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-sm font-semibold rounded-lg shadow-sm hover:shadow transition-all focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
            >
                <i class="fas fa-right-to-bracket text-sm"></i>
                <span>Sign In</span>
            </button>
        </div>
    </form>

    <script>
        (function () {
            const form = document.getElementById('loginForm');
            const usernameInput = document.getElementById('username');
            const passwordInput = document.getElementById('password');
            const usernameError = document.getElementById('username-client-error');
            const passwordError = document.getElementById('password-client-error');
            const usernameServerError = document.getElementById('username-server-error');
            const passwordServerError = document.getElementById('password-server-error');

            function setFieldError(input, errorEl, serverErrorEl, hasError) {
                if (serverErrorEl) {
                    serverErrorEl.classList.add('hidden');
                }
                if (hasError) {
                    errorEl.classList.remove('hidden');
                    input.classList.remove('border-gray-300', 'focus:ring-blue-500', 'focus:border-blue-500');
                    input.classList.add('border-red-500', 'focus:ring-red-500', 'focus:border-red-500');
                } else {
                    errorEl.classList.add('hidden');
                    input.classList.remove('border-red-500', 'focus:ring-red-500', 'focus:border-red-500');
                    input.classList.add('border-gray-300', 'focus:ring-blue-500', 'focus:border-blue-500');
                }
            }

            usernameInput.addEventListener('input', function () {
                if (usernameInput.value.trim() !== '') {
                    setFieldError(usernameInput, usernameError, usernameServerError, false);
                }
            });

            passwordInput.addEventListener('input', function () {
                if (passwordInput.value !== '') {
                    setFieldError(passwordInput, passwordError, passwordServerError, false);
                }
            });

            form.addEventListener('submit', function (e) {
                const isUsernameEmpty = usernameInput.value.trim() === '';
                const isPasswordEmpty = passwordInput.value === '';

                setFieldError(usernameInput, usernameError, usernameServerError, isUsernameEmpty);
                setFieldError(passwordInput, passwordError, passwordServerError, isPasswordEmpty);

                if (isUsernameEmpty || isPasswordEmpty) {
                    e.preventDefault();
                    if (isUsernameEmpty) {
                        usernameInput.focus();
                    } else {
                        passwordInput.focus();
                    }
                }
            });
        })();
    </script>
</x-guest-layout>
