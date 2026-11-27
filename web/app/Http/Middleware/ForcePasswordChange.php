<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Users flagged must_change_password can reach nothing but the password-change screen / API. */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'You must change your password before continuing.',
                    'error' => ['code' => 'password_change_required'],
                ], 403);
            }

            return redirect()->route('password.force');
        }

        return $next($request);
    }
}
