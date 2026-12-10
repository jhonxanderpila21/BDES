<?php

// HTTP middleware namespace.
namespace App\Http\Middleware;

// Closure type hint for the next middleware/controller handler in the HTTP pipeline.
use Closure;
// Incoming HTTP request carrying the authenticated user and session.
use Illuminate\Http\Request;
// Auth facade used to log out deactivated users from the `web` session guard.
use Illuminate\Support\Facades\Auth;
// Symfony base HTTP response returned by middleware.
use Symfony\Component\HttpFoundation\Response;

/**
 * Active-account guard appended to the `web` middleware group in `bootstrap/app.php`.
 * Terminates existing sessions immediately if an administrator deactivates a user's `is_active` flag.
 */
class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     *
     * If the authenticated user has been deactivated/disabled, log them out
     * and redirect them to the login screen with an informative error message.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Check whether a logged-in `App\Models\User` has `is_active` set to false.
        if ($request->user() && ! $request->user()->is_active) {
            // End the user's authenticated session on the `web` guard.
            Auth::guard('web')->logout();

            // Flush all session data so no stale authenticated state persists.
            $request->session()->invalidate();
            // Rotate the CSRF token to prevent session fixation or reuse of the old token.
            $request->session()->regenerateToken();

            // Redirect back to the `login` route (`routes/auth.php`) with a flashed `error` banner message.
            return redirect()->route('login')
                ->with('error', 'Your account has been deactivated. Please contact your system administrator.');
        }

        // Guest or active user: proceed down the middleware/route pipeline.
        return $next($request);
    }
}

