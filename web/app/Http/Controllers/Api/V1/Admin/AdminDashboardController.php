<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\ReportService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Read-only admin view for the mobile app. The full console stays on the web; this exposes the same
 * numbers and appointment list, behind the same role and permission gates as the web console.
 */
class AdminDashboardController extends Controller
{
    /** Counts plus the next consultations. Appointment rows (patient names) need manage_appointments. */
    public function dashboard(Request $request, ReportService $reports, SettingsService $settings): JsonResponse
    {
        $user = $request->user();
        $stats = $reports->forAdmin($user)->dashboard();
        $canSeeAppointments = $user->hasPermission('appointments.view');

        $upcoming = $canSeeAppointments
            ? Appointment::visibleToAdmin($user)->upcoming()->where('ends_at', '>=', now())->with(['patient', 'doctor.doctorProfile', 'specialty'])->orderBy('starts_at')->limit(6)->get()
            : collect();

        return response()->json([
            'stats' => collect($stats)->only(['total', 'patients', 'active_doctors', 'invited_doctors', 'upcoming', 'today', 'completed', 'cancelled', 'no_show'])->all(),
            'timezone' => $settings->timezone(),
            'permissions' => $user->permissionKeys(),
            'upcoming' => AppointmentResource::collection($upcoming)->resolve($request),
        ]);
    }

    public function appointments(Request $request, SettingsService $settings)
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = Appointment::query()->visibleToAdmin($request->user())->with(['patient', 'doctor.doctorProfile', 'specialty'])
            ->when($request->query('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when(trim((string) $request->query('q')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('reference', 'like', $like)
                    ->orWhereHas('patient', fn (Builder $p) => $p->where('name', 'like', $like))
                    ->orWhereHas('doctor', fn (Builder $d) => $d->where('name', 'like', $like)));
            })
            ->latest('starts_at')->paginate((int) $request->query('per_page', 20));

        return AppointmentResource::collection($paginator);
    }
}
