<?php

namespace Tests\Feature\Web;

use App\Models\Hospital;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SystemError;
use App\Services\SystemHealth;
use App\Support\Mask;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeveloperPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
    }

    public function test_only_the_super_admin_can_open_the_developer_panel(): void
    {
        $h = Hospital::create(['name' => 'H', 'slug' => 'h', 'status' => 'active', 'subscription_status' => 'active']);
        $ha = $this->admin(false);
        $ha->forceFill(['hospital_id' => $h->id])->save();

        foreach (['/admin/developer', '/admin/developer/logs/errors', '/admin/developer/logs/payments'] as $url) {
            $this->actingAs($ha)->get($url)->assertForbidden();
        }
        $this->post('/admin/developer/test/phonepe')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->doctor())->get('/admin/developer')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin())->get('/admin/developer')->assertOk()->assertSee('Developer control panel');
    }

    public function test_secrets_never_appear_on_the_page(): void
    {
        config([
            'doctorapp.video.agora.app_id' => 'd586432f8090463887a201f41ee0cb77',
            'doctorapp.video.agora.app_certificate' => 'CERT-SUPER-SECRET-VALUE',
            'doctorapp.phonepe.client_id' => 'CLIENTID-ABCDEFGH-12345',
            'doctorapp.phonepe.client_secret' => 'PHONEPE-SECRET-VALUE',
            'doctorapp.phonepe.client_version' => '1',
            'doctorapp.phonepe.merchant_id' => 'MERCHANT12345678',
            'doctorapp.phonepe.webhook_password' => 'WEBHOOK-PASS-VALUE',
            'doctorapp.phonepe.webhook_username' => 'hook-user',
        ]);

        $html = $this->actingAs($this->admin())->get('/admin/developer')->assertOk()->getContent();

        foreach (['d586432f8090463887a201f41ee0cb77', 'CERT-SUPER-SECRET-VALUE', 'CLIENTID-ABCDEFGH-12345', 'PHONEPE-SECRET-VALUE', 'MERCHANT12345678', 'WEBHOOK-PASS-VALUE'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "{$secret} must be masked");
        }
        $this->assertStringContainsString('d586••••••••', $html, 'a masked prefix identifies the key');
        $this->assertStringContainsString('set (hidden)', $html);
    }

    public function test_the_health_report_flags_pending_migrations_and_debug_in_production(): void
    {
        $health = app(SystemHealth::class);
        $this->assertSame([], $health->pendingMigrations());
        $db = collect($health->database())->keyBy('label');
        $this->assertSame('ok', $db['Migrations']['status']);
        $this->assertSame('ok', $db['Required tables']['status']);

        \Illuminate\Support\Facades\Schema::drop('consultation_notes');
        $db = collect($health->database())->keyBy('label');
        $this->assertSame('fail', $db['Required tables']['status']);
        $this->assertStringContainsString('consultation_notes', $db['Required tables']['detail']);

        $this->app['env'] = 'production';
        config(['app.debug' => true]);
        $this->assertSame('fail', collect($health->platform())->keyBy('label')['Debug mode']['status']);
    }

    public function test_the_scheduler_heartbeat_drives_its_status(): void
    {
        $health = app(SystemHealth::class);
        Cache::forget('scheduler:heartbeat');
        $this->assertSame('warn', $health->background()[0]['status']);

        Cache::put('scheduler:heartbeat', now(), 600);
        $this->assertSame('ok', $health->background()[0]['status']);

        $this->travel(10)->minutes();
        Cache::put('scheduler:heartbeat', now()->subMinutes(10), 600);
        $this->assertSame('warn', $health->background()[0]['status']);
    }

    public function test_the_error_log_shows_server_errors_with_filters_and_without_secrets(): void
    {
        SystemError::create(['reference' => 'ABCD1234', 'exception_class' => \RuntimeException::class, 'message' => 'Table x missing', 'location' => 'app/Foo.php:12', 'method' => 'GET', 'path' => '/api/v1/doctor/notes', 'status' => 500, 'channel' => 'api']);
        SystemError::create(['reference' => 'WEBWEB99', 'exception_class' => \LogicException::class, 'message' => 'boom', 'path' => '/admin/x', 'status' => 500, 'channel' => 'web']);
        $this->actingAs($this->admin());

        $this->get('/admin/developer/logs/errors')->assertOk()->assertSee('ABCD1234')->assertSee('WEBWEB99');
        $this->get('/admin/developer/logs/errors?status=api')->assertSee('ABCD1234')->assertDontSee('WEBWEB99');
        $this->get('/admin/developer/logs/errors?q=ABCD1234')->assertSee('ABCD1234')->assertDontSee('WEBWEB99');
        $this->get('/admin/developer/logs/errors?from=2030-01-01')->assertSee('Nothing here');
        $this->get('/admin/developer/logs/nonsense')->assertNotFound();
    }

    public function test_payment_and_webhook_logs_are_listed_separately(): void
    {
        $a = app(\App\Services\BookingService::class)->book($this->patient(), $this->doctor(), $this->slot(3, '10:00'), \App\Enums\ConsultationMode::Video);
        $p = Payment::create(['appointment_id' => $a->id, 'provider' => 'phonepe', 'merchant_order_id' => 'DA-ORDER-1', 'amount' => 500, 'currency' => 'INR', 'status' => 'pending']);
        PaymentEvent::create(['payment_id' => $p->id, 'type' => 'status', 'source' => 'api', 'ok' => false, 'http_status' => 500, 'summary' => 'PhonePe answered HTTP 500']);
        PaymentEvent::create(['type' => 'webhook', 'source' => 'webhook', 'ok' => true, 'summary' => 'Event checkout.order.completed']);
        $this->actingAs($this->admin());

        $this->get('/admin/developer/logs/payments')->assertSee('DA-ORDER-1')->assertSee('HTTP 500')->assertDontSee('checkout.order.completed');
        $this->get('/admin/developer/logs/payments?status=failed')->assertSee('DA-ORDER-1');
        $this->get('/admin/developer/logs/payments?status=ok')->assertDontSee('DA-ORDER-1');
        $this->get('/admin/developer/logs/webhooks')->assertSee('checkout.order.completed')->assertDontSee('DA-ORDER-1');
    }

    public function test_the_phonepe_connection_test_reports_pass_or_fail_without_leaking(): void
    {
        $this->actingAs($this->admin());

        // Not configured
        $this->post('/admin/developer/test/phonepe')->assertSessionHas('error');

        config(['doctorapp.phonepe.client_id' => 'cid', 'doctorapp.phonepe.client_secret' => 'the-secret', 'doctorapp.phonepe.client_version' => '1', 'doctorapp.phonepe.merchant_id' => 'm']);
        Http::fake(['*/v1/oauth/token' => Http::response(['access_token' => 'abc', 'expires_at' => time() + 600])]);
        $this->post('/admin/developer/test/phonepe')->assertSessionHas('success');

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*/v1/oauth/token' => Http::response(['code' => 'BAD'], 401)]);
        Cache::flush();
        $res = $this->post('/admin/developer/test/phonepe');
        $res->assertSessionHas('error');
        $this->assertStringNotContainsString('the-secret', session('error'));
    }

    public function test_the_agora_check_mints_a_token_locally(): void
    {
        $this->actingAs($this->admin());
        config(['doctorapp.video.agora.app_id' => 'app-id-123', 'doctorapp.video.agora.app_certificate' => 'cert-456']);

        $this->post('/admin/developer/test/agora')->assertSessionHas('success');

        config(['doctorapp.video.agora.app_certificate' => null]);
        $this->post('/admin/developer/test/agora')->assertSessionHas('error');
    }

    public function test_the_mask_helper(): void
    {
        $this->assertSame('not set', Mask::value(null));
        $this->assertSame('d586••••••••', Mask::value('d586432f8090463887a201f41ee0cb77'));
        $this->assertSame('•••••', Mask::value('abcde'));
        $this->assertSame('set (hidden)', Mask::secret('x'));
        $this->assertSame('not set', Mask::secret(''));
    }
}
