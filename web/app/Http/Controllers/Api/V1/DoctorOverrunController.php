<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\Availability\AvailabilityService;
use App\Services\ConsultationOverrunService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The doctor's overdue-consultation panel: what is running over, who is next, and the doctor's choices. Every call is
 * scoped to the signed-in doctor's own appointment (another doctor's id is a 404). Completing the consultation uses
 * the normal outcome endpoint (PATCH doctor/appointments/{id}/status).
 */
class DoctorOverrunController extends Controller
{
    public function __construct(
        private readonly ConsultationOverrunService $overrun,
        private readonly AvailabilityService $availability,
        private readonly SettingsService $settings,
    ) {}

    public function show(Request $request, Appointment $appointment): JsonResponse
    {
        $this->own($request, $appointment);

        return response()->json(['data' => $this->overrun->snapshot($appointment->load('videoSession'))]);
    }

    public function continue(Request $request, Appointment $appointment): JsonResponse
    {
        $this->own($request, $appointment);
        $data = $request->validate(['extra_minutes' => ['required', 'integer', 'between:5,60']]);

        return response()->json(['data' => $this->overrun->continueConsultation($appointment, $request->user(), $data['extra_minutes'])]);
    }

    /** Free dates for the doctor's next patient to move to. */
    public function dates(Request $request, Appointment $appointment): JsonResponse
    {
        $this->own($request, $appointment);
        $next = $this->overrun->nextAppointment($appointment);

        return response()->json(['data' => $next ? $this->availability->availableDates($request->user(), null, $next->id) : []]);
    }

    public function slots(Request $request, Appointment $appointment): JsonResponse
    {
        $this->own($request, $appointment);
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $next = $this->overrun->nextAppointment($appointment);
        $tz = $this->settings->timezone();

        return response()->json([
            'data' => $next ? $this->availability->slotsForDate($request->user(), $request->query('date'), $next->id)->filter->isAvailable()->map->toArray($tz)->values() : [],
            'meta' => ['timezone' => $tz, 'date' => $request->query('date')],
        ], 200, ['Cache-Control' => 'no-store, max-age=0']);
    }

    public function rescheduleNext(Request $request, Appointment $appointment): JsonResponse
    {
        $this->own($request, $appointment);
        $data = $request->validate(['starts_at' => ['required', 'date']]);

        $new = $this->overrun->rescheduleNext($appointment, $request->user(), CarbonImmutable::parse($data['starts_at'])->utc());

        return response()->json([
            'message' => 'The next patient was moved and has been notified.',
            'data' => (new AppointmentResource($new->load(['patient', 'doctor.doctorProfile', 'specialty', 'videoSession'])))->resolve($request),
        ]);
    }

    private function own(Request $request, Appointment $appointment): void
    {
        abort_unless($appointment->doctor_id === $request->user()->id, 404);
    }
}
