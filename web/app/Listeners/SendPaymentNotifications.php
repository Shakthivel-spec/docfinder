<?php

namespace App\Listeners;

use App\Events\PaymentOutcome;
use App\Services\Notifier;

/**
 * Payment results to the people who care: the patient (success / failure / refund), and the hospital's admins for
 * transaction updates. The doctor's "payment-confirmed appointment" message is the normal booking notification, which
 * is only sent once the payment is verified. Wording is generic: no amounts, no health details in a push.
 */
class SendPaymentNotifications
{
    public function __construct(private readonly Notifier $notifier) {}

    /** Not named handle(): Laravel would auto-discover it and register it a second time, outside the after-response wrapper. */
    public function notifyOutcome(PaymentOutcome $event): void
    {
        $payment = $event->payment->loadMissing(['appointment', 'patient']);
        $appointment = $payment->appointment;
        if (! $appointment || ! $payment->patient) {
            return;
        }

        $patientRoute = ['route' => "/patient/appointment/{$appointment->id}", 'appointment_id' => $appointment->id, 'payment_id' => $payment->id];
        // A refund result belongs to ONE refund (an admin may retry a failed refund, which is a new refund and a new message).
        if (in_array($event->outcome, ['refunded', 'refund_failed'], true)) {
            $patientRoute['refund_id'] = (string) $payment->refund_merchant_id;
        }
        $key = $payment->id.($patientRoute['refund_id'] ?? false ? ':'.$patientRoute['refund_id'] : '');

        [$title, $body, $kind] = match ($event->outcome) {
            'paid' => ['Payment successful', 'Your payment was received and your appointment is confirmed.', 'payment_success'],
            'failed' => ['Payment unsuccessful', "We couldn't confirm your payment. You have not been charged for a confirmed booking. You can try again while the slot is held.", 'payment_failed'],
            'late' => ['Payment received too late', 'Your payment arrived after the slot was released. It will be refunded automatically.', 'payment_late'],
            'refunded' => ['Refund completed', 'Your refund has been processed to your original payment method.', 'payment_refunded'],
            'refund_failed' => ['Refund needs attention', "We couldn't complete your refund yet. Our team will follow up.", 'refund_failed'],
            default => [null, null, null],
        };
        if ($title === null) {
            return;
        }

        // Each of these is a one-off event. The 10-minute de-duplication of the Notifier is not enough on its own (a result
        // announced again after 10 minutes went out again), so a person who already has this very message is never sent it
        // again, and the cache window is a month rather than minutes.
        $month = 60 * 24 * 30;
        $patients = $this->notNotifiedYet([$payment->patient], $kind, $payment, $patientRoute['refund_id'] ?? null);
        $this->notifier->send($patients, $kind, $title, $body, $patientRoute, "{$kind}:{$key}", $month);

        // Operational news for the hospital: only the money events.
        if (in_array($event->outcome, ['paid', 'failed', 'late', 'refunded', 'refund_failed'], true)) {
            $admins = $this->notifier->hospitalAdmins($appointment->hospital_id, 'payments.view');
            $adminTitle = match ($event->outcome) {
                'paid' => 'Payment received', 'failed' => 'Payment failed', 'late' => 'Late payment to refund',
                'refunded' => 'Refund completed', default => 'Refund failed',
            };
            $admins = $this->notNotifiedYet($admins, 'admin_'.$kind, $payment, $patientRoute['refund_id'] ?? null);
            $this->notifier->send($admins, 'admin_'.$kind, $adminTitle, "Appointment {$appointment->reference}: {$adminTitle}.",
                ['route' => '/admin/payments', 'appointment_id' => $appointment->id, 'payment_id' => $payment->id] + (isset($patientRoute['refund_id']) ? ['refund_id' => $patientRoute['refund_id']] : []),
                "admin_{$kind}:{$key}", $month);
        }
    }

    /**
     * @param  iterable<\App\Models\User>  $users
     * @return list<\App\Models\User> those who do not yet have this payment message in their inbox
     */
    private function notNotifiedYet(iterable $users, string $kind, \App\Models\Payment $payment, ?string $refundId): array
    {
        $out = [];
        foreach ($users as $user) {
            $has = $user->notifications()
                ->where('data->kind', $kind)->where('data->payment_id', $payment->id)
                ->when($refundId !== null, fn ($q) => $q->where('data->refund_id', $refundId))
                ->exists();
            if (! $has) {
                $out[] = $user;
            }
        }

        return $out;
    }
}
