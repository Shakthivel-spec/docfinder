<?php

namespace Tests\Feature\Payments;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Enums\PaymentStatus;
use App\Events\PaymentOutcome;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\AppointmentNotification;
use App\Services\BookingService;
use App\Services\Payments\PaymentService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * PhonePe is faked at the HTTP layer, so these tests prove OUR rules (server-side verification, no double payment, late
 * money, webhook security) - not PhonePe's behaviour. A real sandbox run needs real credentials (see docs/INTEGRATIONS.md).
 */
class PhonePePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $patient;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'doctorapp.phonepe.env' => 'sandbox',
            'doctorapp.phonepe.client_id' => 'TEST_CLIENT',
            'doctorapp.phonepe.client_secret' => 'super-secret-value',
            'doctorapp.phonepe.client_version' => '1',
            'doctorapp.phonepe.merchant_id' => 'TESTMERCHANT',
            'doctorapp.phonepe.webhook_username' => 'hook-user',
            'doctorapp.phonepe.webhook_password' => 'hook-pass-1',
            'doctorapp.phonepe.web_redirect_url' => 'https://app.example.test/pay/return',
        ]);
        app(SettingsService::class)->update(['payments_enabled' => true, 'payment_hold_minutes' => 15]);

        $this->patient = $this->patient();
        $this->doctor = $this->doctor(['consultation_fee' => 500]);
    }

    /** @param array<string, mixed> $status response of the order-status call */
    private function fakeGateway(array $status = ['state' => 'PENDING'], array $order = []): void
    {
        Http::fake([
            '*/v1/oauth/token' => Http::response(['access_token' => 'tok-123', 'expires_at' => time() + 3600, 'token_type' => 'O-Bearer']),
            '*/checkout/v2/sdk/order' => Http::response($order + ['orderId' => 'OMO123', 'state' => 'PENDING', 'expireAt' => 1, 'token' => 'sdk-token-abc']),
            '*/checkout/v2/pay' => Http::response(['orderId' => 'OMO124', 'state' => 'PENDING', 'redirectUrl' => 'https://mercury.phonepe.test/pay/xyz']),
            '*/checkout/v2/order/*/status*' => Http::response($status),
            '*/payments/v2/refund' => Http::response(['refundId' => 'OMR1', 'state' => 'PENDING', 'amount' => 50000]),
            '*/payments/v2/refund/*/status*' => Http::response(['state' => 'PENDING']),
        ]);
    }

    private function book(?User $patient = null): Appointment
    {
        return app(BookingService::class)->book($patient ?? $this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
    }

    private function pay(Appointment $a, array $payload = []): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($this->patient);

        return $this->postJson("/api/v1/appointments/{$a->id}/payment", $payload);
    }

    private function completed(int $amountPaise = 50000): array
    {
        return ['state' => 'COMPLETED', 'amount' => $amountPaise, 'paymentDetails' => [['transactionId' => 'TXN1', 'state' => 'COMPLETED']]];
    }

    public function test_a_booking_with_a_fee_is_held_not_confirmed_and_nobody_is_told_it_is_booked(): void
    {
        Notification::fake();
        $a = $this->book();

        $this->assertSame(AppointmentStatus::PendingPayment, $a->status);
        $this->assertSame(PaymentStatus::Pending, $a->payment_status);
        $this->assertNotNull($a->expires_at);
        Notification::assertNothingSent();
    }

    public function test_initiate_creates_an_order_and_exposes_only_what_the_sdk_needs(): void
    {
        $this->fakeGateway();
        $a = $this->book();

        $res = $this->pay($a)->assertOk();

        $res->assertJsonPath('data.merchant_id', 'TESTMERCHANT')->assertJsonPath('data.order_id', 'OMO123')
            ->assertJsonPath('data.token', 'sdk-token-abc')->assertJsonPath('data.environment', 'SANDBOX')->assertJsonPath('data.amount', 500);
        $this->assertStringNotContainsString('super-secret-value', $res->getContent());
        $this->assertStringNotContainsString('hook-pass-1', $res->getContent());

        Http::assertSent(function (HttpRequest $r) {
            if (! str_ends_with($r->url(), '/checkout/v2/sdk/order')) {
                return false;
            }

            return $r->hasHeader('Authorization', 'O-Bearer tok-123')
                && $r['amount'] === 50000                       // paise
                && preg_match('/^DA-DA-[A-Z0-9]{8}-[A-Z0-9]{6}$/', $r['merchantOrderId']) === 1
                && $r['paymentFlow']['type'] === 'PG_CHECKOUT'
                && $r['expireAfter'] >= 300 && $r['expireAfter'] <= 3600;
        });
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/oauth/token') && $r['client_id'] === 'TEST_CLIENT' && $r['grant_type'] === 'client_credentials');

        $p = Payment::firstOrFail();
        $this->assertSame($a->id, $p->appointment_id);
        $this->assertSame($this->patient->id, $p->patient_id);
        $this->assertSame($a->hospital_id, $p->hospital_id);
        $this->assertSame(PaymentStatus::Pending, $p->status);
    }

    public function test_the_sdk_token_is_not_stored_in_plain_text(): void
    {
        $this->fakeGateway();
        $this->pay($this->book())->assertOk();

        $raw = \DB::table('payments')->value('meta');
        $this->assertStringNotContainsString('sdk-token-abc', (string) $raw);
    }

    public function test_tapping_pay_twice_reuses_the_same_order(): void
    {
        $this->fakeGateway();
        $a = $this->book();

        $first = $this->pay($a)->assertOk()->json('data.merchant_order_id');
        $second = $this->pay($a)->assertOk()->json('data.merchant_order_id');

        $this->assertSame($first, $second);
        $this->assertSame(1, Payment::count());
        Http::assertSentCount(1 + 1 + 1); // token, create order, one status check on the second tap
    }

    public function test_the_app_claiming_success_changes_nothing_until_phonepe_confirms(): void
    {
        $this->fakeGateway(['state' => 'PENDING']);
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));

        $res = $this->postJson("/api/v1/payments/{$p->id}/verify", ['status' => 'SUCCESS', 'paid' => true])->assertOk();

        $res->assertJsonPath('data.outcome', 'pending')->assertJsonPath('appointment.status.value', 'pending_payment');
        $this->assertSame(PaymentStatus::Pending, $p->fresh()->status);
        $this->assertSame(AppointmentStatus::PendingPayment, $a->fresh()->status);
    }

    public function test_a_verified_payment_confirms_the_appointment_and_notifies_both_sides_once(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        Notification::fake();
        Event::fake([PaymentOutcome::class]);

        $this->postJson("/api/v1/payments/{$p->id}/verify")->assertOk()
            ->assertJsonPath('data.outcome', 'success')->assertJsonPath('appointment.status.value', 'confirmed')
            ->assertJsonPath('appointment.payment_status.value', 'paid');
        $again = $this->postJson("/api/v1/payments/{$p->id}/verify")->assertOk();

        $p->refresh();
        $this->assertSame(PaymentStatus::Paid, $p->status);
        $this->assertSame('TXN1', $p->transaction_id);
        $this->assertNotNull($p->verified_at);
        $this->assertNull($a->fresh()->expires_at);
        $again->assertJsonPath('data.outcome', 'success');
        $this->assertSame(1, $a->events()->where('event_type', 'payment_received')->count(), 'confirmed exactly once');
        Notification::assertSentToTimes($this->patient, AppointmentNotification::class, 1);
        Notification::assertSentToTimes($this->doctor, AppointmentNotification::class, 1);
        Event::assertDispatchedTimes(PaymentOutcome::class, 1);
    }

    public function test_a_paid_appointment_cannot_be_paid_again(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $this->pay($a)->assertOk();

        $this->pay($a)->assertStatus(409)->assertJsonPath('error.code', 'already_paid');
        $this->assertSame(1, Payment::count(), 'no second order was opened');
    }

    public function test_a_failed_attempt_leaves_the_hold_and_allows_a_retry_with_a_new_order(): void
    {
        $this->fakeGateway(['state' => 'FAILED', 'paymentDetails' => [['errorCode' => 'PAYMENT_DECLINED']]]);
        $a = $this->book();
        $first = Payment::find($this->pay($a)->json('data.payment_id'));

        $this->postJson("/api/v1/payments/{$first->id}/verify")->assertOk()->assertJsonPath('data.outcome', 'failed');
        $this->assertSame(PaymentStatus::Failed, $first->fresh()->status);
        $this->assertSame('PAYMENT_DECLINED', $first->fresh()->failure_code);
        $this->assertSame(AppointmentStatus::PendingPayment, $a->fresh()->status, 'the slot is still held for a retry');
        $this->assertSame(PaymentStatus::Pending, $a->fresh()->payment_status);

        $second = $this->pay($a)->assertOk()->json('data.merchant_order_id');
        $this->assertNotSame($first->merchant_order_id, $second);
        $this->assertSame(2, Payment::count());
    }

    public function test_a_payment_with_the_wrong_amount_is_never_settled(): void
    {
        $this->fakeGateway($this->completed(100));
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));

        $this->postJson("/api/v1/payments/{$p->id}/verify")->assertOk()->assertJsonPath('data.outcome', 'pending');

        $this->assertSame(PaymentStatus::Pending, $p->fresh()->status);
        $this->assertSame('amount_mismatch', $p->fresh()->failure_code);
        $this->assertSame(AppointmentStatus::PendingPayment, $a->fresh()->status);
    }

    public function test_an_unreachable_gateway_is_not_a_failed_payment(): void
    {
        $this->fakeGateway();
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        Http::fake(['*' => fn () => throw new ConnectionException('timeout')]);
        Cache::flush();

        $this->postJson("/api/v1/payments/{$p->id}/verify")->assertOk()->assertJsonPath('data.outcome', 'pending');
        $this->assertSame(PaymentStatus::Pending, $p->fresh()->status);
        $this->assertDatabaseHas('payment_events', ['payment_id' => $p->id, 'type' => 'status', 'ok' => false]);
    }

    public function test_initiate_reports_unavailable_without_credentials_and_creates_nothing(): void
    {
        config(['doctorapp.phonepe.client_secret' => null]);
        $a = $this->book();

        $this->pay($a)->assertStatus(503)->assertJsonPath('error.code', 'payments_unavailable')
            ->assertJsonPath('message', 'Online payments are not available right now. Please try again later.');
        $this->assertSame(0, Payment::count());
    }

    public function test_a_gateway_error_gives_a_friendly_message_and_no_leak(): void
    {
        Http::fake([
            '*/v1/oauth/token' => Http::response(['access_token' => 'tok', 'expires_at' => time() + 3600]),
            '*/checkout/v2/sdk/order' => Http::response(['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'stack trace secret'], 500),
        ]);
        $a = $this->book();

        $res = $this->pay($a)->assertStatus(503);
        $this->assertStringNotContainsString('stack trace', $res->getContent());
        $this->assertStringNotContainsString('INTERNAL', $res->getContent());
        $this->assertSame(PaymentStatus::Failed, Payment::firstOrFail()->status);
    }

    public function test_another_patient_cannot_start_see_or_verify_my_payment(): void
    {
        $this->fakeGateway();
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));

        Sanctum::actingAs($this->patient());
        $this->postJson("/api/v1/appointments/{$a->id}/payment")->assertNotFound();
        $this->getJson("/api/v1/payments/{$p->id}")->assertNotFound();
        $this->postJson("/api/v1/payments/{$p->id}/verify")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/payments')->json('data'));
    }

    public function test_transaction_history_lists_my_payments(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        $this->postJson("/api/v1/payments/{$p->id}/verify");

        $row = $this->getJson('/api/v1/payments')->assertOk()->json('data.0');
        $this->assertSame('success', $row['outcome']);
        $this->assertSame($a->reference, $row['appointment_reference']);
    }

    // --- webhook ---------------------------------------------------------------

    private function hook(array $body, ?string $auth = 'valid'): \Illuminate\Testing\TestResponse
    {
        $header = $auth === 'valid' ? hash('sha256', 'hook-user:hook-pass-1') : $auth;

        return $this->postJson('/api/v1/webhooks/phonepe', $body, $header ? ['Authorization' => $header] : []);
    }

    public function test_the_webhook_rejects_missing_or_wrong_credentials(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        $body = ['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => $p->merchant_order_id, 'state' => 'COMPLETED']];

        $this->hook($body, null)->assertStatus(401);
        $this->hook($body, 'nonsense')->assertStatus(401);
        $this->hook($body, hash('sha256', 'hook-user:wrong'))->assertStatus(401);
        $this->assertSame(PaymentStatus::Pending, $p->fresh()->status);

        config(['doctorapp.phonepe.webhook_password' => null]);
        $this->hook($body)->assertStatus(401); // not configured => nobody is authorised
    }

    public function test_the_webhook_ip_allow_list_blocks_other_callers_even_with_valid_credentials(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        $body = ['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => $p->merchant_order_id, 'state' => 'COMPLETED']];

        // The test client calls from 127.0.0.1.
        config(['doctorapp.phonepe.webhook_ips' => ['203.0.113.0/24', '198.51.100.7']]);
        $this->hook($body)->assertStatus(403);
        $this->assertSame(PaymentStatus::Pending, $p->fresh()->status);

        config(['doctorapp.phonepe.webhook_ips' => ['10.0.0.0/8', '127.0.0.1']]);
        $this->hook($body)->assertOk();
        $this->assertSame(PaymentStatus::Paid, $p->fresh()->status);

        // An address on the list still needs the credentials.
        $this->hook($body, 'nonsense')->assertStatus(401);
    }

    public function test_a_valid_webhook_triggers_a_server_side_check_and_settles(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));

        $this->hook(['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => $p->merchant_order_id, 'state' => 'COMPLETED']])->assertOk();
        $this->assertSame(PaymentStatus::Paid, $p->fresh()->status);
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);

        // The same webhook delivered again is harmless.
        $this->hook(['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => $p->merchant_order_id, 'state' => 'COMPLETED']])->assertOk();
        $this->assertSame(1, $a->events()->where('event_type', 'payment_received')->count());
        $this->assertDatabaseHas('payment_events', ['type' => 'webhook', 'source' => 'webhook']);
    }

    public function test_a_webhook_body_cannot_mark_a_payment_paid_when_phonepe_says_otherwise(): void
    {
        $this->fakeGateway(['state' => 'FAILED']);
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));

        $this->hook(['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => $p->merchant_order_id, 'state' => 'COMPLETED']])->assertOk();

        $this->assertSame(PaymentStatus::Failed, $p->fresh()->status);
        $this->assertNotSame(AppointmentStatus::Confirmed, $a->fresh()->status);
    }

    public function test_a_webhook_for_an_unknown_order_is_acknowledged_and_ignored(): void
    {
        $this->fakeGateway($this->completed());
        $this->hook(['event' => 'checkout.order.completed', 'payload' => ['merchantOrderId' => 'DA-NOPE', 'state' => 'COMPLETED']])->assertOk();
        $this->assertSame(0, Payment::count());
    }

    // --- late money, refunds, reconcile ---------------------------------------

    public function test_money_that_arrives_after_the_hold_expired_is_refunded_not_resurrected(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        // The patient never came back; the scheduler released the slot.
        $this->travel(2)->hours();
        $a->refresh();
        $a->forceFill(['expires_at' => now()->subMinute()])->save();
        app(BookingService::class)->expirePending();
        $this->assertSame(AppointmentStatus::Expired, $a->fresh()->status);

        app(PaymentService::class)->verify($p->fresh(), 'scheduler');

        $this->assertSame(AppointmentStatus::Expired, $a->fresh()->status, 'the slot is not taken back');
        $this->assertSame(PaymentStatus::Paid, $p->fresh()->status);
        $this->assertSame(PaymentStatus::RefundPending, $a->fresh()->payment_status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments/v2/refund') && $r['amount'] === 50000);
        $this->assertNotNull($p->fresh()->refund_merchant_id);
    }

    public function test_an_admin_refund_runs_through_pending_to_completed(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        $this->postJson("/api/v1/payments/{$p->id}/verify");
        $admin = $this->admin();
        $service = app(PaymentService::class);

        $p = $service->refund($p->fresh(), null, 'Doctor unavailable', $admin);
        $this->assertSame('pending', $p->refund_status);
        $this->assertSame(PaymentStatus::RefundPending, $a->fresh()->payment_status);
        $this->assertSame(500, $p->refund_amount);

        // A second refund while one is in flight is refused.
        try {
            $service->refund($p->fresh(), null, 'again', $admin);
            $this->fail('expected a refusal');
        } catch (\App\Exceptions\BookingRuleException $e) {
            $this->assertSame('refund_exists', $e->errorCode);
        }

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*/payments/v2/refund/*/status*' => Http::response(['state' => 'COMPLETED']), '*/v1/oauth/token' => Http::response(['access_token' => 't', 'expires_at' => time() + 100])]);
        $p = $service->refreshRefund($p->fresh());

        $this->assertSame('completed', $p->refund_status);
        $this->assertSame(PaymentStatus::Refunded, $p->status);
        $this->assertNotNull($p->refunded_at);
        $this->assertSame(PaymentStatus::Refunded, $a->fresh()->payment_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.refund_requested']);
    }

    public function test_only_a_paid_online_payment_can_be_refunded(): void
    {
        $this->fakeGateway();
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));

        $this->expectException(\App\Exceptions\BookingRuleException::class);
        app(PaymentService::class)->refund($p, null, 'x', $this->admin());
    }

    public function test_reconcile_settles_a_payment_whose_webhook_never_arrived(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));

        $this->assertSame(0, app(PaymentService::class)->reconcile()['checked'], 'too soon to check');
        $this->travel(40)->seconds();
        $result = app(PaymentService::class)->reconcile();

        $this->assertSame(1, $result['paid']);
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);
    }

    public function test_the_expiry_command_confirms_a_payment_made_just_before_the_hold_lapsed(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $this->pay($a)->assertOk();
        $a->refresh()->forceFill(['expires_at' => now()->subSeconds(5)])->save();
        $this->travel(60)->seconds();

        $this->artisan('appointments:expire-pending')->assertSuccessful();

        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);
    }

    public function test_web_checkout_returns_a_redirect_url_and_never_trusts_the_return(): void
    {
        $this->fakeGateway(['state' => 'PENDING']);
        $a = $this->book();

        $res = $this->pay($a, ['channel' => 'web'])->assertOk();
        $res->assertJsonPath('data.redirect_url', 'https://mercury.phonepe.test/pay/xyz')->assertJsonMissingPath('data.token');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/v2/pay')
            && str_starts_with($r['paymentFlow']['merchantUrls']['redirectUrl'], 'https://app.example.test/pay/return?ref='));

        $this->assertSame(AppointmentStatus::PendingPayment, $a->fresh()->status);
    }

    public function test_production_uses_the_production_hosts(): void
    {
        config(['doctorapp.phonepe.env' => 'production']);
        Http::fake(['*' => Http::response(['access_token' => 't', 'orderId' => 'O', 'token' => 'k', 'state' => 'PENDING'])]);
        $this->pay($this->book())->assertOk()->assertJsonPath('data.environment', 'PRODUCTION');

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.phonepe.com/apis/identity-manager/v1/oauth/token'));
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.phonepe.com/apis/pg/checkout/v2/sdk/order'));
    }

    public function test_when_payments_are_off_bookings_confirm_immediately_as_before(): void
    {
        app(SettingsService::class)->update(['payments_enabled' => false]);
        Notification::fake();

        $a = $this->book();

        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        Notification::assertSentToTimes($this->patient, AppointmentNotification::class, 1);
    }
    // --- the refund message goes out once (client round 22 Nov) ---------------------------------------------------

    private function refundNotifications(): int
    {
        return $this->patient->notifications()->get()->filter(fn ($n) => ($n->data['kind'] ?? null) === 'payment_refunded')->count();
    }

    public function test_the_refund_completed_message_is_sent_once_however_often_it_is_re_checked(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        $this->postJson("/api/v1/payments/{$p->id}/verify");
        $service = app(PaymentService::class);
        $service->refund($p->fresh(), null, 'Doctor unavailable', $this->admin());

        // Two workers hold the SAME old copy of the row (the scheduler and the webhook arriving together).
        $staleA = $p->fresh();
        $staleB = $p->fresh();

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*/payments/v2/refund/*/status*' => Http::response(['state' => 'COMPLETED']), '*/v1/oauth/token' => Http::response(['access_token' => 't', 'expires_at' => time() + 100])]);
        $service->refreshRefund($staleA, 'webhook');
        $service->refreshRefund($staleB, 'scheduler');
        $this->assertSame(1, $this->refundNotifications(), 'the stale copy must not announce the refund again');

        // Ten minutes later the Notifier's short de-duplication has expired: everything that re-checks must still stay quiet.
        $this->travel(11)->minutes();
        $service->refreshRefund($p->fresh(), 'admin');
        $service->reconcile();
        $service->handleWebhook(['event' => 'pg.refund.completed', 'payload' => ['merchantRefundId' => $p->fresh()->refund_merchant_id, 'state' => 'COMPLETED']]);
        $this->assertSame(1, $this->refundNotifications());
    }

    public function test_even_if_the_outcome_is_announced_again_after_the_cache_window_the_patient_still_gets_it_once(): void
    {
        $this->fakeGateway($this->completed());
        $a = $this->book();
        $p = Payment::find($this->pay($a)->json('data.payment_id'));
        $this->postJson("/api/v1/payments/{$p->id}/verify");
        $service = app(PaymentService::class);
        $service->refund($p->fresh(), null, 'x', $this->admin());
        $p = $p->fresh();

        PaymentOutcome::dispatch($p, 'refunded');
        Cache::flush(); // the de-duplication window gone (a cache clear, a deploy, or simply 10 minutes)
        $this->travel(30)->minutes();
        PaymentOutcome::dispatch($p, 'refunded');

        $this->assertSame(1, $this->refundNotifications());
    }
}
