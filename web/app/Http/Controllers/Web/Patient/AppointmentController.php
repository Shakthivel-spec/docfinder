<?php

namespace App\Http\Controllers\Web\Patient;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\SupportRequest;
use App\Services\Availability\AvailabilityService;
use App\Services\BookingService;
use App\Services\SettingsService;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The patient's own appointments on the web. Every query starts from the signed-in patient's relation, so another patient's
 * appointment id is a 404. Booking itself stays on the public booking pages and in the app; this is where a patient who is
 * already booked sees the status, checks in, reschedules or cancels (with the same rules as the app) or asks support for help.
 * The video call itself happens in the app.
 */
class AppointmentController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly SettingsService $settings,
        private readonly VideoService $video,
        private readonly AvailabilityService $availability,
    ) {}

    public function dashboard(Request $request): View
    {
        $patient = $request->user();

        return view('patient.dashboard', [
            'upcoming' => $patient->patientAppointments()->with(['doctor.doctorProfile', 'specialty'])->upcoming()->orderBy('starts_at')->limit(5)->get(),
            'counts' => [
                'upcoming' => $patient->patientAppointments()->upcoming()->count(),
                'completed' => $patient->patientAppointments()->where('status', AppointmentStatus::Completed->value)->count(),
            ],
            'timezone' => $this->settings->timezone(),
        ]);
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(['scope' => ['nullable', 'in:upcoming,past,all'], 'status' => ['nullable', Rule::enum(AppointmentStatus::class)]]);
        $query = $request->user()->patientAppointments()->with(['doctor.doctorProfile', 'specialty']);

        match ($filters['scope'] ?? 'upcoming') {
            'past' => $query->past()->orderByDesc('starts_at'),
            'all' => $query->orderByDesc('starts_at'),
            default => $query->upcoming()->orderBy('starts_at'),
        };
        $query->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s));

        return view('patient.appointments.index', [
            'appointments' => $query->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $filters + ['scope' => 'upcoming'], 'timezone' => $this->settings->timezone(),
        ]);
    }

    public function show(Request $request, int $appointment): View
    {
        $a = $this->mine($request, $appointment)->load(['doctor.doctorProfile', 'specialty', 'videoSession']);
        $user = $request->user();

        return view('patient.appointments.show', [
            'a' => $a,
            'join' => $a->mode->usesVideoRoom() ? $this->video->joinStatus($a, $user) : null,
            'window' => $this->video->joinWindow($a),
            'cancelBlocker' => $this->bookings->cancelBlocker($a, $user),
            'rescheduleBlocker' => $this->bookings->rescheduleBlocker($a, $user),
            'timezone' => $this->settings->timezone(),
            'supportOpen' => SupportRequest::query()->where('requester_id', $user->id)->where('appointment_id', $a->id)
                ->where('status', '!=', SupportRequest::CLOSED)->latest('id')->first(),
        ]);
    }

    public function cancel(Request $request, int $appointment): RedirectResponse
    {
        $a = $this->mine($request, $appointment);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->bookings->cancel($a, $request->user(), $data['reason'] ?? null);

        return redirect()->route('patient.appointments.show', $a->id)->with('success', 'Your appointment was cancelled. The doctor was notified.');
    }

    /** Pick a new date and time: the dates with free slots, then the slots of the chosen date. */
    public function rescheduleForm(Request $request, int $appointment): View|RedirectResponse
    {
        $a = $this->mine($request, $appointment)->load('doctor.doctorProfile');
        if ($blocker = $this->bookings->rescheduleBlocker($a, $request->user())) {
            return redirect()->route('patient.appointments.show', $a->id)->with('error', $blocker[1]);
        }

        $dates = $this->availability->availableDates($a->doctor, null, $a->id);
        $date = $request->query('date');
        $slots = collect();
        if ($date && collect($dates)->contains('date', $date)) {
            $slots = $this->availability->slotsForDate($a->doctor, $date, $a->id)->filter->isAvailable()->values();
        }

        return view('patient.appointments.reschedule', ['a' => $a, 'dates' => $dates, 'date' => $date, 'slots' => $slots, 'timezone' => $this->settings->timezone()]);
    }

    public function reschedule(Request $request, int $appointment): RedirectResponse
    {
        $a = $this->mine($request, $appointment);
        $data = $request->validate(['starts_at' => ['required', 'date']]);

        $new = $this->bookings->reschedule($a, $request->user(), CarbonImmutable::parse($data['starts_at']));

        return redirect()->route('patient.appointments.show', $new->id)->with('success', 'Your appointment was moved. You will get a confirmation.');
    }

    private function mine(Request $request, int $id): Appointment
    {
        return $request->user()->patientAppointments()->findOrFail($id);
    }
}
