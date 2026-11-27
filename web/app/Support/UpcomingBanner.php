<?php

namespace App\Support;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\Video\VideoService;

/**
 * The "your appointment is coming up" banner of the patient and doctor web portals: the person's next confirmed (or running)
 * appointment that starts within the next hour or is still in progress, with whether the room window is open and whether they can
 * check in. Computed from the same rules as the join status the app uses, so web and app always agree.
 */
final class UpcomingBanner
{
    /** @return array<string, mixed>|null */
    public static function for(User $user): ?array
    {
        if (! $user->isPatient() && ! $user->isDoctor()) {
            return null;
        }
        $area = $user->role->value;

        /** @var Appointment|null $a */
        $a = Appointment::query()->where($user->isPatient() ? 'patient_id' : 'doctor_id', $user->id)
            ->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::InProgress->value])
            ->where('ends_at', '>', now())->where('starts_at', '<=', now()->addMinutes(60))
            ->with(['patient', 'doctor.doctorProfile', 'videoSession'])->orderBy('starts_at')->first();
        if (! $a) {
            return null;
        }

        $video = app(VideoService::class);
        $window = $video->joinWindow($a);
        $column = $video->checkInColumn($a, $user);
        $isVideo = $a->mode->usesVideoRoom();

        return [
            'appointment' => $a,
            'with' => $user->isPatient() ? ($a->doctor->doctorProfile?->displayName() ?? $a->doctor->name) : $a->patient->name,
            'starts_label' => $a->startsAtLocal()->format('g:i A T'),
            'seconds_until' => (int) now()->diffInSeconds($a->starts_at, false),
            'in_progress' => $a->status === AppointmentStatus::InProgress,
            'window_open' => $isVideo && now()->gte($window['opens_at']) && now()->lte($window['closes_at']),
            'checked_in' => $a->{$column} !== null,
            'can_check_in' => $isVideo && $a->{$column} === null && $video->checkInBlocker($a, $user, $window) === null,
            'url' => route("{$area}.appointments.show", $a->id),
            'check_in_url' => route("{$area}.appointments.check-in", $a->id),
            'timezone' => app(SettingsService::class)->timezone(),
        ];
    }
}
