<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import the User Eloquent model to persist newly registered users in the `users` table.
use App\Models\User;
// Import Laravel's Registered event fired after creating a new user account.
use Illuminate\Auth\Events\Registered;
// Import RedirectResponse for redirecting to the dashboard after registration.
use Illuminate\Http\RedirectResponse;
// Import Request to read registration form inputs (`name`, `email`, `password`).
use Illuminate\Http\Request;
// Import Auth facade to log the newly created user into the session immediately.
use Illuminate\Support\Facades\Auth;
// Import Hash facade to hash the user's password before database insertion.
use Illuminate\Support\Facades\Hash;
// Import validation Rules (`Rules\Password::defaults()`).
use Illuminate\Validation\Rules;
// Import ValidationException for PHPDoc type documentation.
use Illuminate\Validation\ValidationException;
// Import View for rendering the registration form.
use Illuminate\View\View;

/**
 * Handles self-service user registration (standard Laravel Breeze scaffold).
 * Connected to guest routes `register` (GET/POST) in `routes/auth.php` and `resources/views/auth/register.blade.php`.
 */
class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        // Render the `resources/views/auth/register.blade.php` Blade template.
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        // Validate the submitted registration fields before creating a User record.
        $request->validate([
            // Full display name is required as a string up to 255 characters.
            'name' => ['required', 'string', 'max:255'],
            // Email must be lowercase, valid email syntax, max 255 chars, and unique in the `users` table.
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            // Password must match `password_confirmation` and meet `Rules\Password::defaults()` requirements.
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Create and persist the new User record in the `users` table.
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            // Hash the plain-text password using the application's configured hashing algorithm.
            'password' => Hash::make($request->password),
        ]);

        // Dispatch Laravel's `Registered` event (triggers email verification listeners if enabled).
        event(new Registered($user));

        // Authenticate the newly created user into the current web session.
        Auth::login($user);

        // Redirect to the `dashboard` route using a relative URL (`absolute: false`).
        return redirect(route('dashboard', absolute: false));
    }
}
