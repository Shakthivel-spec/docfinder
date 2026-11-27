<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AppointmentStatus;
use App\Enums\SessionOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelAppointmentRequest;
use App\Http\Requests\RecordOutcomeRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\BookingService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Doctor-side schedule. Queries are always scoped to the signed-in doctor (no cross-doctor access). */
class DoctorAppointmentController extends Controller
{
    private const WITH = ['patient.customerProfile', 'doctor.doctorProfile', 'specialty', 'videoSession'];

    public function __construct(private readonly BookingService $bookings, private readonly SettingsService $settings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'scope' => ['nullable', 'in:today,upcoming,past,all'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:'.implode(',', array_column(AppointmentStatus::cases(), 'value'))],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = $request->user()->doctorAppointments()->with(self::WITH);
        $tz = $this->settings->timezone();

        if ($date = $request->query('date')) {
            $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz);
            $query->whereBetween('starts_at', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])->orderBy('starts_at');
        } else {
            match ($request->query('scope', 'upcoming')) {
                'today' => $query->whereBetween('starts_at', [CarbonImmutable::now($tz)->startOfDay()->utc(), CarbonImmutable::now($tz)->endOfDay()->utc()])
                    ->orderBy('starts_at'),
                'past' => $query->past()->orderByDesc('starts_at'),
                'all' => $query->orderByDesc('starts_at'),
                default => $query->upcoming()->orderBy('starts_at'),
            };
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return AppointmentResource::collection($query->paginate((int) $request->query('per_page', 20))->withQueryString());
    }

    public function dashboard(Request $request): JsonResponse
    {
        $doctor = $request->user();
        $tz = $this->settings->timezone();
        $start = CarbonImmutable::now($tz)->startOfDay()->utc();
        $end = CarbonImmutable::now($tz)->endOfDay()->utc();

        $today = $doctor->doctorAppointments()->with(self::WITH)
            ->whereBetween('starts_at', [$start, $end])
            ->whereIn('status', array_column(AppointmentStatus::upcoming(), 'value'))
            ->orderBy('starts_at')->get();

        $next = $doctor->doctorAppointments()->with(self::WITH)->upcoming()->orderBy('starts_at')->first();

        return response()->json(['data' => [
            'today_count' => $today->count(),
            'upcoming_count' => $doctor->doctorAppointments()->upcoming()->count(),
            'completed_count' => $doctor->doctorAppointments()->where('status', AppointmentStatus::Completed->value)->count(),
            'today' => AppointmentResource::collection($today),
            'next' => $next ? new AppointmentResource($next) : null,
        ]]);
    }

    public function show(Request $request, int $appointment): AppointmentResource
    {
        $found = $request->user()->doctorAppointments()->with([...self::WITH, 'events'])->findOrFail($appointment);
        $request->attributes->set('with_timeline', true);

        return new AppointmentResource($found);
    }

    /** Record the session outcome: completed | no_show | follow_up_required. */
    public function updateStatus(RecordOutcomeRequest $request, int $appointment): AppointmentResource
    {
        $found = $request->user()->doctorAppointments()->findOrFail($appointment);
        Gate::authorize('recordOutcome', $found);

        $updated = $this->bookings->recordOutcome(
            $found,
            $request->user(),
            SessionOutcome::from($request->input('outcome')),
            $request->input('note'),
            $request->input('no_show_reason'),
        );

        return new AppointmentResource($updated->load(self::WITH));
    }

    public function cancel(CancelAppointmentRequest $request, int $appointment): AppointmentResource
    {
        $found = $request->user()->doctorAppointments()->findOrFail($appointment);

        return new AppointmentResource(
            $this->bookings->cancel($found, $request->user(), $request->input('reason'))->load(self::WITH)
        );
    }
}
