<?php

// HTTP middleware namespace.
namespace App\Http\Middleware;

// Closure type hint representing the next handler in the HTTP middleware stack.
use Closure;
// Incoming HTTP request carrying the authenticated user model.
use Illuminate\Http\Request;
// Symfony HTTP response returned by middleware.
use Symfony\Component\HttpFoundation\Response;

/**
 * Role-based authorization middleware aliased as `role` in `bootstrap/app.php`.
 * Applied to route groups in `routes/web.php` (e.g. `role:administrator,barangay_captain`) to restrict access by `User::$role`.
 */
class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Reject unauthenticated requests or users whose `role` column is not in the variadic `$roles` list.
        if (!$request->user() || !in_array($request->user()->role, $roles)) {
            // Return HTTP 403 Forbidden and stop request execution before reaching the controller.
            abort(403, 'Unauthorized action.');
        }

        // User holds an allowed role; pass the request to the next middleware or controller action.
        return $next($request);
    }
}
