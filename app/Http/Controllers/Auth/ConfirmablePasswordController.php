<?php

// Declare the Auth controllers namespace so Laravel routes in routes/auth.php can resolve this controller.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import RedirectResponse for return type hints on POST confirmation redirects.
use Illuminate\Http\RedirectResponse;
// Import Request to read the authenticated user and submitted password input.
use Illuminate\Http\Request;
// Import Auth facade to verify the user's password against the 'web' session guard.
use Illuminate\Support\Facades\Auth;
// Import ValidationException to return field-level password validation errors on failure.
use Illuminate\Validation\ValidationException;
// Import View for the GET confirm-password form return type hint.
use Illuminate\View\View;

/**
 * Handles secondary password confirmation before accessing sensitive routes protected by `password.confirm` middleware.
 * Connected to `confirm-password` routes in routes/auth.php and renders resources/views/auth/confirm-password.blade.php.
 */
class ConfirmablePasswordController extends Controller
{
    /**
     * Show the confirm password view.
     * Invoked by GET /confirm-password (`password.confirm` route in routes/auth.php).
     */
    public function show(): View
    {
        // Render the Blade form where the logged-in user re-enters their password.
        return view('auth.confirm-password');
    }

    /**
     * Confirm the user's password.
     * Invoked by POST /confirm-password (`password.confirm.store` / form submission in routes/auth.php).
     */
    public function store(Request $request): RedirectResponse
    {
        // Re-validate the current user's email and submitted password using the 'web' guard without logging out.
        if (! Auth::guard('web')->validate([
            'email' => $request->user()->email, // Match against the currently authenticated user's email.
            'password' => $request->password, // Check the plain-text password entered in the confirmation form.
        ])) {
            // Throw a validation error on the 'password' field using Laravel's localized auth.password message.
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        // Record the confirmation timestamp in the session so Laravel's RequirePassword middleware allows subsequent sensitive actions.
        $request->session()->put('auth.password_confirmed_at', time());

        // Redirect back to the originally intended protected URL, or fall back to the 'dashboard' route in routes/web.php.
        return redirect()->intended(route('dashboard', absolute: false));
    }
}
