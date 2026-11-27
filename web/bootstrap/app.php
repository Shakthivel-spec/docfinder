<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForcePasswordChange;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'permission' => EnsurePermission::class,
            'super' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'hospital.scope' => \App\Http\Middleware\EnforceHospitalScope::class,
            'active' => EnsureAccountActive::class,
            'password.changed' => ForcePasswordChange::class,
            'mfa.enrolled' => \App\Http\Middleware\EnsureMfaEnrolled::class,
        ]);

        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Password changes sign out the user's other browser sessions.
        $middleware->web(append: [
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            // Admin pop-up forms: a redirect after a successful save becomes {"redirect": url} for XHR/JSON requests.
            \App\Http\Middleware\AjaxRedirect::class,
        ]);

        // Behind a TLS-terminating proxy in production.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ? explode(',', env('TRUSTED_PROXIES')) : null);

        // Staff areas send guests to the staff sign-in; everything else (patient pages) to the patient sign-in.
        $middleware->redirectGuestsTo(fn (Request $request) => route(match (true) {
            $request->is('patient', 'patient/*') => 'patient.login',
            $request->is('doctor', 'doctor/*') => 'doctor.login',
            default => 'admin.login',
        }));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        // Expected, user-caused outcomes (slot taken, deadline passed...). They are answered with 4xx
        // and are not errors, so they must not flood the error log or alerting.
        $exceptions->dontReport(\App\Exceptions\BookingRuleException::class);

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json(['message' => 'Unauthenticated.', 'error' => ['code' => 'unauthenticated']], 401);
            }
        });

        // Same response for "missing" and "not yours" would hide IDOR probing; policies return 403/404 explicitly.
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json(['message' => 'Resource not found.', 'error' => ['code' => 'not_found']], 404);
            }
        });

        // Anything unexpected. The caller gets a plain message and a support reference, NEVER the exception text
        // (which can contain SQL, file paths or secrets), whatever APP_DEBUG says. The developer panel lists the
        // recorded failure under that reference; the full exception stays in the server log.
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            $expected = $e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $status < 500;
            if ($expected) {
                return null;
            }

            $reference = \App\Support\ErrorReporter::record($e, $request, $status);
            if (! $isApi($request)) {
                return null; // the branded error page
            }

            return response()->json([
                'message' => \App\Support\ErrorReporter::USER_MESSAGE,
                'error' => ['code' => 'server_error', 'reference' => $reference],
            ], $status);
        });
    })->create();
