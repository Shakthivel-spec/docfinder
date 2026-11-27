<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DoctorResource;
use App\Http\Resources\SpecialtyResource;
use App\Models\Specialty;
use App\Services\Availability\AvailabilityService;
use App\Services\DoctorDirectory;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Public discovery: specialties, doctors, availability. */
class CatalogController extends Controller
{
    public function __construct(
        private readonly DoctorDirectory $directory,
        private readonly AvailabilityService $availability,
        private readonly SettingsService $settings,
    ) {}

    public function config(): JsonResponse
    {
        return response()->json(['data' => [
            'timezone' => $this->settings->timezone(),
            'currency' => $this->settings->currency(),
            'enabled_modes' => $this->settings->enabledModes(),
            'payments_enabled' => $this->settings->paymentsEnabled(),
            'booking' => [
                'advance_booking_days' => $this->settings->int('advance_booking_days'),
                'cancellation_deadline_hours' => $this->settings->int('cancellation_deadline_hours'),
                'reschedule_deadline_hours' => $this->settings->int('reschedule_deadline_hours'),
                'max_reschedules' => $this->settings->int('max_reschedules'),
                'join_minutes_before' => $this->settings->int('join_minutes_before'),
                'join_grace_minutes' => $this->settings->int('join_grace_minutes'),
            ],
            'video' => [
                'provider' => config('doctorapp.video.provider'),
                // True only when server-side credentials exist; clients show "pending configuration" otherwise.
                'configured' => app(\App\Services\Video\VideoService::class)->isConfigured(),
            ],
            'emergency_notice' => 'This service is not for emergencies. If you are in crisis or need urgent help, contact your local emergency number.',
        ]]);
    }

    /** Hospitals a patient can book at (active, subscription usable, with at least one bookable doctor). */
    public function hospitals(): JsonResponse
    {
        $rows = \App\Models\Hospital::bookable()
            ->whereHas('doctors', fn ($d) => $d->where('status', 'active'))
            ->orderBy('name')->get(['id', 'name', 'city', 'address']);

        return response()->json(['data' => $rows->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'city' => $h->city, 'address' => $h->address])->values()]);
    }

    public function specialties(): AnonymousResourceCollection
    {
        return SpecialtyResource::collection(
            Specialty::active()->withCount(['doctorProfiles' => fn ($q) => $q->bookable()])->orderBy('name')->get()
        );
    }

    public function doctors(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'specialty_id' => ['nullable', 'integer'],
            'hospital_id' => ['nullable', 'integer'],
            'mode' => ['nullable', 'string', 'in:video,audio,in_person'],
            'fee_min' => ['nullable', 'integer', 'min:0'],
            'fee_max' => ['nullable', 'integer', 'min:0'],
            'sort' => ['nullable', 'in:'.implode(',', DoctorDirectory::SORTS)],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        return DoctorResource::collection($this->directory->search($filters, (int) ($filters['per_page'] ?? 12)));
    }

    public function doctor(int $doctor): DoctorResource
    {
        return new DoctorResource($this->findOrFail($doctor));
    }

    /** Dates in the booking window that still have at least one free slot. */
    public function dates(int $doctor): JsonResponse
    {
        $profile = $this->findOrFail($doctor);

        return response()->json([
            'data' => $this->availability->availableDates($profile->user),
            'meta' => ['timezone' => $this->settings->timezone()],
        ], 200, ['Cache-Control' => 'no-store, max-age=0']);
    }

    /**
     * Authoritative slot list for one day: ONLY slots that can be booked right now. Booked, past, break and out-of-hours times
     * are never sent, so no patient can see (or be tempted by) another patient's booking. Never cached.
     */
    public function slots(Request $request, int $doctor): JsonResponse
    {
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $profile = $this->findOrFail($doctor);
        $tz = $this->settings->timezone();

        return response()->json([
            'data' => $this->availability->slotsForDate($profile->user, $request->query('date'))
                ->filter->isAvailable()->map->toArray($tz)->values(),
            'meta' => [
                'timezone' => $tz,
                'duration_minutes' => $this->availability->durationFor($profile->user),
                'date' => $request->query('date'),
            ],
        ], 200, ['Cache-Control' => 'no-store, max-age=0']);
    }

    private function findOrFail(int $doctorUserId)
    {
        return $this->directory->find($doctorUserId) ?? abort(404, 'Doctor not found.');
    }
}
