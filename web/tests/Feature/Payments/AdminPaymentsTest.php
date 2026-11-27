<?php

namespace Tests\Feature\Payments;

use App\Enums\ConsultationMode;
use App\Enums\PaymentStatus;
use App\Models\AdminRole;
use App\Models\Hospital;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\User;
use App\Services\BookingService;
use App\Services\SettingsService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private Hospital $a;

    private Hospital $b;

    private User $adminA;

    private Payment $payA;

    private Payment $payB;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(PlatformSeeder::class);
        config(['doctorapp.phonepe.client_id' => 'cid', 'doctorapp.phonepe.client_secret' => 's', 'doctorapp.phonepe.client_version' => '1', 'doctorapp.phonepe.merchant_id' => 'm']);
        app(SettingsService::class)->update(['payments_enabled' => true]);

        $this->a = Hospital::create(['name' => 'Alpha', 'slug' => 'alpha', 'status' => 'active', 'subscription_status' => 'active']);
        $this->b = Hospital::create(['name' => 'Beta', 'slug' => 'beta', 'status' => 'active', 'subscription_status' => 'active']);
        $this->adminA = $this->admin(false);
        $this->adminA->forceFill(['hospital_id' => $this->a->id, 'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id')])->save();

        $this->payA = $this->paid($this->a, 'DA-ORDER-ALPHA');
        $this->payB = $this->paid($this->b, 'DA-ORDER-BETA');
    }

    private function paid(Hospital $h, string $order): Payment
    {
        $doctor = $this->doctor();
        $doctor->forceFill(['hospital_id' => $h->id])->save();
        $a = app(BookingService::class)->book($this->patient(), $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
        $a->forceFill(['payment_status' => PaymentStatus::Paid, 'status' => 'confirmed', 'expires_at' => null])->save();

        return Payment::create([
            'appointment_id' => $a->id, 'patient_id' => $a->patient_id, 'hospital_id' => $h->id, 'provider' => 'phonepe', 'channel' => 'app',
            'merchant_order_id' => $order, 'amount' => 500, 'currency' => 'INR', 'status' => PaymentStatus::Paid, 'verified_at' => now(),
        ]);
    }

    private function fakeRefund(string $state = 'PENDING'): void
    {
        Http::fake([
            '*/v1/oauth/token' => Http::response(['access_token' => 't', 'expires_at' => time() + 600]),
            '*/payments/v2/refund' => Http::response(['state' => 'PENDING']),
            '*/payments/v2/refund/*/status*' => Http::response(['state' => $state]),
            '*/checkout/v2/order/*/status*' => Http::response(['state' => 'COMPLETED', 'amount' => 50000]),
        ]);
    }

    public function test_a_hospital_admin_sees_only_their_hospitals_transactions(): void
    {
        $this->actingAs($this->adminA)->get('/admin/payments')->assertOk()
            ->assertSee('DA-ORDER-ALPHA')->assertDontSee('DA-ORDER-BETA')->assertSee('Online transactions (PhonePe)');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin())->get('/admin/payments')->assertSee('DA-ORDER-ALPHA')->assertSee('DA-ORDER-BETA');
    }

    public function test_refunding_a_paid_payment_calls_phonepe_and_marks_the_appointment_refund_pending(): void
    {
        $this->fakeRefund();

        $this->actingAs($this->adminA)->post("/admin/payments/{$this->payA->id}/refund", ['reason' => 'Doctor unavailable'])
            ->assertSessionHas('success');

        $p = $this->payA->fresh();
        $this->assertSame('pending', $p->refund_status);
        $this->assertSame(500, $p->refund_amount);
        $this->assertSame(PaymentStatus::RefundPending, $p->appointment->payment_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.refund_requested', 'actor_id' => $this->adminA->id]);
        $this->assertDatabaseHas('payment_events', ['payment_id' => $p->id, 'type' => 'refund', 'source' => 'admin']);
    }

    public function test_a_reason_is_required_and_a_second_refund_is_refused(): void
    {
        $this->fakeRefund();
        $this->actingAs($this->adminA);

        $this->post("/admin/payments/{$this->payA->id}/refund", [])->assertSessionHasErrors('reason');
        $this->post("/admin/payments/{$this->payA->id}/refund", ['reason' => 'x'])->assertSessionHas('success');
        $this->post("/admin/payments/{$this->payA->id}/refund", ['reason' => 'again'])->assertSessionHas('error'); // web: a flash message, not a raw 409
    }

    public function test_another_hospitals_payment_cannot_be_refunded_or_refreshed(): void
    {
        $this->fakeRefund();
        $this->actingAs($this->adminA);

        $this->post("/admin/payments/{$this->payB->id}/refund", ['reason' => 'x'])->assertNotFound();
        $this->post("/admin/payments/{$this->payB->id}/refresh")->assertNotFound();
        $this->assertNull($this->payB->fresh()->refund_status);
        Http::assertNothingSent();
    }

    public function test_an_admin_with_view_only_access_cannot_refund(): void
    {
        $viewer = $this->admin(false);
        $viewer->forceFill(['hospital_id' => $this->a->id])->save();
        $viewer->permissions()->sync(Permission::where('key', 'payments.view')->pluck('id'));
        $this->fakeRefund();

        $this->actingAs($viewer)->get('/admin/payments')->assertOk()->assertDontSee('Ask PhonePe for the latest status')->assertDontSee('Reason for the refund');
        $this->post("/admin/payments/{$this->payA->id}/refund", ['reason' => 'x'])->assertForbidden();
        $this->post("/admin/payments/{$this->payA->id}/refresh")->assertForbidden();
    }

    public function test_a_gateway_error_on_refund_is_a_friendly_message(): void
    {
        Http::fake([
            '*/v1/oauth/token' => Http::response(['access_token' => 't', 'expires_at' => time() + 600]),
            '*/payments/v2/refund' => Http::response(['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'boom internal'], 500),
        ]);

        $res = $this->actingAs($this->adminA)->post("/admin/payments/{$this->payA->id}/refund", ['reason' => 'x']);

        $res->assertSessionHas('error');
        $this->assertStringNotContainsString('boom', session('error'));
        $this->assertNull($this->payA->fresh()->refund_status);
    }

    public function test_refresh_completes_a_pending_refund(): void
    {
        $this->fakeRefund('PENDING');
        $this->actingAs($this->adminA)->post("/admin/payments/{$this->payA->id}/refund", ['reason' => 'x']);

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeRefund('COMPLETED');
        $this->post("/admin/payments/{$this->payA->id}/refresh")->assertSessionHas('success');

        $this->assertSame(PaymentStatus::Refunded, $this->payA->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded, $this->payA->fresh()->appointment->payment_status);
    }
}
