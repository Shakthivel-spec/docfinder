<?php

namespace App\Jobs;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Notifications\AppointmentNotification;
use App\Services\ReminderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Sends one reminder ("reminder_30m", "reminder_10m" or "reminder_start") for one appointment to the patient and the
 * doctor, on every channel the person has (in-app, e-mail, push). Queued by {@see ReminderService}, which has already stamped
 * the appointment's `reminder_*_sent_at` column and recorded the reminder in `appointment_reminders`.
 *
 * Reliability:
 *  - a recipient who was already notified (a retry after the other recipient failed) is skipped, so nobody gets two;
 *  - the job knows which start time it was queued for: if the appointment was moved or cancelled meanwhile it does nothing;
 *  - if a recipient could not be notified the job fails and the queue retries it with a back-off;
 *  - when every retry is used up, the stamp is cleared so the scheduler offers the reminder again while it is still relevant
 *    (up to ReminderService::MAX_ATTEMPTS), and the error stays on the reminder's record.
 * Per-channel delivery results (mail, in-app, push) are written to `notification_logs` by LogNotificationDelivery.
 */
class SendAppointmentReminder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /** @param  int|null  $startsAt  the appointment's start (unix time) when this was queued; null = do not check */
    public function __construct(public readonly int $appointmentId, public readonly string $kind, public readonly ?int $startsAt = null)
    {
        $this->afterCommit();
    }

    public function handle(ReminderService $reminders): void
    {
        $appointment = Appointment::with(['patient', 'doctor.doctorProfile'])->find($this->appointmentId);

        // Cancelled, rescheduled away or already started/finished in the meantime: nothing to remind about.
        if (! $appointment || $appointment->status !== AppointmentStatus::Confirmed) {
            $this->settle($appointment, AppointmentReminder::CANCELLED, 'status_changed');

            return;
        }
        // Moved to another time after this job was queued: the new time has its own reminders.
        if ($this->startsAt !== null && $appointment->starts_at->getTimestamp() !== $this->startsAt) {
            return;
        }

        $row = $reminders->row($appointment, $this->kind);
        $row->increment('attempts');

        $failed = [];
        foreach ([$appointment->patient, $appointment->doctor] as $recipient) {
            if (! $recipient) {
                continue;
            }
            // Includes the start time: a reminder for a new time after a move is a different reminder.
            $key = "reminder:{$appointment->id}:{$this->kind}:{$appointment->starts_at->getTimestamp()}:{$recipient->id}";
            if (! Cache::add($key, 1, now()->addHours(3))) {
                continue; // already delivered to this person
            }

            try {
                $recipient->notify(new AppointmentNotification($this->kind, $appointment));
            } catch (Throwable $e) {
                Cache::forget($key);
                $failed[] = $recipient->id;
                Log::warning('Reminder failed', ['kind' => $this->kind, 'appointment_id' => $appointment->id, 'recipient_id' => $recipient->id, 'error' => $e->getMessage()]);
            }
        }

        if ($failed !== []) {
            $message = "Reminder {$this->kind} for appointment {$appointment->id} failed for recipient(s) ".implode(',', $failed).'.';
            $row->update(['status' => AppointmentReminder::FAILED, 'last_error' => $message]);

            throw new RuntimeException($message);
        }

        $row->update(['status' => AppointmentReminder::SENT, 'sent_at' => now(), 'last_error' => null]);
    }

    /** Every retry is used up: release the claim so the next scheduler run can offer the reminder again. */
    public function failed(Throwable $e): void
    {
        $appointment = Appointment::find($this->appointmentId);
        $column = ReminderService::KINDS[$this->kind][0] ?? null;

        $attempts = 0;
        if ($appointment) {
            $row = app(ReminderService::class)->row($appointment, $this->kind);
            $row->update(['status' => AppointmentReminder::FAILED, 'last_error' => mb_substr($e->getMessage(), 0, 500)]);
            $attempts = $row->fresh()->attempts;
        }

        // Retry from the scheduler until the cap; after that the stamp stays and the failure stays on record.
        if ($column && $attempts < ReminderService::MAX_ATTEMPTS) {
            Appointment::whereKey($this->appointmentId)->update([$column => null]);
        }
        Log::error('Reminder gave up after retries', ['kind' => $this->kind, 'appointment_id' => $this->appointmentId, 'attempts' => $attempts, 'error' => $e->getMessage()]);
    }

    private function settle(?Appointment $appointment, string $status, string $reason): void
    {
        if (! $appointment) {
            return;
        }
        app(ReminderService::class)->row($appointment, $this->kind)->update(['status' => $status, 'cancel_reason' => $reason]);
    }
}
