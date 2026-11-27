<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Platform-level areas (hospitals, plans, roles, developer panel). Not delegable through permissions. */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'This area is only available to the platform administrator.');

        return $next($request);
    }
}
