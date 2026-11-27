<?php

namespace App\Services\Payments;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentOutcome;
use App\Exceptions\BookingRuleException;
use App\Exceptions\PaymentGatewayException;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BookingService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Appointment payments through PhonePe.
 *
 * Rules this class enforces:
 *  - The app's / browser's claim of success is never trusted. A payment becomes Paid only after OUR server asked
 *    PhonePe for the order status ({@see verify()}) and the amount matched. Webhooks merely trigger that same check.
 *  - One appointment can be paid once: a second initiate reuses the open attempt or refuses; nothing is double-charged.
 *  - A held slot is confirmed only by a verified payment. Late money (after expiry) is refunded, never "resurrected".
 */
class PaymentService
{
    public function __construct(
        private readonly PhonePeClient $gateway,
        private readonly BookingService $bookings,
        private readonly SettingsService $settings,
        private readonly AuditService $audit,
    ) {}

    public function isEnabled(): bool
    {
        return $this->settings->paymentsEnabled() && $this->gateway->isConfigured();
    }

    // --- initiate ------------------------------------------------------------

    /**
     * Starts (or resumes) a payment for a held appointment.
     *
     * @param  'app'|'web'  $channel
     * @return array{payment: Payment, client: array<string, mixed>}  `client` is what the app/browser needs to pay
     */
    public function initiate(Appointment $appointment, User $patient, string $channel = 'app', ?string $redirectUrl = null): array
    {
        if ($appointment->patient_id !== $patient->id) {
            throw new BookingRuleException('forbidden', 'This appointment does not belong to you.', 403);
        }
        if (! $this->isEnabled()) {
            throw new PaymentGatewayException('Payments are disabled or PhonePe is not configured.', null, notConfigured: true);
        }

        // Serialises double taps and parallel requests for the same appointment.
        return Cache::lock('pay-initiate:'.$appointment->id, 25)->block(10, function () use ($appointment, $channel, $redirectUrl) {
            $appointment->refresh();

            if ($appointment->payment_status === PaymentStatus::Paid || $appointment->status === AppointmentStatus::Confirmed) {
                throw new BookingRuleException('already_paid', 'This appointment is already paid.', 409);
            }
            if ($appointment->status !== AppointmentStatus::PendingPayment) {
                throw new BookingRuleException('not_awaiting_payment', 'This appointment is no longer waiting for payment.');
            }
            if ($appointment->expires_at && $appointment->expires_at->isPast()) {
                throw new BookingRuleException('reservation_expired', 'The reservation has expired. Please choose a time again.');
            }
            if ($appointment->fee_amount <= 0) {
                throw new BookingRuleException('nothing_to_pay', 'This appointment has no fee to pay.');
            }

            // An earlier attempt may have been paid while the app was away: check before opening a new order.
            foreach ($appointment->payments()->where('provider', 'phonepe')->where('status', PaymentStatus::Pending->value)->latest('id')->get() as $open) {
                $open = $this->verify($open, 'api');
                if ($open->status === PaymentStatus::Paid) {
                    throw new BookingRuleException('already_paid', 'This appointment is already paid.', 409);
                }
                if ($open->isOpen() && $open->channel === $channel && $this->resumable($open)) {
                    return ['payment' => $open, 'client' => $this->clientPayload($open)];
                }
            }

            return $this->createAttempt($appointment->fresh(), $channel, $redirectUrl);
        });
    }

