<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTimeOffRequest;
use App\Http\Requests\UpdateAvailabilityRequest;
use App\Models\DoctorAvailability;
use App\Models\DoctorUnavailableDate;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DoctorAvailabilityService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Admin can always manage a doctor's schedule, regardless of the doctor's own permission flag. */
class DoctorAvailabilityController extends Controller
{
    public function __construct(
        private readonly DoctorAvailabilityService $availability,
        private readonly SettingsService $settings,
        private readonly AuditService $audit,
    ) {}

    public function edit(User $doctor): View
    {
        $this->assertDoctor($doctor);

        $rows = DoctorAvailability::where('doctor_id', $doctor->id)->orderBy('weekday')->orderBy('start_time')->get();
        $map = fn ($type) => $rows->where('type', $type)->map(fn ($r) => [
            'weekday' => $r->weekday, 'start_time' => $r->startHm(), 'end_time' => $r->endHm(),
        ])->values();

        return view('admin.doctors.availability', [
            'doctor' => $doctor->load('doctorProfile'),
            'hours' => $map(DoctorAvailability::WORK),
            'breaks' => $map(DoctorAvailability::BREAK),
            'timeOff' => DoctorUnavailableDate::where('doctor_id', $doctor->id)->where('ends_at', '>=', now())->orderBy('starts_at')->get(),
            'timezone' => $this->settings->timezone(),
            'duration' => $doctor->doctorProfile?->duration_minutes,
        ]);
    }

    public function update(UpdateAvailabilityRequest $request, User $doctor): RedirectResponse
    {
        $this->assertDoctor($doctor);
        $this->availability->replaceWeekly($doctor, $request->input('hours', []), $request->input('breaks', []), $request->boolean('acknowledge_conflicts'));
        $this->audit->record('doctor.availability_updated', $doctor, actor: $request->user());

        return back()->with('success', 'Weekly availability saved.');
    }

    public function storeTimeOff(StoreTimeOffRequest $request, User $doctor): RedirectResponse
    {
        $this->assertDoctor($doctor);
        $this->availability->addTimeOffForDates($doctor, $request->input('from_date'), $request->input('to_date'), $request->input('reason'));
        $this->audit->record('doctor.time_off_added', $doctor, new: $request->only('from_date', 'to_date', 'reason'), actor: $request->user());

        return back()->with('success', 'Time off added.');
    }

    public function destroyTimeOff(User $doctor, int $id): RedirectResponse
    {
        $this->assertDoctor($doctor);
        $entry = DoctorUnavailableDate::where('doctor_id', $doctor->id)->findOrFail($id);
        $this->availability->removeTimeOff($doctor, $entry);
        $this->audit->record('doctor.time_off_removed', $doctor, actor: request()->user());

        return back()->with('success', 'Time off removed.');
    }

    private function assertDoctor(User $user): void
    {
        abort_unless($user->role === Role::Doctor, 404);
    }
}
