<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\ConsultationMode;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DoctorRequest;
use App\Models\AuditLog;
use App\Models\Specialty;
use App\Models\User;
use App\Services\DoctorAccountService;
use App\Services\DoctorAvailabilityService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DoctorController extends Controller
{
    public function __construct(
        private readonly DoctorAccountService $doctors,
        private readonly DoctorAvailabilityService $availability,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): View
    {
        $request->validate(['status' => ['nullable', 'in:active,inactive,invited'], 'specialty_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);

        $query = User::query()->role(Role::Doctor)->visibleToAdmin($request->user())->with('doctorProfile.specialty')
            ->when($request->query('status'), fn (Builder $q, $s) => $q->where('status', $s))
            ->when($request->query('specialty_id'), fn (Builder $q, $id) => $q->whereHas('doctorProfile', fn (Builder $p) => $p->where('specialty_id', $id)))
            ->when(trim((string) $request->query('q')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderBy('name');

        return view('admin.doctors.index', [
            'doctors' => $query->paginate($this->perPage($request, 15))->withQueryString(),
            'specialties' => Specialty::orderBy('name')->get(),
            'filters' => $request->only('q', 'status', 'specialty_id'),
        ]);
    }

    public function create(): View
    {
        return view('admin.doctors.form', $this->formData(null));
    }

    public function store(DoctorRequest $request): RedirectResponse
    {
        $data = $request->validated();

        if ($request->hasFile('photo')) {
            $data['profile_photo'] = $this->storePhoto($request->file('photo'));
        }

        $doctor = $this->doctors->create($data, $request->user());

        if ($request->boolean('default_hours')) {
            $weekdays = [1, 2, 3, 4, 5];
            $this->availability->replaceWeekly(
                $doctor,
                array_map(fn ($d) => ['weekday' => $d, 'start_time' => '09:00', 'end_time' => '17:00'], $weekdays),
                array_map(fn ($d) => ['weekday' => $d, 'start_time' => '13:00', 'end_time' => '14:00'], $weekdays),
            );
        }

        return redirect()->route('admin.doctors.show', $doctor)
            ->with('success', "Doctor account created. An invitation email was sent to {$doctor->email}.");
    }

    public function show(User $doctor): View
    {
        $this->assertDoctor($doctor);
        $doctor->load('doctorProfile.specialty');

        return view('admin.doctors.show', [
            'doctor' => $doctor,
            'appointments' => $doctor->doctorAppointments()->with(['patient'])->latest('starts_at')->limit(10)->get(),
            'counts' => $doctor->doctorAppointments()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
            'activity' => AuditLog::where('auditable_type', $doctor->getMorphClass())->where('auditable_id', $doctor->id)->with('actor')->latest('id')->limit(10)->get(),
            'hours' => $doctor->availability()->orderBy('weekday')->orderBy('start_time')->get(),
            'timezone' => $this->settings->timezone(),
        ]);
    }

    public function edit(User $doctor): View
    {
        $this->assertDoctor($doctor);

        return view('admin.doctors.form', $this->formData($doctor->load('doctorProfile')));
    }

    public function update(DoctorRequest $request, User $doctor): RedirectResponse
    {
        $this->assertDoctor($doctor);
        $data = $request->validated();

        if ($request->hasFile('photo')) {
            $old = $doctor->doctorProfile->profile_photo;
            $data['profile_photo'] = $this->storePhoto($request->file('photo'));
            $doctor->doctorProfile->update(['profile_photo' => $data['profile_photo']]);
            $old && Storage::disk('public')->delete($old);
        }

        $this->doctors->update($doctor->load('doctorProfile'), $data, $request->user());

        return redirect()->route('admin.doctors.show', $doctor)->with('success', 'Doctor details updated.');
    }

    public function activate(Request $request, User $doctor): RedirectResponse
    {
        $this->assertDoctor($doctor);
        $this->doctors->activate($doctor, $request->user());

        return back()->with('success', "{$doctor->name} is active and can sign in.");
    }

    public function deactivate(Request $request, User $doctor): RedirectResponse
    {
        $this->assertDoctor($doctor);
        $this->doctors->deactivate($doctor, $request->user());

        return back()->with('success', "{$doctor->name} was deactivated and signed out. Existing appointments are unchanged; review them in Appointments.");
    }

    public function invite(User $doctor): RedirectResponse
    {
        $this->assertDoctor($doctor);
        $this->doctors->invite($doctor);

        return back()->with('success', "A fresh invitation was sent to {$doctor->email}.");
    }

    // ---------------------------------------------------------------------

    private function assertDoctor(User $user): void
    {
        abort_unless($user->role === Role::Doctor, 404);
    }

    private function storePhoto(UploadedFile $file): string
    {
        // Validated as an image by DoctorRequest; stored under a random name, never the client's.
        return $file->store('doctors', 'public');
    }

    private function formData(?User $doctor): array
    {
        return [
            'doctor' => $doctor,
            'hospitals' => auth()->user()->isSuperAdmin() ? \App\Models\Hospital::orderBy('name')->get(['id', 'name']) : collect(),
            'profile' => $doctor?->doctorProfile,
            'specialties' => Specialty::active()->orderBy('name')->get(),
            'modes' => collect($this->settings->enabledModes())->mapWithKeys(fn ($m) => [$m => ConsultationMode::from($m)->label()])->all(),
            'defaultDuration' => $this->settings->int('default_duration_minutes'),
        ];
    }
}
