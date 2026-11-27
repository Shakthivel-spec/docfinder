<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\BookingRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PatientRequest;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DoctorAccountService;
use App\Services\PatientAccountService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PatientController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly SettingsService $settings,
        private readonly PatientAccountService $patients,
        private readonly DoctorAccountService $invitations,
    ) {}

    public function index(Request $request): View
    {
        $request->validate(['status' => ['nullable', 'in:active,inactive,invited'], 'q' => ['nullable', 'string', 'max:100']]);

        $patients = User::query()->role(Role::Patient)->visibleToAdmin($request->user())->withCount('patientAppointments')
            ->when($request->query('status'), fn (Builder $q, $s) => $q->where('status', $s))
            ->when(trim((string) $request->query('q')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->latest('id')->paginate($this->perPage($request, 15))->withQueryString();

        return view('admin.patients.index', ['patients' => $patients, 'filters' => $request->only('q', 'status'), 'timezone' => $this->settings->timezone()]);
    }

    /** Booking history and basic profile only: no clinical notes are exposed here. */
    public function show(User $patient): View
    {
        abort_unless($patient->role === Role::Patient, 404);

        return view('admin.patients.show', [
            'patient' => $patient->load('customerProfile'),
            'appointments' => $patient->patientAppointments()->with('doctor.doctorProfile')->latest('starts_at')->limit(15)->get(),
            'timezone' => $this->settings->timezone(),
        ]);
    }

    public function create(): View
    {
        return view('admin.patients.form', ['patient' => null]);
    }

    public function store(PatientRequest $request): RedirectResponse
    {
        $patient = $this->patients->createByAdmin($request->validated(), $request->user());

        return redirect()->route('admin.patients.show', $patient)
            ->with('success', "Patient added. An invitation email was sent to {$patient->email}; they sign in on the app after setting a password.");
    }

    public function edit(User $patient): View
    {
        abort_unless($patient->role === Role::Patient, 404);

        return view('admin.patients.form', ['patient' => $patient->load('customerProfile')]);
    }

    public function update(PatientRequest $request, User $patient): RedirectResponse
    {
        abort_unless($patient->role === Role::Patient, 404);
        $this->patients->updateByAdmin($patient->load('customerProfile'), $request->validated(), $request->user());

        return redirect()->route('admin.patients.show', $patient)->with('success', 'Patient details updated.');
    }

    public function invite(User $patient): RedirectResponse
    {
        abort_unless($patient->role === Role::Patient, 404);
        $this->invitations->invite($patient);

        return back()->with('success', "A fresh invitation was sent to {$patient->email}.");
    }

    public function activate(Request $request, User $patient): RedirectResponse
    {
        abort_unless($patient->role === Role::Patient, 404);
        // Invited -> deactivated -> activated would skip setting a password.
        if ($patient->status === UserStatus::Invited || $patient->password === null) {
            throw new BookingRuleException('not_activated', 'This patient has not accepted the invitation yet. Resend the invitation instead.');
        }
        $patient->forceFill(['status' => UserStatus::Active])->save();
        $this->audit->record('patient.activated', $patient, actor: $request->user());

        return back()->with('success', 'Patient account activated.');
    }

    public function deactivate(Request $request, User $patient): RedirectResponse
    {
        abort_unless($patient->role === Role::Patient, 404);
        $patient->forceFill(['status' => UserStatus::Inactive])->save();
        $patient->tokens()->delete();
        $this->audit->record('patient.deactivated', $patient, actor: $request->user());

        return back()->with('success', 'Patient account deactivated and signed out.');
    }
}
