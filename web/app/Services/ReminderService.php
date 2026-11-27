<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Jobs\SendAppointmentReminder;
use App\Models\Appointment;
use App\Models\AppointmentReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Finds the appointments that are due a reminder and queues one {@see SendAppointmentReminder} job for each.
 * Three reminders, all measured from the booked start time (an absolute instant, so Asia/Kolkata and every other
 * timezone agree on "30 minutes before"): 30 minutes before, 10 minutes before (the room opens), and at the start
 * (a Join Consultation notification). Run every minute by the scheduler (routes/console.php).
 *
 * Each reminder has its own `reminder_*_sent_at` column on the appointment. It is stamped atomically when the reminder is
 * claimed, so running the command twice (or two workers racing) never double-sends; if sending fails the job clears
 * the stamp and the next minute's run (or the queue's retry) tries again, for as long as the reminder is still relevant.
 *
 * Alongside the stamp, `appointment_reminders` keeps one row per reminder and appointment TIME (scheduled -> queued -> sent /
 * failed / cancelled). It is the processing record: when an appointment is moved the rows for the old time are cancelled and
 * new ones are scheduled; when it is cancelled every open row is cancelled; failures keep their error and attempt count.
 */
class ReminderService
{
    /** kind => [stamp column, minutes before the start the reminder belongs to] */
    public const KINDS = [
        'reminder_30m' => ['reminder_30m_sent_at', 30],
        'reminder_10m' => ['reminder_10m_sent_at', 10],
        'reminder_start' => ['reminder_start_sent_at', 0],
    ];

    /** After this many failed attempts a reminder stops being retried (and the failure stays on record). */
    public const MAX_ATTEMPTS = 6;

