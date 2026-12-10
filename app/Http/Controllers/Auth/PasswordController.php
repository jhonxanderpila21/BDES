<?php

// Declare the Auth controllers namespace matching the app/Http/Controllers/Auth directory structure.
namespace App\Http\Controllers\Auth;

// Import the base Controller class shared across HTTP controllers.
use App\Http\Controllers\Controller;
// Import RedirectResponse for redirecting back to the profile settings page.
use Illuminate\Http\RedirectResponse;
// Import Request to read password inputs and the authenticated user.
use Illuminate\Http\Request;
// Import Hash facade to hash the updated password before saving.
use Illuminate\Support\Facades\Hash;
// Import Password rule builder to apply Laravel's default password strength rules.
use Illuminate\Validation\Rules\Password;

/**
 * Handles voluntary password changes for authenticated users from their profile settings.
 * Connected to route `password.update` (`PUT password`) in `routes/auth.php`,
 * submitted by the password form in `resources/views/profile/edit.blade.php`.
 */
class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        // Validate into the `updatePassword` error bag so profile info and password form errors stay isolated in `profile/edit.blade.php`.
        $validated = $request->validateWithBag('updatePassword', [
            // Require and verify the user's current password against the authenticated session user.
            'current_password' => ['required', 'current_password'],
            // Require a new password meeting default strength rules and matching `password_confirmation`.
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        // Update the authenticated user's `password` column on the `users` table with the hashed new password.
        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Redirect back to the profile view with a status flash (`password-updated`) to show a confirmation message.
        return back()->with('status', 'password-updated');
    }
}
