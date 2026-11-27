<?php

namespace App\Http\Controllers\Web\Doctor;

use App\Enums\AppointmentStatus;
use App\Enums\SessionOutcome;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Services\BookingService;
use App\Services\ConsultationNoteService;
use App\Services\ConsultationOverrunService;
use App\Services\SettingsService;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The doctor's own schedule on the web. Every query starts from the signed-in doctor's appointments, so another doctor's
 * id is a 404. Video calls themselves happen in the app (the page says so and shows the join window).
 */
class AppointmentController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly SettingsService $settings,
        private readonly ConsultationOverrunService $overrun,
        private readonly ConsultationNoteService $notes,
        private readonly VideoService $video,
    ) {}

    public function dashboard(Request $request): View
    {
        $doctor = $request->user();
        $tz = $this->settings->timezone();
        $start = CarbonImmutable::now($tz)->startOfDay()->utc();
        $end = CarbonImmutable::now($tz)->endOfDay()->utc();
        $with = ['patient', 'specialty'];

        $overdue = $doctor->doctorAppointments()->where('status', AppointmentStatus::InProgress->value)->where('ends_at', '<', now())->with($with)->get();

        return view('doctor.dashboard', [
            'today' => $doctor->doctorAppointments()->with($with)->whereBetween('starts_at', [$start, $end])
                ->whereIn('status', array_column(AppointmentStatus::upcoming(), 'value'))->orderBy('starts_at')->get(),
            'upcoming' => $doctor->doctorAppointments()->with($with)->upcoming()->where('starts_at', '>', $end)->orderBy('starts_at')->limit(6)->get(),
            'counts' => [
                'upcoming' => $doctor->doctorAppointments()->upcoming()->count(),
                'completed' => $doctor->doctorAppointments()->where('status', AppointmentStatus::Completed->value)->count(),
                'drafts' => ConsultationNote::where('doctor_id', $doctor->id)->where('status', ConsultationNote::DRAFT)->count(),
            ],
            'overdue' => $overdue->map(fn (Appointment $a) => ['appointment' => $a, 'snapshot' => $this->overrun->snapshot($a->load('videoSession'))]),
            'timezone' => $tz,
        ]);
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'scope' => ['nullable', 'in:today,upcoming,past,all'], 'date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $tz = $this->settings->timezone();
        $query = $request->user()->doctorAppointments()->with(['patient', 'specialty']);

        if ($date = $filters['date'] ?? null) {
            $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz);
            $query->whereBetween('starts_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])->orderBy('starts_at');
        } else {
            match ($filters['scope'] ?? 'upcoming') {
                'today' => $query->whereBetween('starts_at', [CarbonImmutable::now($tz)->startOfDay()->utc(), CarbonImmutable::now($tz)->endOfDay()->utc()])->orderBy('starts_at'),
                'past' => $query->past()->orderByDesc('starts_at'),
                'all' => $query->orderByDesc('starts_at'),
                default => $query->upcoming()->orderBy('starts_at'),
            };
        }
        $query->when($filters['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when(trim((string) ($filters['q'] ?? '')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('reference', 'like', $like)->orWhereHas('patient', fn (Builder $p) => $p->where('name', 'like', $like)));
            });

        return view('doctor.appointments.index', [
            'appointments' => $query->paginate($this->perPage($request, 15))->withQueryString(),
            'filters' => $filters + ['scope' => 'upcoming'], 'timezone' => $tz,
        ]);
    }

    public function show(Request $request, int $appointment): View
    {
        $a = $this->mine($request, $appointment)->load(['patient.customerProfile', 'specialty', 'videoSession', 'events']);
        $note = ConsultationNote::where('appointment_id', $a->id)->first();

        return view('doctor.appointments.show', [
            'a' => $a, 'note' => $note, 'notesBlocker' => $this->notes->blocker($a),
            'window' => $this->video->joinWindow($a), 'timezone' => $this->settings->timezone(),
            'join' => $a->mode->usesVideoRoom() ? $this->video->joinStatus($a, $request->user()) : null,
            'supportOpen' => \App\Models\SupportRequest::query()->where('requester_id', $request->user()->id)->where('appointment_id', $a->id)
                ->where('status', '!=', \App\Models\SupportRequest::CLOSED)->latest('id')->first(),
            'snapshot' => $this->overrun->isOverdue($a) ? $this->overrun->snapshot($a) : null,
            'visits' => $request->user()->doctorAppointments()->where('patient_id', $a->patient_id)->where('id', '!=', $a->id)->count(),
            'canCancel' => $this->bookings->cancelBlocker($a, $request->user()) === null,
        ]);
    }

    /** Complete, record a no-show or ask for a follow-up. The state machine and the no-show rules are the service's. */
    public function outcome(Request $request, int $appointment): RedirectResponse
    {
        $a = $this->mine($request, $appointment);
        $data = $request->validate([
            'outcome' => ['required', Rule::enum(SessionOutcome::class)], 'note' => ['nullable', 'string', 'max:2000'],
            'no_show_reason' => ['nullable', 'required_if:outcome,no_show', 'string', 'max:255'],
        ]);

        $this->bookings->recordOutcome($a, $request->user(), SessionOutcome::from($data['outcome']), $data['note'] ?? null, $data['no_show_reason'] ?? null);

        return back()->with('success', 'Saved. The consultation is now '.$a->fresh()->status->label().'.');
    }

    public function cancel(Request $request, int $appointment): RedirectResponse
    {
        $a = $this->mine($request, $appointment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->bookings->cancel($a, $request->user(), $data['reason']);

        return back()->with('success', 'Appointment cancelled. The patient was notified.');
    }

    /** "Continue": the waiting patient is told roughly how long. Moving them to another time is done in the app. */
    public function continue(Request $request, int $appointment): RedirectResponse
    {
        $a = $this->mine($request, $appointment);
        $data = $request->validate(['extra_minutes' => ['required', 'integer', 'between:5,60']]);

        $this->overrun->continueConsultation($a, $request->user(), $data['extra_minutes']);

        return back()->with('success', 'The next patient was told you will be about '.$data['extra_minutes'].' more minutes.');
    }

    private function mine(Request $request, int $id): Appointment
    {
        return $request->user()->doctorAppointments()->findOrFail($id);
    }
}
