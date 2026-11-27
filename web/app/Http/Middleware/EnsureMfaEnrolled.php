<?php

namespace App\Http\Middleware;

use App\Services\MfaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** When two-step verification is mandatory for the signed-in account (super admins, if the deployment enforces it), nothing but its set-up page opens until it is on. */
class EnsureMfaEnrolled
{
    public function __construct(private readonly MfaService $mfa) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $this->mfa->mustEnrol($user)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Two-step verification must be set up on the web console before you can continue.',
                    'error' => ['code' => 'mfa_setup_required'],
                ], 403);
            }

            return redirect()->route('account.security')->with('error', 'Your organisation requires two-step verification. Please set it up to continue.');
        }

        return $next($request);
    }
}