    /** @return array{payment: Payment, client: array<string, mixed>} */
    private function createAttempt(Appointment $appointment, string $channel, ?string $redirectUrl = null): array
    {
        $merchantOrderId = 'DA-'.$appointment->reference.'-'.Str::upper(Str::random(6)); // [A-Za-z0-9_-], well under 63
        $secondsLeft = $appointment->expires_at ? max(0, now()->diffInSeconds($appointment->expires_at, false)) : 900;
        $expireAfter = max(300, (int) $secondsLeft);
        $meta = ['udf1' => $appointment->reference];

        $payment = Payment::create([
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'hospital_id' => $appointment->hospital_id,
            'provider' => 'phonepe',
            'channel' => $channel,
            'merchant_order_id' => $merchantOrderId,
            'amount' => $appointment->fee_amount,
            'currency' => $appointment->currency,
            'status' => PaymentStatus::Pending,
            'recorded_by' => 'gateway',
            'expires_at' => now()->addSeconds($expireAfter),
        ]);

        try {
            if ($channel === 'web') {
                // The website passes its own signed return URL; otherwise the configured one is used.
                if ($redirectUrl === null) {
                    $redirect = (string) config('doctorapp.phonepe.web_redirect_url');
                    if ($redirect === '') {
                        throw new PaymentGatewayException('PHONEPE_WEB_REDIRECT_URL is not set.', null, notConfigured: true);
                    }
                    $redirectUrl = $redirect.(str_contains($redirect, '?') ? '&' : '?').'ref='.urlencode($appointment->reference);
                }
                $order = $this->gateway->createWebPayment($merchantOrderId, $payment->amountPaise(), $expireAfter, $redirectUrl, $meta);
                $payment->forceFill(['order_id' => $order['order_id'], 'gateway_state' => $order['state'], 'meta' => ['redirect_url' => $order['redirect_url']]])->save();
            } else {
                $order = $this->gateway->createSdkOrder($merchantOrderId, $payment->amountPaise(), $expireAfter, $meta);
                // The SDK token is short-lived and single-order. Stored encrypted only so an interrupted checkout can resume.
                $payment->forceFill(['order_id' => $order['order_id'], 'gateway_state' => $order['state'], 'meta' => ['token' => Crypt::encryptString($order['token'])]])->save();
            }
        } catch (PaymentGatewayException $e) {
            $payment->forceFill(['status' => PaymentStatus::Failed, 'failure_code' => 'initiate_failed'])->save();
            $this->log($payment, 'initiate', 'api', false, $e->httpStatus, $e->getMessage());
            throw $e;
        }

        // Keep the slot held at least as long as the order can still be paid, so a late success is not orphaned.
        if ($appointment->expires_at && $appointment->expires_at->lt($payment->expires_at)) {
            $appointment->forceFill(['expires_at' => $payment->expires_at])->save();
        }

        $this->log($payment, 'initiate', 'api', true, 200, "Order created ({$channel})", ['merchant_order_id' => $merchantOrderId, 'amount_paise' => $payment->amountPaise()]);

        return ['payment' => $payment, 'client' => $this->clientPayload($payment)];
    }

    private function resumable(Payment $payment): bool
    {
        return $payment->channel === 'web' ? filled($payment->meta['redirect_url'] ?? null) : filled($payment->meta['token'] ?? null);
    }

    /**
     * What the client needs, and nothing more: no client secret, no merchant credentials other than the public merchant id.
     *
     * @return array<string, mixed>
     */
    public function clientPayload(Payment $payment): array
    {
        $base = [
            'payment_id' => $payment->id,
            'channel' => $payment->channel,
            'merchant_order_id' => $payment->merchant_order_id,
            'expires_at' => $payment->expires_at?->utc()->toIso8601String(),
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ];

        if ($payment->channel === 'web') {
            return $base + ['redirect_url' => $payment->meta['redirect_url'] ?? null];
        }

        return $base + [
            'environment' => $this->gateway->environment() === 'production' ? 'PRODUCTION' : 'SANDBOX',
            'merchant_id' => config('doctorapp.phonepe.merchant_id'),
            'order_id' => $payment->order_id,
            'token' => filled($payment->meta['token'] ?? null) ? Crypt::decryptString($payment->meta['token']) : null,
        ];
    }

    // --- verify --------------------------------------------------------------

