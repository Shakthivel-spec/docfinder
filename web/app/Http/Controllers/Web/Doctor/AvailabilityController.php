<?php

namespace App\Http\Controllers\Web\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTimeOffRequest;
use App\Http\Requests\UpdateAvailabilityRequest;
use App\Models\DoctorAvailability;
use App\Models\DoctorUnavailableDate;
use App\Services\DoctorAvailabilityService;
use App\Services\Notifier;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A doctor's own weekly hours and time off, when the hospital allows it (`can_manage_availability`). */
class AvailabilityController extends Controller
{
    public function __construct(private readonly DoctorAvailabilityService $availability, private readonly SettingsService $settings, private readonly Notifier $notifier) {}

    public function edit(Request $request): View
    {
        $doctor = $this->allowed($request);
        $rows = DoctorAvailability::where('doctor_id', $doctor->id)->orderBy('weekday')->orderBy('start_time')->get();
        $map = fn ($type) => $rows->where('type', $type)->map(fn ($r) => ['weekday' => $r->weekday, 'start_time' => $r->startHm(), 'end_time' => $r->endHm()])->values();

        return view('doctor.availability', [
            'doctor' => $doctor, 'hours' => $map(DoctorAvailability::WORK), 'breaks' => $map(DoctorAvailability::BREAK),
            'timeOff' => DoctorUnavailableDate::where('doctor_id', $doctor->id)->where('ends_at', '>=', now())->orderBy('starts_at')->get(),
            'timezone' => $this->settings->timezone(), 'duration' => $doctor->doctorProfile?->duration_minutes,
        ]);
    }

    public function update(UpdateAvailabilityRequest $request): RedirectResponse
    {
        $doctor = $this->allowed($request);
        $this->availability->replaceWeekly($doctor, $request->input('hours', []), $request->input('breaks', []), $request->boolean('acknowledge_conflicts'));
        $this->tell($doctor, 'weekly hours');

        return back()->with('success', 'Weekly availability saved.');
    }

    public function storeTimeOff(StoreTimeOffRequest $request): RedirectResponse
    {
        $doctor = $this->allowed($request);
        $this->availability->addTimeOffForDates($doctor, $request->input('from_date'), $request->input('to_date'), $request->input('reason'));
        $this->tell($doctor, 'time off');

        return back()->with('success', 'Time off added.');
    }

    public function destroyTimeOff(Request $request, int $id): RedirectResponse
    {
        $doctor = $this->allowed($request);
        $entry = DoctorUnavailableDate::where('doctor_id', $doctor->id)->findOrFail($id);
        $this->availability->removeTimeOff($doctor, $entry);
        $this->tell($doctor, 'time off');

        return back()->with('success', 'Time off removed.');
    }

    private function allowed(Request $request)
    {
        $doctor = $request->user();
        abort_unless($doctor->doctorProfile?->can_manage_availability, 403, 'Your hospital manages your schedule. Please ask your hospital administrator.');

        return $doctor;
    }

    private function tell($doctor, string $what): void
    {
        $name = $doctor->doctorProfile?->displayName() ?? $doctor->name;
        $this->notifier->send($this->notifier->hospitalAdmins($doctor->hospital_id, 'doctors.view'), 'admin_doctor_availability', 'Doctor availability changed',
            "{$name} updated their {$what}.", ['route' => "/admin/doctors/{$doctor->id}/availability"], "avail:{$doctor->id}", 10);
    }
}
