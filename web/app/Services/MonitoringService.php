<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\SystemError;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operational monitoring for the platform operator: an hourly chart of failures for the developer panel, and threshold
 * alerts (`monitor:alerts`, every 10 minutes) pushed to super admins. An alert fires once per hour while it stays true.
 * Thresholds come from config('doctorapp.alerts') so they can be tuned per deployment through the environment.
 */
class MonitoringService
{
    public function __construct(private readonly Notifier $notifier, private readonly SettingsService $settings) {}

    /**
     * Counts per hour for the last $hours hours, oldest first, labelled in the platform timezone.
     *
     * @return list<array{label: string, count: int}>
     */
    public function hourly(string $source, int $hours = 24): array
    {
        $tz = $this->settings->timezone();
        $end = CarbonImmutable::now($tz)->startOfHour();
        $start = $end->subHours($hours - 1);

        $times = match ($source) {
            'errors' => Schema::hasTable('system_errors') ? SystemError::where('created_at', '>=', $start->utc())->pluck('created_at') : collect(),
            'payments' => Schema::hasTable('payment_events') ? PaymentEvent::where('ok', false)->where('created_at', '>=', $start->utc())->pluck('created_at') : collect(),
            'notifications' => NotificationLog::where('status', 'failed')->where('created_at', '>=', $start->utc())->pluck('created_at'),
            default => collect(),
        };

        $buckets = [];
        for ($i = 0; $i < $hours; $i++) {
            $buckets[$start->addHours($i)->format('Y-m-d H')] = 0;
        }
        foreach ($times as $t) {
            $key = CarbonImmutable::instance($t)->setTimezone($tz)->format('Y-m-d H');
            if (isset($buckets[$key])) {
                $buckets[$key]++;
            }
        }

        $out = [];
        foreach ($buckets as $key => $count) {
            $out[] = ['label' => CarbonImmutable::createFromFormat('Y-m-d H', $key, $tz)->format('ga'), 'count' => $count];
        }

        return $out;
    }

    /**
     * Conditions that are wrong right now.
     *
     * @return list<array{key: string, title: string, message: string}>
     */
    public function problems(): array
    {
        $cfg = (array) config('doctorapp.alerts');
        $hourAgo = now()->subHour();
        $problems = [];

        $errors = Schema::hasTable('system_errors') ? SystemError::where('created_at', '>=', $hourAgo)->count() : 0;
        if ($errors >= (int) $cfg['errors_per_hour']) {
            $problems[] = ['key' => 'errors', 'title' => 'Server errors are rising', 'message' => "{$errors} server errors in the last hour (alert level {$cfg['errors_per_hour']}). Open Developer › Server errors."];
        }

        $paymentFailures = Schema::hasTable('payment_events') ? PaymentEvent::where('ok', false)->where('created_at', '>=', $hourAgo)->count() : 0;
        if ($paymentFailures >= (int) $cfg['payment_failures_per_hour']) {
            $problems[] = ['key' => 'payments', 'title' => 'Payment problems', 'message' => "{$paymentFailures} failed payment gateway calls in the last hour. Check the PhonePe credentials and status."];
        }

        $stuck = Schema::hasTable('payments') ? Payment::where('status', PaymentStatus::Pending->value)->where('created_at', '<', now()->subMinutes((int) $cfg['stuck_payment_minutes']))->count() : 0;
        if ($stuck > 0) {
            $problems[] = ['key' => 'stuck_payments', 'title' => 'Payments stuck pending', 'message' => "{$stuck} payment(s) have been pending for over {$cfg['stuck_payment_minutes']} minutes. Reconciliation may not be running."];
        }

        $pushFailures = NotificationLog::where('status', 'failed')->where('created_at', '>=', $hourAgo)->count();
        if ($pushFailures >= (int) $cfg['notification_failures_per_hour']) {
            $problems[] = ['key' => 'notifications', 'title' => 'Notifications are failing', 'message' => "{$pushFailures} notification deliveries failed in the last hour. Check Firebase and mail settings."];
        }

        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        if ($failedJobs >= (int) $cfg['failed_jobs']) {
            $problems[] = ['key' => 'failed_jobs', 'title' => 'Failed background jobs', 'message' => "{$failedJobs} background job(s) have failed. Open Developer › Failed jobs."];
        }

        $beat = Cache::get('scheduler:heartbeat');
        $stale = $beat ? CarbonImmutable::instance($beat)->lt(now()->subMinutes((int) $cfg['scheduler_stale_minutes'])) : app()->environment('production');
        if ($stale) {
            $problems[] = ['key' => 'scheduler', 'title' => 'Scheduler is not running', 'message' => 'The scheduler has not run recently. Reminders, payment reconciliation and expiry need `php artisan schedule:run` every minute.'];
        }

        return $problems;
    }

    /** Tell every active super admin about current problems (each at most once an hour). @return int notifications sent */
    public function alert(): int
    {
        $admins = User::query()->role(Role::Admin)->active()->where('is_super_admin', true)->get();
        $sent = 0;
        foreach ($this->problems() as $p) {
            $sent += $this->notifier->send($admins, 'monitoring_alert', $p['title'], $p['message'], ['route' => '/admin/developer'], 'monitor:'.$p['key'], 60);
        }

        return $sent;
    }
}
