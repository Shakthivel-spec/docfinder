<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DoctorAvailability;
use App\Models\SupportRequest;
use App\Services\AuditService;
use App\Services\BookingService;
use App\Services\SettingsService;
use App\Services\SupportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Super Admin: move an appointment to another date / start / end time on behalf of a patient or doctor who asked support.
 * The rules (doctor really free, no overlap for the patient, future time only, confirmed appointments only, history kept) live
 * in BookingService::overrideTime; this is the form. Times are typed and shown in the platform timezone (IST by default).
 */
class AppointmentTimeController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly SettingsService $settings,
        private readonly AuditService $audit,
        private readonly SupportService $support,
    ) {}

    public function edit(Request $request, Appointment $appointment): View
    {
        $appointment->load(['patient', 'doctor.doctorProfile']);
        $tz = $this->settings->timezone();

        return view('admin.appointments.time', [
            'a' => $appointment,
            'blocker' => $this->bookings->timeOverrideBlocker($appointment),
            'timezone' => $tz,
            'hours' => $appointment->doctor->availability()->where('type', DoctorAvailability::WORK)->orderBy('weekday')->orderBy('start_time')->get()
                ->groupBy('weekday')->map(fn ($rows) => $rows->map(fn (DoctorAvailability $w) => $w->startHm().'–'.$w->endHm())->implode(', ')),
            'changes' => $appointment->timeChanges()->with('admin')->latest('id')->get(),
            'supportId' => $this->supportRequest($request, $appointment)?->id,
        ]);
    }

    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'duration_minutes' => ['nullable', 'integer', 'between:5,240'],
            'remarks' => ['required', 'string', 'max:1000'],
            'support_request_id' => ['nullable', 'integer'],
            'resolve_support' => ['nullable', 'boolean'],
        ]);
        if (blank($data['end_time'] ?? null) && blank($data['duration_minutes'] ?? null)) {
            throw ValidationException::withMessages(['end_time' => 'Enter the end time or the duration.']);
        }

        $tz = $this->settings->timezone();
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['start_time'], $tz);
        $end = filled($data['end_time'] ?? null)
            ? CarbonImmutable::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['end_time'], $tz)
            : $start->addMinutes((int) $data['duration_minutes']);

        $support = $this->supportRequest($request, $appointment);
        $old = [$appointment->starts_at, $appointment->ends_at];

        $result = $this->bookings->overrideTime($appointment, $request->user(), $start, $end, $data['remarks'], $support?->id, $request->ip());

        $changed = $result['appointment'];
        $this->audit->record('appointment.time_overridden', $changed,
            ['starts_at' => $old[0]->toIso8601String(), 'ends_at' => $old[1]->toIso8601String()],
            ['starts_at' => $changed->starts_at->toIso8601String(), 'ends_at' => $changed->ends_at->toIso8601String(), 'remarks' => $data['remarks'], 'support_request_id' => $support?->id]);

        if ($support) {
            $fmt = fn ($a, $b) => CarbonImmutable::instance($a)->setTimezone($tz)->format('D, j M Y, g:i A').' – '.CarbonImmutable::instance($b)->setTimezone($tz)->format('g:i A T');
            $this->support->note($support, $request->user(), 'The appointment '.$changed->reference.' was moved from '.$fmt($old[0], $old[1]).' to '.$fmt($changed->starts_at, $changed->ends_at).'.');
            if ($request->boolean('resolve_support')) {
                $this->support->setStatus($support, $request->user(), SupportRequest::RESOLVED);
            }
        }

        return redirect()->route('admin.appointments.show', $changed)->with('success', 'The appointment time was changed. The patient and the doctor were notified by e-mail and push, and their reminders were rescheduled.');
    }

    /** The support request this change answers (only one the admin may see, and only for this appointment). */
    private function supportRequest(Request $request, Appointment $appointment): ?SupportRequest
    {
        $id = $request->integer('support_request_id') ?: $request->integer('support');

        return $id ? SupportRequest::query()->visibleToAdmin($request->user())->where('appointment_id', $appointment->id)->find($id) : null;
    }
}
