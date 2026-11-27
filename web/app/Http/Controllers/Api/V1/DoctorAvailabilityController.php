<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTimeOffRequest;
use App\Http\Requests\UpdateAvailabilityRequest;
use App\Models\DoctorAvailability;
use App\Models\DoctorUnavailableDate;
use App\Services\DoctorAvailabilityService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DoctorAvailabilityController extends Controller
{
    public function __construct(
        private readonly DoctorAvailabilityService $availability,
        private readonly SettingsService $settings,
    ) {}

    /** Operational news: the hospital's admins hear when one of their doctors changes their own availability. */
    private function tellHospital(\App\Models\User $doctor, string $what): void
    {
        $notifier = app(\App\Services\Notifier::class);
        $name = $doctor->doctorProfile?->displayName() ?? $doctor->name;
        $notifier->send($notifier->hospitalAdmins($doctor->hospital_id, 'doctors.view'), 'admin_doctor_availability', 'Doctor availability changed',
            "{$name} updated their {$what}.", ['route' => "/admin/doctors/{$doctor->id}/availability"], "avail:{$doctor->id}", 10);
    }

    public function show(Request $request): JsonResponse
    {
        $doctor = $request->user();

        $rows = DoctorAvailability::where('doctor_id', $doctor->id)->orderBy('weekday')->orderBy('start_time')->get();

        return response()->json(['data' => [
            'can_manage' => (bool) $doctor->doctorProfile?->can_manage_availability,
            'timezone' => $this->settings->timezone(),
            'duration_minutes' => $doctor->doctorProfile?->duration_minutes,
            'hours' => $rows->where('type', DoctorAvailability::WORK)->map(fn ($r) => $this->row($r))->values(),
            'breaks' => $rows->where('type', DoctorAvailability::BREAK)->map(fn ($r) => $this->row($r))->values(),
            'time_off' => DoctorUnavailableDate::where('doctor_id', $doctor->id)
                ->where('ends_at', '>=', now())->orderBy('starts_at')->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'starts_at' => $t->starts_at->utc()->toIso8601String(),
                    'ends_at' => $t->ends_at->utc()->toIso8601String(),
                    'reason' => $t->reason,
                ])->values(),
        ]]);
    }

    public function update(UpdateAvailabilityRequest $request): JsonResponse
    {
        $this->authorizeManage($request);

        // A schedule that would strand existing bookings is refused with 409 `schedule_conflicts` (listing them) until the
        // doctor resolves them or sends `acknowledge_conflicts: true`. Bookings are never cancelled by a schedule change.
        $affected = $this->availability->replaceWeekly($request->user(), $request->input('hours'), $request->input('breaks', []), $request->boolean('acknowledge_conflicts'));
        $this->tellHospital($request->user(), 'weekly hours');

        $payload = $this->show($request)->getData(true);
        $payload['meta'] = [
            'affected_appointments' => $affected->count(),
            'warnings' => $this->availability->warnings($request->user(), $request->input('hours')),
        ];

        return response()->json($payload);
    }

    public function storeTimeOff(StoreTimeOffRequest $request): JsonResponse
    {
        $this->authorizeManage($request);
        $doctor = $request->user();

        $entry = $request->filled('from_date')
            ? $this->availability->addTimeOffForDates($doctor, $request->input('from_date'), $request->input('to_date'), $request->input('reason'))
            : $this->availability->addTimeOff($doctor, CarbonImmutable::parse($request->input('starts_at')), CarbonImmutable::parse($request->input('ends_at')), $request->input('reason'));

        $this->tellHospital($doctor, 'time off');

        return response()->json(['data' => [
            'id' => $entry->id,
            'starts_at' => $entry->starts_at->utc()->toIso8601String(),
            'ends_at' => $entry->ends_at->utc()->toIso8601String(),
            'reason' => $entry->reason,
        ]], 201);
    }

    public function destroyTimeOff(Request $request, int $id): JsonResponse
    {
        $this->authorizeManage($request);
        $entry = DoctorUnavailableDate::where('doctor_id', $request->user()->id)->findOrFail($id);
        $this->availability->removeTimeOff($request->user(), $entry);
        $this->tellHospital($request->user(), 'time off');

        return response()->json(['message' => 'Time off removed.']);
    }

    /** Doctors can only edit their schedule when an administrator has granted that permission. */
    private function authorizeManage(Request $request): void
    {
        abort_unless(
            $request->user()->doctorProfile?->can_manage_availability,
            403,
            'Your availability is managed by an administrator.'
        );
    }

    private function row(DoctorAvailability $r): array
    {
        return ['weekday' => $r->weekday, 'start_time' => $r->startHm(), 'end_time' => $r->endHm()];
    }
}