    /**
     * Asks PhonePe for the order's state and applies it. Safe to call any number of times, from the app, the webhook
     * or the scheduler: only the first verified success confirms the appointment.
     */
    public function verify(Payment $payment, string $source = 'api'): Payment
    {
        if (! $payment->isGateway() || $payment->status !== PaymentStatus::Pending) {
            return $payment;
        }

        try {
            $status = $this->gateway->orderStatus($payment->merchant_order_id);
        } catch (PaymentGatewayException $e) {
            // The gateway being unreachable is NOT a failed payment: leave it pending and say so honestly.
            $payment->forceFill(['last_checked_at' => now()])->save();
            $this->log($payment, 'status', $source, false, $e->httpStatus, $e->getMessage());

            return $payment;
        }

        $this->log($payment, 'status', $source, true, 200, 'Order state '.$status['state'], $status['raw']);

        if ($status['state'] === 'COMPLETED') {
            return $this->applyPaid($payment, $status);
        }
        if ($status['state'] === 'FAILED') {
            return $this->applyFailed($payment, $status['failure_code']);
        }

        $payment->forceFill(['gateway_state' => $status['state'], 'last_checked_at' => now()])->save();

        return $payment;
    }

    /** @param array{amount: ?int, transaction_id: ?string} $status */
    private function applyPaid(Payment $payment, array $status): Payment
    {
        // The amount PhonePe took must equal what we asked for. A mismatch is never settled automatically.
        if ($status['amount'] !== null && $status['amount'] !== $payment->amountPaise()) {
            $payment->forceFill(['gateway_state' => 'COMPLETED', 'failure_code' => 'amount_mismatch', 'last_checked_at' => now()])->save();
            $this->log($payment, 'status', 'api', false, 200, 'Amount mismatch: expected '.$payment->amountPaise().' got '.$status['amount']);
            Log::error('PhonePe amount mismatch', ['payment_id' => $payment->id]);

            return $payment;
        }

        $outcome = DB::transaction(function () use ($payment, $status) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentStatus::Pending) {
                return [$locked, null]; // another request already settled it
            }
            $locked->forceFill([
                'status' => PaymentStatus::Paid, 'gateway_state' => 'COMPLETED', 'transaction_id' => $status['transaction_id'] ?: null,
                'verified_at' => now(), 'last_checked_at' => now(), 'failure_code' => null, 'meta' => null,
            ])->save();

            return [$locked, $this->bookings->settleGatewayPayment($locked->appointment()->firstOrFail())['outcome']];
        });

        [$locked, $result] = $outcome;

        if ($result === 'confirmed') {
            PaymentOutcome::dispatch($locked, 'paid');
        } elseif ($result === 'late') {
            // Money for a slot we can no longer honour: give it back automatically.
            PaymentOutcome::dispatch($locked, 'late');
            try {
                $this->refund($locked, null, 'Payment arrived after the reservation expired', null);
            } catch (\Throwable $e) {
                Log::warning('Automatic refund of a late payment failed; it stays refund-pending for an admin', ['payment_id' => $locked->id]);
            }
        }

        return $locked->refresh();
    }

    private function applyFailed(Payment $payment, ?string $code): Payment
    {
        $changed = false;
        DB::transaction(function () use ($payment, $code, &$changed) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentStatus::Pending) {
                return;
            }
            $locked->forceFill(['status' => PaymentStatus::Failed, 'gateway_state' => 'FAILED', 'failure_code' => $code, 'last_checked_at' => now(), 'meta' => null])->save();
            $this->bookings->noteGatewayPaymentFailed($locked->appointment()->firstOrFail(), $code);
            $changed = true;
        });

        $payment->refresh();
        if ($changed) {
            PaymentOutcome::dispatch($payment, 'failed');
        }

        return $payment;
    }

    // --- webhook -------------------------------------------------------------

    /**
     * True when the Authorization header is SHA256("username:password") for the credentials chosen in the PhonePe
     * dashboard. Constant-time. Never true when the credentials are not configured.
     */
    public function webhookAuthorized(?string $header): bool
    {
        $user = config('doctorapp.phonepe.webhook_username');
        $pass = config('doctorapp.phonepe.webhook_password');
        if (blank($user) || blank($pass) || blank($header)) {
            return false;
        }

        $given = strtolower(trim(preg_replace('/^sha256\s*/i', '', trim($header))));

        return hash_equals(hash('sha256', $user.':'.$pass), $given);
    }

    /**
     * Handles a verified webhook. The payload only tells us WHICH payment changed; the state itself is fetched from
     * PhonePe, so a forged or replayed body can never mark anything paid. Returns true when it related to a payment.
     *
     * @param  array<string, mixed>  $body
     */
    public function handleWebhook(array $body): bool
    {
        $event = (string) ($body['event'] ?? $body['type'] ?? '');
        $payload = is_array($body['payload'] ?? null) ? $body['payload'] : [];
        $this->log(null, 'webhook', 'webhook', true, 200, "Event {$event}", $this->gateway->redact(['event' => $event, 'merchantOrderId' => $payload['merchantOrderId'] ?? null, 'state' => $payload['state'] ?? null]));

        if (str_contains($event, 'refund')) {
            $payment = Payment::where('refund_merchant_id', $payload['merchantRefundId'] ?? '-')->first();
            if ($payment) {
                $this->refreshRefund($payment, 'webhook');

                return true;
            }

            return false;
        }

        $payment = Payment::where('merchant_order_id', $payload['merchantOrderId'] ?? '-')->first();
        if (! $payment) {
            return false;
        }
        $this->verify($payment, 'webhook');

        return true;
    }

    // --- refunds -------------------------------------------------------------

    /**
     * Sends a refund to PhonePe for a paid gateway payment. Refunds are for the full amount unless $amount is given.
     */
    public function refund(Payment $payment, ?int $amount, string $reason, ?User $actor): Payment
    {
        $payment->refresh();
        if (! $payment->isGateway() || $payment->status !== PaymentStatus::Paid) {
            throw new BookingRuleException('not_refundable', 'Only a paid online payment can be refunded.');
        }
        if ($payment->refund_merchant_id && $payment->refund_status && $payment->refund_status !== 'failed') {
            throw new BookingRuleException('refund_exists', 'A refund has already been started for this payment.', 409);
        }
        $amount ??= $payment->amount;
        if ($amount < 1 || $amount > $payment->amount) {
            throw new BookingRuleException('invalid_amount', 'The refund amount must be between 1 and the amount paid.');
        }

        $refundId = 'RF-'.$payment->id.'-'.Str::upper(Str::random(6));

        try {
            $result = $this->gateway->refund($refundId, $payment->merchant_order_id, $amount * 100);
        } catch (PaymentGatewayException $e) {
            $this->log($payment, 'refund', $actor ? 'admin' : 'api', false, $e->httpStatus, $e->getMessage());
            throw $e;
        }

        $payment->forceFill([
            'refund_merchant_id' => $refundId, 'refund_amount' => $amount, 'refund_reason' => Str::limit($reason, 250, ''),
            'refund_status' => strtolower($result['state']),
        ])->save();
        $this->log($payment, 'refund', $actor ? 'admin' : 'api', true, 200, 'Refund requested: '.$result['state'], $result['raw']);

        $appointment = $payment->appointment()->firstOrFail();
        if ($appointment->payment_status === PaymentStatus::Paid) {
            $appointment->forceFill(['payment_status' => PaymentStatus::RefundPending])->save();
        }
        if ($actor) {
            $this->audit->record('payment.refund_requested', $payment, new: ['amount' => $amount, 'reason' => $reason], actor: $actor);
        }

        return $this->refreshRefund($payment);
    }

    /** Reads the refund's state from PhonePe and applies it. */
    public function refreshRefund(Payment $payment, string $source = 'api'): Payment
    {
        // The scheduler, the PhonePe webhook and the admin's Refresh button can all arrive for the same refund. Whoever holds
        // an old copy of the row must not announce the result a second time, so: one at a time, always on a fresh read.
        $lock = Cache::lock('refund-refresh:'.$payment->id, 30);
        if (! $lock->get()) {
            return $payment->refresh();
        }

        try {
            $payment->refresh();
            if (! $payment->refund_merchant_id || in_array($payment->refund_status, ['completed', 'failed'], true)) {
                return $payment;
            }

            try {
                $result = $this->gateway->refundStatus($payment->refund_merchant_id);
            } catch (PaymentGatewayException $e) {
                $this->log($payment, 'refund_status', $source, false, $e->httpStatus, $e->getMessage());

                return $payment;
            }
            $this->log($payment, 'refund_status', $source, true, 200, 'Refund state '.$result['state'], $result['raw']);

            $state = strtolower($result['state']);

            // The final state is written with a conditional update, so exactly one caller sees the change happen and only that
            // caller dispatches the outcome (and so only one "Refund completed" message ever goes out).
            $changed = Payment::query()->whereKey($payment->id)
                ->where(fn ($q) => $q->whereNull('refund_status')->orWhereNotIn('refund_status', ['completed', 'failed']))
                ->update(['refund_status' => $state] + ($state === 'completed' ? ['status' => PaymentStatus::Refunded->value, 'refunded_at' => now()] : []));
            $payment->refresh();

            if ($changed && $state === 'completed') {
                $this->bookings->settleGatewayRefund($payment->appointment()->firstOrFail(), true);
                PaymentOutcome::dispatch($payment, 'refunded');
            } elseif ($changed && $state === 'failed') {
                $this->bookings->settleGatewayRefund($payment->appointment()->firstOrFail(), false);
                PaymentOutcome::dispatch($payment, 'refund_failed');
            }

            return $payment;
        } finally {
            $lock->release();
        }
    }

    // --- reconcile -----------------------------------------------------------

    /**
     * Safety net behind the webhook: re-checks payments still pending (starting ~25 s after initiation, then tapering to
     * once a minute) and refunds still in flight. Returns counts for the scheduler log.
     *
     * @return array{checked: int, paid: int, failed: int, refunds_checked: int}
     */
    public function reconcile(): array
    {
        $paid = $failed = $checked = 0;

        Payment::query()->where('provider', 'phonepe')->where('status', PaymentStatus::Pending->value)
            ->where('created_at', '<=', now()->subSeconds(25))
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subSeconds(55)))
            ->orderBy('id')->limit(200)->get()
            ->each(function (Payment $p) use (&$paid, &$failed, &$checked) {
                $checked++;
                $after = $this->verify($p, 'scheduler');
                $paid += $after->status === PaymentStatus::Paid ? 1 : 0;
                $failed += $after->status === PaymentStatus::Failed ? 1 : 0;
            });

        $refunds = Payment::query()->where('provider', 'phonepe')->whereNotNull('refund_merchant_id')
            ->whereIn('refund_status', ['pending', 'confirmed', 'accepted'])->limit(200)->get();
        $refunds->each(fn (Payment $p) => $this->refreshRefund($p, 'scheduler'));

        if ($checked || $refunds->isNotEmpty()) {
            $this->log(null, 'reconcile', 'scheduler', true, null, "Checked {$checked} payment(s), {$refunds->count()} refund(s)");
        }

        return ['checked' => $checked, 'paid' => $paid, 'failed' => $failed, 'refunds_checked' => $refunds->count()];
    }

    // --- logging -------------------------------------------------------------

    /** @param array<string, mixed> $data */
    private function log(?Payment $payment, string $type, string $source, bool $ok, ?int $http, string $summary, array $data = []): void
    {
        try {
            PaymentEvent::create([
                'payment_id' => $payment?->id, 'type' => $type, 'source' => $source, 'ok' => $ok, 'http_status' => $http,
                'summary' => Str::limit($summary, 480, '…'), 'data' => $data ? $this->gateway->redact($data) : null,
            ]);
        } catch (\Throwable) {
            // Logging must never break a payment.
        }
    }
}