    /** @return array{reminder_30m: int, reminder_10m: int, reminder_start: int} number of reminders queued per kind */
    public function sendDue(): array
    {
        return [
            // Each window ends where the next reminder takes over, so a late scheduler run never sends a stale "30 minutes"
            // reminder 5 minutes before the start. Appointments booked inside the lead time skip that reminder: the booking
            // confirmation already told them.
            'reminder_30m' => $this->dispatch('reminder_30m', fn ($q) => $q
                ->where('starts_at', '<=', now()->addMinutes(30))
                ->where('starts_at', '>', now()->addMinutes(10))
                ->whereColumn('created_at', '<=', DB::raw('DATE_SUB(starts_at, INTERVAL 30 MINUTE)'))),
            'reminder_10m' => $this->dispatch('reminder_10m', fn ($q) => $q
                ->where('starts_at', '<=', now()->addMinutes(10))
                ->where('starts_at', '>', now())
                ->whereColumn('created_at', '<=', DB::raw('DATE_SUB(starts_at, INTERVAL 10 MINUTE)'))),
            // At the start time and until the booked end, only for appointments nobody has joined yet.
            'reminder_start' => $this->dispatch('reminder_start', fn ($q) => $q
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>', now())),
        ];
    }

    // --- the processing record ---------------------------------------------------------------------------------

    /**
     * Brings the reminder rows in line with the appointment as it is NOW: a confirmed appointment gets its three rows for its
     * current start time and every open row for any other time is cancelled; anything else cancels all open rows.
     * Never throws: bookkeeping must not undo a booking.
     *
     * @param  bool  $skipPast  rows whose moment has already passed are marked skipped and stamped, so moving an appointment
     *                          to 5 minutes from now does not fire a stale "30 minutes" reminder
     */
    public function sync(Appointment $appointment, bool $skipPast = false): void
    {
        try {
            if ($appointment->status !== AppointmentStatus::Confirmed) {
                $this->cancelOpen($appointment, 'status_'.$appointment->status->value);

                return;
            }

            $starts = $appointment->starts_at->copy()->utc();
            $keep = [];
            foreach (self::KINDS as $kind => [$column, $minutes]) {
                $due = $starts->copy()->subMinutes($minutes);
                $keep[$kind] = $due->format('Y-m-d H:i:s');
                $row = AppointmentReminder::firstOrCreate(['appointment_id' => $appointment->id, 'kind' => $kind, 'scheduled_for' => $due],
                    ['status' => AppointmentReminder::SCHEDULED]);
                if ($skipPast && $minutes > 0 && $due->lte(now()) && $row->status === AppointmentReminder::SCHEDULED) {
                    $row->update(['status' => AppointmentReminder::CANCELLED, 'cancel_reason' => 'already_past']);
                    Appointment::whereKey($appointment->id)->update([$column => now()]);
                }
            }

            AppointmentReminder::where('appointment_id', $appointment->id)
                ->whereIn('status', [AppointmentReminder::SCHEDULED, AppointmentReminder::QUEUED, AppointmentReminder::FAILED])
                ->get()
                ->reject(fn (AppointmentReminder $r) => ($keep[$r->kind] ?? null) === $r->scheduled_for->format('Y-m-d H:i:s'))
                ->each(fn (AppointmentReminder $r) => $r->update(['status' => AppointmentReminder::CANCELLED, 'cancel_reason' => 'time_changed']));
        } catch (Throwable $e) {
            Log::warning('Reminder schedule could not be recorded', ['appointment_id' => $appointment->id, 'error' => $e->getMessage()]);
        }
    }

    /** The appointment moved: forget what was already sent for the old time so every reminder is due again for the new one. */
    public function reschedule(Appointment $appointment): void
    {
        $cleared = ['reminder_30m_sent_at' => null, 'reminder_10m_sent_at' => null, 'reminder_start_sent_at' => null];
        Appointment::whereKey($appointment->id)->update($cleared);
        $appointment->forceFill($cleared)->syncOriginal();
        $this->sync($appointment, skipPast: true);
    }

    public function cancelOpen(Appointment $appointment, string $reason): int
    {
        return AppointmentReminder::where('appointment_id', $appointment->id)
            ->whereIn('status', [AppointmentReminder::SCHEDULED, AppointmentReminder::QUEUED, AppointmentReminder::FAILED])
            ->update(['status' => AppointmentReminder::CANCELLED, 'cancel_reason' => $reason, 'updated_at' => now()]);
    }

    public function row(Appointment $appointment, string $kind): AppointmentReminder
    {
        $due = $appointment->starts_at->copy()->utc()->subMinutes(self::KINDS[$kind][1]);

        return AppointmentReminder::firstOrCreate(['appointment_id' => $appointment->id, 'kind' => $kind, 'scheduled_for' => $due], ['status' => AppointmentReminder::SCHEDULED]);
    }

    // ------------------------------------------------------------------------------------------------------------

    private function dispatch(string $kind, \Closure $window): int
    {
        [$stampColumn] = self::KINDS[$kind];
        $queued = 0;

        $query = Appointment::query()
            ->where('status', AppointmentStatus::Confirmed->value)
            ->whereNull($stampColumn);
        $window($query);

        $query->orderBy('id')->chunkById(100, function ($appointments) use ($kind, $stampColumn, &$queued) {
            foreach ($appointments as $appointment) {
                // A reminder that failed too many times stays failed (and on record) instead of retrying every minute.
                $row = $this->row($appointment, $kind);
                if ($row->status === AppointmentReminder::FAILED && $row->attempts >= self::MAX_ATTEMPTS) {
                    continue;
                }

                // Claim first (atomically): if two workers race, only one wins the update.
                $claimed = Appointment::whereKey($appointment->id)->whereNull($stampColumn)->update([$stampColumn => now()]);
                if (! $claimed) {
                    continue;
                }

                try {
                    $row->update(['status' => AppointmentReminder::QUEUED, 'queued_at' => now()]);
                    SendAppointmentReminder::dispatch($appointment->id, $kind, $appointment->starts_at->getTimestamp());
                    $queued++;
                } catch (Throwable $e) {
                    // The job could not even be queued: release the claim so the next run tries again.
                    Appointment::whereKey($appointment->id)->update([$stampColumn => null]);
                    $row->update(['status' => AppointmentReminder::FAILED, 'last_error' => mb_substr($e->getMessage(), 0, 500), 'attempts' => $row->attempts + 1]);
                    Log::warning('Reminder could not be queued', ['kind' => $kind, 'appointment_id' => $appointment->id, 'error' => $e->getMessage()]);
                }
            }
        });

        return $queued;
    }
}
