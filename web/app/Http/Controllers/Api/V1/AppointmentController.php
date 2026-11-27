<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConsultationMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookAppointmentRequest;
use App\Http\Requests\CancelAppointmentRequest;
use App\Http\Requests\RescheduleAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\BookingService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Patient-side appointment endpoints. Every record is reached through the caller's own relation or a policy. */
class AppointmentController extends Controller
{
    private const WITH = ['doctor.doctorProfile', 'specialty', 'videoSession'];

    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['scope' => ['nullable', 'in:upcoming,past,all'], 'per_page' => ['nullable', 'integer', 'between:1,50']]);

        $query = $request->user()->patientAppointments()->with(self::WITH);

        match ($request->query('scope', 'upcoming')) {
            'upcoming' => $query->upcoming()->orderBy('starts_at'),
            'past' => $query->past()->orderByDesc('starts_at'),
            default => $query->orderByDesc('starts_at'),
        };

        return AppointmentResource::collection($query->paginate((int) $request->query('per_page', 15))->withQueryString());
    }

    /** Consultation history: appointments that are over, most recent first. */
    public function history(Request $request): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'between:1,50']]);
        $query = $request->user()->patientAppointments()->with(self::WITH)->past()->orderByDesc('starts_at');

        return AppointmentResource::collection($query->paginate((int) $request->query('per_page', 15))->withQueryString());
    }

    public function store(BookAppointmentRequest $request): JsonResponse
    {
        $doctor = User::query()->role(\App\Enums\Role::Doctor)->findOrFail($request->integer('doctor_id'));

        $appointment = $this->bookings->book(
            $request->user(),
            $doctor,
            CarbonImmutable::parse($request->input('starts_at')),
            ConsultationMode::from($request->input('mode')),
            $request->input('note'),
            $request->idempotencyKey(),
        );

        return (new AppointmentResource($appointment->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Appointment $appointment): AppointmentResource
    {
        Gate::authorize('view', $appointment);
        abort_unless($appointment->patient_id === $request->user()->id, 404);

        $request->attributes->set('with_timeline', true);

        return new AppointmentResource($appointment->load([...self::WITH, 'events']));
    }

    public function cancel(CancelAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        Gate::authorize('cancel', $appointment);

        return new AppointmentResource(
            $this->bookings->cancel($appointment, $request->user(), $request->input('reason'))->load(self::WITH)
        );
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        Gate::authorize('reschedule', $appointment);

        $new = $this->bookings->reschedule($appointment, $request->user(), CarbonImmutable::parse($request->input('starts_at')));

        return new AppointmentResource($new->load(self::WITH));
    }

    /** Slots the patient could move this appointment to (the appointment's own slot counts as free). */
    public function rescheduleSlots(Request $request, Appointment $appointment, AvailabilityService $availability, SettingsService $settings): JsonResponse
    {
        Gate::authorize('reschedule', $appointment);
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        $tz = $settings->timezone();

        return response()->json([
            'data' => $availability->slotsForDate($appointment->doctor, $request->query('date'), $appointment->id)
                ->filter->isAvailable()->map->toArray($tz)->values(),
            'meta' => ['timezone' => $tz, 'date' => $request->query('date')],
        ], 200, ['Cache-Control' => 'no-store, max-age=0']);
    }

    public function rescheduleDates(Appointment $appointment, AvailabilityService $availability): JsonResponse
    {
        Gate::authorize('reschedule', $appointment);

        return response()->json(['data' => $availability->availableDates($appointment->doctor, null, $appointment->id)], 200, ['Cache-Control' => 'no-store, max-age=0']);
    }
}
