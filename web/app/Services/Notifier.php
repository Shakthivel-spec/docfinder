<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Appointment;
use App\Models\User;
use App\Notifications\EventNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The one place that sends event notifications. It never throws (a notification must not break a payment, a call or a
 * chat message) and it de-duplicates: the same (recipient, dedupe key) is delivered once per window.
 */
class Notifier
{
    /**
     * @param  User|iterable<User>  $recipients
     * @param  array<string, scalar|null>  $data
     * @param  string|null  $dedupe  e.g. "payment_success:12"; null = always send
     * @return int number of recipients actually notified
     */
    public function send(User|iterable $recipients, string $kind, string $title, string $body, array $data = [], ?string $dedupe = null, int $dedupeMinutes = 10, bool $pushOnly = false, ?array $mail = null): int
    {
        $recipients = $recipients instanceof User ? [$recipients] : $recipients;
        $sent = 0;

        foreach ($recipients as $user) {
            if (! $user instanceof User || ! $user->isActive()) {
                continue;
            }
            if ($dedupe !== null && ! Cache::add("notif:{$user->id}:{$dedupe}", 1, now()->addMinutes($dedupeMinutes))) {
                continue;
            }

            try {
                $user->notify(new EventNotification($kind, $title, $body, $data, $dedupe ? $kind.'-'.$dedupe : null, $pushOnly, $mail));
                $sent++;
            } catch (Throwable $e) {
                Log::warning('Event notification failed', ['kind' => $kind, 'recipient_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    /** Hospital admins who may see appointments or payments (the ones who need operational news). */
    public function hospitalAdmins(?int $hospitalId, string $permission = 'appointments.view'): \Illuminate\Support\Collection
    {
        if (! $hospitalId) {
            return collect();
        }

        return User::query()->role(Role::Admin)->active()->where('is_super_admin', false)->where('hospital_id', $hospitalId)
            ->get()->filter(fn (User $a) => $a->hasPermission($permission))->values();
    }

    /** In-app route to an appointment for the given recipient. */
    public function appointmentRoute(Appointment $appointment, User $recipient): string
    {
        return match (true) {
            $recipient->isDoctor() => "/doctor/appointment/{$appointment->id}",
            $recipient->isPatient() => "/patient/appointment/{$appointment->id}",
            default => "/admin/appointment/{$appointment->id}",
        };
    }
}
