<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveApiUser
{
    /**
     * Reject API tokens whose owner was deactivated or never had admin-area access.
     *
     * Mirrors the login check (inactive accounts are refused) and AdminMiddleware
     * (staff role or at least one permission). Per-endpoint permissions are still
     * enforced by the `permission:` middleware on each route.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->isActive()) {
            abort(403, 'This account is inactive.');
        }

        if (! $user->isStaff() && $user->getAllPermissions()->isEmpty()) {
            abort(403, 'This account does not have admin access.');
        }

        return $next($request);
    }
}
