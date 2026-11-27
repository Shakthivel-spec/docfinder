<?php

namespace Tests\Feature\Web;

use App\Models\NotificationLog;
use App\Models\PaymentEvent;
use App\Models\SystemError;
use App\Models\User;
use App\Services\MonitoringService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MonitoringAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    private MonitoringService $monitoring;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
        $this->super = $this->admin();
        $this->monitoring = app(MonitoringService::class);
        Cache::put('scheduler:heartbeat', now(), now()->addMinutes(10)); // a healthy scheduler unless a test says otherwise
        Cache::flush();
        Cache::put('scheduler:heartbeat', now(), now()->addMinutes(10));
    }

    private function error(int $minutesAgo, int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            SystemError::create(['reference' => strtoupper(substr(md5(uniqid('', true)), 0, 12)), 'exception_class' => 'RuntimeException', 'channel' => 'api', 'message' => 'boom', 'created_at' => now()->subMinutes($minutesAgo)]);
        }
    }

    private function keys(): array
    {
        return array_column($this->monitoring->problems(), 'key');
    }

    public function test_a_healthy_platform_raises_nothing(): void
    {
        $this->assertSame([], $this->keys());
        $this->assertSame(0, $this->monitoring->alert());
    }

    public function test_errors_over_the_threshold_alert_and_old_ones_do_not_count(): void
    {
        config(['doctorapp.alerts.errors_per_hour' => 5]);
        $this->error(120, 10); // two hours ago
        $this->error(10, 4);
        $this->assertSame([], $this->keys());

        $this->error(5, 1);
        $this->assertSame(['errors'], $this->keys());
    }

    public function test_payment_failures_failed_notifications_and_stuck_payments_alert(): void
    {
        config(['doctorapp.alerts.payment_failures_per_hour' => 2, 'doctorapp.alerts.notification_failures_per_hour' => 2]);
        foreach (range(1, 2) as $_) {
            PaymentEvent::create(['type' => 'status', 'source' => 'api', 'ok' => false, 'summary' => 'gateway down', 'created_at' => now()->subMinutes(5)]);
            NotificationLog::create(['notification' => 'x', 'channel' => 'fcm', 'status' => 'failed', 'error' => 'down', 'created_at' => now()->subMinutes(5)]);
        }
        PaymentEvent::create(['type' => 'status', 'source' => 'api', 'ok' => true, 'created_at' => now()]);

        $this->assertEqualsCanonicalizing(['payments', 'notifications'], $this->keys());
    }

    public function test_a_stopped_scheduler_alerts(): void
    {
        Cache::put('scheduler:heartbeat', now()->subMinutes(30), now()->addMinutes(10));

        $this->assertSame(['scheduler'], $this->keys());
    }

    public function test_alerts_reach_super_admins_only_and_once_an_hour(): void
    {
        config(['doctorapp.alerts.errors_per_hour' => 1]);
        $hospitalAdmin = $this->admin(false);
        $this->error(1, 3);

        $this->assertSame(1, $this->monitoring->alert());
        $this->assertSame(0, $this->monitoring->alert(), 'the same alert is not repeated within the hour');
        $this->assertTrue($this->super->notifications()->where('data->kind', 'monitoring_alert')->exists());
        $this->assertSame(0, $hospitalAdmin->notifications()->count());

        $this->artisan('monitor:alerts')->expectsOutputToContain('1 problem(s) found')->assertSuccessful();
    }

    public function test_hourly_series_buckets_errors_in_the_platform_timezone(): void
    {
        $this->error(10, 3);
        $this->error(60 * 5, 2);

        $series = $this->monitoring->hourly('errors');

        $this->assertCount(24, $series);
        $this->assertSame(5, array_sum(array_column($series, 'count')));
        $this->assertSame(3, $series[23]['count'] + $series[22]['count'], 'the three recent errors sit in the last two hourly bars');
        $this->assertSame(0, array_sum(array_column($this->monitoring->hourly('unknown'), 'count')));
    }

    public function test_the_developer_panel_shows_the_charts_and_active_alerts_to_the_super_admin_only(): void
    {
        config(['doctorapp.alerts.errors_per_hour' => 1]);
        $this->error(2, 2);

        $this->actingAs($this->super)->get('/admin/developer')->assertOk()
            ->assertSee('Server errors per hour')->assertSee('need attention')->assertSee('Server errors are rising');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->doctor())->get('/admin/developer')->assertForbidden();
    }
}
