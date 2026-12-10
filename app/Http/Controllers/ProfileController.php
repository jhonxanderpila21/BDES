<?php

// Controller namespace for HTTP request handlers.
namespace App\Http\Controllers;

// Form request validating profile updates (app/Http/Requests/ProfileUpdateRequest.php).
use App\Http\Requests\ProfileUpdateRequest;
// HTTP redirect response type hint.
use Illuminate\Http\RedirectResponse;
// Incoming HTTP request object.
use Illuminate\Http\Request;
// Auth facade for logging out the authenticated user.
use Illuminate\Support\Facades\Auth;
// Redirect facade for generating named-route and URL redirects.
use Illuminate\Support\Facades\Redirect;
// Blade view response type hint.
use Illuminate\View\View;

/**
 * Handles viewing, updating, and deleting the authenticated user's own profile.
 * Connected to routes `profile.edit`, `profile.update`, and `profile.destroy` in routes/web.php.
 */
class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     * Renders resources/views/profile/edit.blade.php with the current User model.
     */
    public function edit(Request $request): View
    {
        // Pass the authenticated User instance from the request to the profile edit view.
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     * Connected to PATCH /profile (`profile.update`) and validated by ProfileUpdateRequest.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        // Populate validated attributes onto the authenticated User model.
        $request->user()->fill($request->validated());

        // Reset email verification timestamp whenever the user's email address changes.
        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        // Persist the updated profile attributes to the database.
        $request->user()->save();

        // Redirect back to the profile edit page with a status flash for the UI banner.
        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     * Connected to DELETE /profile (`profile.destroy`) with password confirmation and last-admin protection.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Validate the user's current password inside the dedicated 'userDeletion' error bag.
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        // Retrieve the currently authenticated User model.
        $user = $request->user();

        // Prevent removing the last active administrator/barangay_captain so the system stays administrable.
        if ($user->isAdmin()) {
            // Count other active, non-soft-deleted admin accounts excluding the current user.
            $otherActiveAdmins = User::whereIn('role', ['administrator', 'barangay_captain'])
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->where('id', '!=', $user->id)
                ->count();

            // Abort deletion with an error flash if no other active admin remains.
            if ($otherActiveAdmins < 1) {
                return Redirect::route('profile.edit')->with('error', 'Cannot delete the only remaining active administrator account.');
            }
        }

        // End the user's authenticated session before deactivating and soft-deleting the account.
        Auth::logout();

        // Mark the account inactive and soft-delete the User record.
        $user->update(['is_active' => false]);
        $user->delete();

        // Invalidate the current session and rotate the CSRF token for security.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Redirect the former user back to the application root URL.
        return Redirect::to('/');
    }
}
