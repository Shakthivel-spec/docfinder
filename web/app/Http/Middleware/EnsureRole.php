<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('role:admin') or 'role:doctor,admin'.
 * Authorisation of individual resources is still enforced by policies; this is the coarse gate.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        $allowed = $user && collect($roles)->contains(fn (string $r) => Role::tryFrom($r) === $user->role);

        if (! $allowed) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'You do not have access to this resource.', 'error' => ['code' => 'forbidden']], 403);
            }

            abort(403, 'You do not have access to this area.');
        }

        return $next($request);
    }
}
