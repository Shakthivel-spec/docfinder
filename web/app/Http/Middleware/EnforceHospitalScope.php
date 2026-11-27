<?php

namespace App\Http\Middleware;

use App\Models\Appointment;
use App\Models\Hospital;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hospital data isolation for the admin console. Every model bound from the URL (appointment, doctor, patient,
 * admin...) must belong to the signed-in admin's hospital, otherwise the answer is 404 (not 403, so ids of other
 * hospitals are not even confirmed to exist). Super admins pass. List queries apply the same rule through the
 * `visibleToAdmin` scopes.
 */
class EnforceHospitalScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user();

        if ($admin && ! $admin->isSuperAdmin()) {
            foreach ($request->route()?->parameters() ?? [] as $value) {
                if ($value instanceof Appointment && ! Appointment::visibleToAdmin($admin)->whereKey($value->getKey())->exists()) {
                    abort(404);
                }
                if ($value instanceof User && ! User::visibleToAdmin($admin)->whereKey($value->getKey())->exists()) {
                    abort(404);
                }
                if ($value instanceof \App\Models\Payment && ! Appointment::visibleToAdmin($admin)->whereKey($value->appointment_id)->exists()) {
                    abort(404);
                }
                if ($value instanceof Hospital && $value->getKey() !== $admin->hospital_id) {
                    abort(404);
                }
            }
        }

        return $next($request);
    }
}
