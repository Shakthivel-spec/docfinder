<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin pop-up forms are submitted with fetch(). A successful save redirects (with a flash message) in the normal
 * page flow; for an XHR that expects JSON we answer `{"redirect": url}` INSTEAD of following the redirect, so the
 * flash message stays in the session for the page the browser loads next.
 */
class AjaxRedirect
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->ajax() && $request->expectsJson() && $response instanceof RedirectResponse) {
            return response()->json(['redirect' => $response->getTargetUrl()]);
        }

        return $response;
    }
}
