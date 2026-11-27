<?php

namespace App\Services\Video;

use App\Enums\AppointmentStatus;
use App\Enums\VideoSessionStatus;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\User;
use App\Models\VideoSession;
use App\Services\BookingService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Authorises access to a consultation room and tracks the session lifecycle.
 * Credentials are minted only after the backend verified the user's role, the appointment's
 * ownership and status, and the join window.
 */
class VideoService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly BookingService $bookings,
    ) {}

    public function provider(): VideoProvider
    {
        return match (config('doctorapp.video.provider')) {
            'agora' => new AgoraProvider(config('doctorapp.video.agora.app_id'), config('doctorapp.video.agora.app_certificate')),
            default => throw new BookingRuleException('video_provider_unknown', 'The configured video provider is not supported.', 500),
        };
    }

    public function isConfigured(): bool
    {
        try {
            return $this->provider()->isConfigured();
        } catch (BookingRuleException) {
            return false;
        }
    }

    /** Mints (and discards) one token locally: proves the App ID and Certificate produce a valid credential. */
    public function checkCredentials(): string
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('AGORA_APP_ID and AGORA_APP_CERTIFICATE are not both set.');
        }
        $credentials = $this->provider()->issueCredentials('health-check-'.bin2hex(random_bytes(4)), 1, 60);
        if (blank($credentials['token'] ?? null)) {
            throw new \RuntimeException('No token was produced.');
        }

        return 'Agora token generation works (this checks the certificate locally; a live two-party call is the only full test).';
    }

    /** @return array{opens_at: CarbonImmutable, closes_at: CarbonImmutable} */
    public function joinWindow(Appointment $appointment): array
    {
        $start = CarbonImmutable::instance($appointment->starts_at);
        // ONE closing rule everywhere (appointment details, notifications, e-mail, video screen): the room opens
        // `join_minutes_before` minutes before the start and closes `join_grace_minutes` after the booked END time, so an
        // overrunning call can continue and a dropped connection can be re-established. Only the room is extended: slot
        // availability (AvailabilityService) is computed from the booked end and never sees this grace.
        $closes = CarbonImmutable::instance($appointment->ends_at)->addMinutes($this->graceMinutes());

        return [
            'opens_at' => $start->subMinutes($this->settings->int('join_minutes_before')),
            'closes_at' => $closes,
        ];
    }

    /**
     * Is the join action available right now? Used by the UI to enable/disable the button;
     * join() re-checks everything, so this is informational only.
     *
     * `other_party_present` powers the waiting room: it is true while the other participant is connected.
     * It is derived from the join/leave timestamps, so a participant who crashes without leaving still looks
     * present until `video:close-stale` ends the session.
     *
     * `ended_by` / `ended_at` tell the other participant's app to close its call screen; `ends_at`, `seconds_remaining`
     * and `overdue` drive the remaining-time display. Overdue is derived, never a stored status.
     *
     * @return array<string, mixed>
     */
    public function joinStatus(Appointment $appointment, User $user): array
    {
        $window = $this->joinWindow($appointment);
        $reason = $this->joinBlocker($appointment, $user, $window);
        $session = $appointment->videoSession;

        return [
            'can_join' => $reason === null,
            'reason' => $reason,
            'opens_at' => $window['opens_at']->utc()->toIso8601String(),
            'closes_at' => $window['closes_at']->utc()->toIso8601String(),
            'video_configured' => $this->isConfigured(),
            'session_status' => $session?->status->value,
            'other_party_present' => $session ? $this->isPresent($session, $user->id === $appointment->doctor_id ? 'patient' : 'doctor') : false,
            'ended_by' => $session?->status === VideoSessionStatus::Ended ? $session->ended_by : null,
            'ended_at' => $session?->status === VideoSessionStatus::Ended ? $session->ended_at?->utc()->toIso8601String() : null,
            'ends_at' => $appointment->ends_at->utc()->toIso8601String(),
            'seconds_remaining' => max(0, (int) now()->diffInSeconds($appointment->ends_at, false)),
            'overdue' => $appointment->status === AppointmentStatus::InProgress && now()->gt($appointment->ends_at),
            'appointment_status' => $appointment->status->value,
            // Check-in, shared by Web and Mobile: who has arrived, and whether THIS person may check in right now.
            'patient_checked_in_at' => $appointment->patient_checked_in_at?->utc()->toIso8601String(),
            'doctor_checked_in_at' => $appointment->doctor_checked_in_at?->utc()->toIso8601String(),
            'checked_in' => $appointment->{$this->checkInColumn($appointment, $user)} !== null,
            'can_check_in' => $appointment->{$this->checkInColumn($appointment, $user)} === null && $this->checkInBlocker($appointment, $user, $window) === null,
            'check_in_reason' => $appointment->{$this->checkInColumn($appointment, $user)} === null ? $this->checkInBlocker($appointment, $user, $window) : null,
        ];
    }

    private function isPresent(VideoSession $session, string $role): bool
    {
        return $session->status === VideoSessionStatus::Active
            && $session->getAttribute("{$role}_joined_at") !== null
            && $session->getAttribute("{$role}_left_at") === null;
    }

    // --- check-in --------------------------------------------------------------

    /**
     * Why this person cannot check in right now, or null when they can. Check-in is available to the patient and to the doctor of
     * a confirmed (or already running) appointment from the moment the room opens until it closes: the same window as joining.
     * It is independent of the video provider being configured (it is only a record that the person is present).
     */
    public function checkInBlocker(Appointment $appointment, User $user, ?array $window = null): ?string
    {
        if ($user->id !== $appointment->patient_id && $user->id !== $appointment->doctor_id) {
            return 'You are not a participant of this appointment.';
        }
        if (! $user->isActive()) {
            return 'Your account is not active.';
        }
        if (! in_array($appointment->status, [AppointmentStatus::Confirmed, AppointmentStatus::InProgress], true)) {
            return "This appointment is {$appointment->status->label()}, so it cannot be checked in.";
        }
        $window ??= $this->joinWindow($appointment);
        $tz = $this->settings->timezone();
        if (now()->lt($window['opens_at'])) {
            return 'Check-in opens at '.$window['opens_at']->setTimezone($tz)->format('g:i A T').' ('.$this->settings->int('join_minutes_before').' minutes before the start).';
        }
        if (now()->gt($window['closes_at'])) {
            return 'The check-in window for this appointment has closed.';
        }

        return null;
    }

    /** The check-in column of this person on the appointment. */
    public function checkInColumn(Appointment $appointment, User $user): string
    {
        return $user->id === $appointment->doctor_id ? 'doctor_checked_in_at' : 'patient_checked_in_at';
    }

    /**
     * Records that the person has arrived. Idempotent and race-safe: the first check-in is recorded (once, in the appointment
     * history) and a repeat - a double tap, or the same person on the web and in the app - changes nothing. Checking in
     * NEVER changes the appointment status: it becomes In progress only when the video session actually starts.
     *
     * @return array{appointment: Appointment, already: bool}
     */
    public function checkIn(Appointment $appointment, User $user, ?string $client = null): array
    {
        $already = false;

        $locked = DB::transaction(function () use ($appointment, $user, $client, &$already) {
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $column = $this->checkInColumn($locked, $user);

            if ($locked->{$column} !== null) {
                $already = true;

                return $locked;
            }
            if ($reason = $this->checkInBlocker($locked, $user)) {
                throw new BookingRuleException(now()->lt($this->joinWindow($locked)['opens_at']) ? 'too_early' : 'cannot_check_in', $reason, 403);
            }

            $locked->forceFill([$column => now()])->save();
            $this->bookings->recordEvent($locked, 'checked_in', $user, null, $user->id === $locked->doctor_id ? 'doctor' : 'patient', 'Checked in from '.$this->clientLabel($client));

            return $locked;
        });

        if (! $already) {
            // Tell the other participant (their app and web show the same state the next time they look).
            $other = $user->id === $locked->doctor_id ? $locked->patient : $locked->doctor;
            $name = $user->id === $locked->doctor_id ? ($locked->doctor->doctorProfile?->displayName() ?? $user->name) : $user->name;
            app(\App\Services\Notifier::class)->send($other, 'checked_in', $user->id === $locked->doctor_id ? 'Your doctor is ready' : 'Your patient has checked in',
                "{$name} has checked in for the consultation.",
                ['appointment_id' => $locked->id, 'route' => app(\App\Services\Notifier::class)->appointmentRoute($locked, $other)],
                "checkin:{$locked->id}:{$user->id}", 120);
        }

        return ['appointment' => $locked->fresh(['patient', 'doctor.doctorProfile', 'videoSession']), 'already' => $already];
    }

    /** Only these labels are stored, whatever a client sends. */
    private function clientLabel(?string $client): string
    {
        return in_array($client, ['web', 'android', 'ios'], true) ? $client : 'web';
    }

    private function record(VideoSession $session, ?User $user, string $type, ?string $client, ?array $meta = null): void
    {
        $session->events()->create([
            'user_id' => $user?->id,
            'type' => $type,
            'client' => $user ? $this->clientLabel($client) : 'system',
            'meta' => $meta,
        ]);
    }

    /**
     * @return array{provider: string, app_id: string, channel: string, uid: int, token: string, expires_at: int}
     */
    public function issueJoinToken(Appointment $appointment, User $user, ?string $client = null): array
    {
        $reason = $this->joinBlocker($appointment, $user, $this->joinWindow($appointment));
        if ($reason !== null) {
            throw new BookingRuleException('cannot_join', $reason, $reason === self::NOT_CONFIGURED ? 503 : 403);
        }

        $session = $appointment->videoSession()->firstOrFail();
        $provider = $this->provider();

        // Short-lived: never longer than the configured TTL, and capped to the end of the appointment plus a
        // grace period, so a token issued late in the join window (or kept after a cancellation) dies soon.
        $ttl = max(60, min((int) config('doctorapp.video.token_ttl_seconds'), (int) now()->diffInSeconds($this->joinWindow($appointment)['closes_at'], false)));

        $credentials = $provider->issueCredentials($session->provider_room_id, $user->id, $ttl);

        $session->forceFill([$user->id === $appointment->doctor_id ? 'doctor_token_issued_at' : 'patient_token_issued_at' => now()])->save();
        $this->record($session, $user, 'token_issued', $client, ['ttl' => $ttl]);

        return ['provider' => $provider->name()] + $credentials;
    }

    /** Called by the client once it has actually connected to the room. */
    public function start(Appointment $appointment, User $user, ?string $client = null): VideoSession
    {
        $reason = $this->joinBlocker($appointment, $user, $this->joinWindow($appointment), requireProvider: false);
        if ($reason !== null) {
            throw new BookingRuleException('cannot_join', $reason, 403);
        }

        [$session, $rejoin] = DB::transaction(function () use ($appointment, $user, $client) {
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $session = VideoSession::where('appointment_id', $locked->id)->lockForUpdate()->firstOrFail();

            $isDoctor = $user->id === $locked->doctor_id;

            // Presence can't be claimed without connecting: the server must have issued this person a token.
            if ($session->getAttribute($isDoctor ? 'doctor_token_issued_at' : 'patient_token_issued_at') === null) {
                throw new BookingRuleException('token_required', 'Join the room first; the session starts once you are connected.', 409);
            }

            // Coming back after having been in the room is a reconnect, not a first join.
            $rejoin = $session->getAttribute($isDoctor ? 'doctor_joined_at' : 'patient_joined_at') !== null;
            $this->record($session, $user, $rejoin ? 'reconnected' : 'joined', $client);

            $session->forceFill([
                $isDoctor ? 'doctor_joined_at' : 'patient_joined_at' => now(),
                $isDoctor ? 'doctor_left_at' : 'patient_left_at' => null,
                'status' => VideoSessionStatus::Active,
                'started_at' => $session->started_at ?? now(),
                'ended_at' => null,
                'duration_seconds' => null,
                'end_reason' => null,
                'ended_by' => null,
            ])->save();

            $checkInColumn = $this->checkInColumn($locked, $user);
            if ($locked->{$checkInColumn} === null) {
                $locked->forceFill([$checkInColumn => now()])->save();
            }

            if ($locked->status === AppointmentStatus::Confirmed) {
                $this->bookings->transition($locked, AppointmentStatus::InProgress, $user, 'Video session started', 'session_started');
            }

            return [$session, $rejoin];
        });

        if (! $rejoin) {
            \App\Events\CallParticipantJoined::dispatch($appointment->fresh(), $user);
        }

        return $session;
    }

    /**
     * A participant left. The session ends when the doctor leaves or when both have left;
     * a patient dropping alone can reconnect. The appointment stays In Progress until the
     * doctor records the outcome.
     */
    public function end(Appointment $appointment, User $user, ?string $client = null, bool $hangup = false): VideoSession
    {
        $endedNow = false;

        $session = DB::transaction(function () use ($appointment, $user, $client, $hangup, &$endedNow) {
            $locked = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $session = VideoSession::where('appointment_id', $locked->id)->lockForUpdate()->firstOrFail();

            if ($session->status === VideoSessionStatus::Scheduled) {
                throw new BookingRuleException('session_not_started', 'The session has not started.');
            }

            // Already ended (the other side hung up first, or a duplicate request): nothing more to record.
            if ($session->status === VideoSessionStatus::Ended) {
                return $session;
            }

            $isDoctor = $user->id === $locked->doctor_id;
            $session->forceFill([$isDoctor ? 'doctor_left_at' : 'patient_left_at' => now()]);
            $this->record($session, $user, 'left', $client);

            $bothLeft = $session->doctor_left_at && $session->patient_left_at;
            // A hang-up (the End button) ends the call for BOTH sides. A plain leave (connection lost, app closed) lets a
            // patient reconnect, as before; the doctor leaving always ends it.
            if ($session->status === VideoSessionStatus::Active && ($hangup || $isDoctor || $bothLeft)) {
                $session->forceFill([
                    'status' => VideoSessionStatus::Ended,
                    'ended_at' => now(),
                    'duration_seconds' => $session->started_at ? (int) abs($session->started_at->diffInSeconds(now())) : null,
                    'end_reason' => $isDoctor ? 'doctor_ended' : ($bothLeft && ! $hangup ? 'both_left' : 'patient_ended'),
                    'ended_by' => $isDoctor ? 'doctor' : 'patient',
                ]);
                $this->record($session, $user, 'ended', $client, ['reason' => $session->end_reason]);
                $this->bookings->recordEvent($locked, 'session_ended', $user, null, null, 'Video session ended');
                $endedNow = true;
            }

            $session->save();

            return $session;
        });

        // Tell the other participant (push, for a backgrounded app; the open call screen also polls join-status).
        if ($endedNow) {
            \App\Events\CallEnded::dispatch($appointment->fresh(), $user);
        }

        return $session;
    }

    /**
     * Ends sessions still marked Active well after the appointment's scheduled end (a browser closed or a phone
     * died without leaving). Only the session is closed: the appointment keeps its status, because completing
     * it or marking a no-show is the doctor's call. Returns how many sessions were closed.
     */
    public function closeStale(): int
    {
        $cutoff = now()->subMinutes($this->graceMinutes());
        $closed = 0;

        VideoSession::query()
            ->where('status', VideoSessionStatus::Active)
            ->whereHas('appointment', fn ($q) => $q->where('ends_at', '<', $cutoff))
            ->orderBy('id')
            ->each(function (VideoSession $stale) use (&$closed) {
                DB::transaction(function () use ($stale, &$closed) {
                    $session = VideoSession::whereKey($stale->id)->lockForUpdate()->first();
                    if (! $session || $session->status !== VideoSessionStatus::Active) {
                        return;
                    }

                    $session->forceFill([
                        'status' => VideoSessionStatus::Ended,
                        'ended_at' => now(),
                        'duration_seconds' => $session->started_at ? (int) abs($session->started_at->diffInSeconds(now())) : null,
                        'end_reason' => 'stale',
                        'ended_by' => 'system',
                    ])->save();
                    $this->record($session, null, 'closed_stale', null);
                    $closed++;
                });
            });

        return $closed;
    }

    // ---------------------------------------------------------------------

    /** The configurable post-appointment grace (minutes): the room, and every token, stay valid this long after the booked end. */
    public function graceMinutes(): int
    {
        return max(0, $this->settings->int('join_grace_minutes'));
    }

    private const NOT_CONFIGURED = 'Video consultations are pending configuration by the administrator.';

    /** Returns a human-readable reason the user cannot join, or null when they can. */
    private function joinBlocker(Appointment $appointment, User $user, array $window, bool $requireProvider = true): ?string
    {
        $isParticipant = $user->id === $appointment->patient_id || $user->id === $appointment->doctor_id;
        if (! $isParticipant) {
            return 'You are not a participant of this appointment.';
        }

        if (! $user->isActive()) {
            return 'Your account is not active.';
        }

        if (! $appointment->mode->usesVideoRoom() || ! $appointment->videoSession) {
            return 'This appointment is not a video consultation.';
        }

        if (! in_array($appointment->status, [AppointmentStatus::Confirmed, AppointmentStatus::InProgress], true)) {
            return "This appointment is {$appointment->status->label()} and cannot be joined.";
        }

        if (now()->lt($window['opens_at'])) {
            return 'The consultation room opens at '.$window['opens_at']->setTimezone($this->settings->timezone())->format('g:i A').'.';
        }

        if (now()->gt($window['closes_at'])) {
            return 'The join window for this consultation has closed.';
        }

        if ($requireProvider && ! $this->isConfigured()) {
            return self::NOT_CONFIGURED;
        }

        return null;
    }
}
