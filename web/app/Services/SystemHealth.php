<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Services\Payments\PhonePeClient;
use App\Services\Video\VideoService;
use App\Support\Mask;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Everything the developer panel shows about the platform's health and integrations. Read-only and secret-free: a
 * credential appears only as "set" or a masked prefix, never in full.
 */
class SystemHealth
{
    public const STATUS_OK = 'ok';

    public const STATUS_WARN = 'warn';

    public const STATUS_FAIL = 'fail';

    public const STATUS_OFF = 'off';

    /** Tables the apps cannot work without. A missing one is exactly what made Reports return HTTP 500. */
    private const REQUIRED_TABLES = ['users', 'appointments', 'payments', 'consultation_notes', 'hospitals', 'conversations', 'notifications', 'system_errors'];

    public function __construct(
        private readonly PhonePeClient $phonePe,
        private readonly VideoService $video,
        private readonly SettingsService $settings,
    ) {}

    /** @return array{label: string, status: string, detail: string} */
    private function row(string $label, string $status, string $detail): array
    {
        return compact('label', 'status', 'detail');
    }

    /** @return array<string, list<array{label: string, status: string, detail: string}>> */
    public function report(): array
    {
        return [
            'Platform' => $this->platform(),
            'Database & schema' => $this->database(),
            'Background work' => $this->background(),
            'Integrations' => $this->integrations(),
        ];
    }

    /** Worst status across a report (drives the header badge). */
    public function overall(array $report): string
    {
        $all = collect($report)->flatten(1)->pluck('status');

        return $all->contains(self::STATUS_FAIL) ? self::STATUS_FAIL : ($all->contains(self::STATUS_WARN) ? self::STATUS_WARN : self::STATUS_OK);
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function platform(): array
    {
        $production = app()->environment('production');
        $https = str_starts_with((string) config('app.url'), 'https://');

        return [
            $this->row('Application version', self::STATUS_OK, config('doctorapp.release.version').(config('doctorapp.release.commit') ? ' ('.substr((string) config('doctorapp.release.commit'), 0, 8).')' : '')),
            $this->row('Environment', self::STATUS_OK, app()->environment().' · PHP '.PHP_VERSION.' · Laravel '.app()->version()),
            $this->row('Debug mode', $production && config('app.debug') ? self::STATUS_FAIL : self::STATUS_OK,
                config('app.debug') ? ($production ? 'ON in production: exceptions can leak details. Set APP_DEBUG=false.' : 'on (development)') : 'off'),
            $this->row('Public URL', $production && ! $https ? self::STATUS_WARN : self::STATUS_OK, (string) config('app.url').($production && ! $https ? ' (not HTTPS)' : '')),
            $this->row('Timezone', self::STATUS_OK, $this->settings->timezone()),
        ];
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function database(): array
    {
        $rows = [];
        try {
            $t = microtime(true);
            DB::select('select 1');
            $rows[] = $this->row('Database connection', self::STATUS_OK, config('database.default').' · '.round((microtime(true) - $t) * 1000, 1).' ms');
        } catch (Throwable) {
            return [$this->row('Database connection', self::STATUS_FAIL, 'Cannot connect to the database.')];
        }

        $pending = $this->pendingMigrations();
        $rows[] = $this->row('Migrations', $pending === [] ? self::STATUS_OK : self::STATUS_FAIL,
            $pending === [] ? 'All migrations have run.' : count($pending).' pending: '.implode(', ', array_slice($pending, 0, 4)).(count($pending) > 4 ? '…' : '').'. Run: php artisan migrate --force');

        $missing = array_values(array_filter(self::REQUIRED_TABLES, fn ($t) => ! Schema::hasTable($t)));
        $rows[] = $this->row('Required tables', $missing === [] ? self::STATUS_OK : self::STATUS_FAIL,
            $missing === [] ? 'All present.' : 'Missing: '.implode(', ', $missing).'. Screens that use them return errors until you migrate.');

        return $rows;
    }

    /** @return list<string> migration names that exist as files but have not run */
    public function pendingMigrations(): array
    {
        try {
            $migrator = app('migrator');
            $files = $migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')]));
            $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];

            return array_values(array_diff(array_keys($files), $ran));
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function background(): array
    {
        $rows = [];

        $beat = Cache::get('scheduler:heartbeat');
        $rows[] = $this->row('Scheduler', $beat && \Carbon\CarbonImmutable::instance($beat)->gt(now()->subMinutes(3)) ? self::STATUS_OK : self::STATUS_WARN,
            $beat ? 'Last ran '.now()->diffForHumans($beat, true).' ago.' : 'No run seen yet. Reminders, payment reconciliation and overdue-consultation alerts need `php artisan schedule:run` every minute.');

        $connection = config('queue.default');
        $detail = "driver: {$connection}";
        $status = self::STATUS_OK;
        if ($connection === 'database' && Schema::hasTable('jobs')) {
            $waiting = DB::table('jobs')->count();
            $detail .= " · {$waiting} waiting";
            if ($waiting > 100) {
                $status = self::STATUS_WARN;
            }
        } elseif ($connection === 'sync') {
            $detail .= ' (jobs run inline; fine for small installs)';
        }
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $rows[] = $this->row('Queue', $failed > 0 ? self::STATUS_WARN : $status, $detail.($failed ? " · {$failed} failed job(s)" : ''));

        try {
            Cache::put('health:probe', 1, 10);
            $rows[] = $this->row('Cache', Cache::get('health:probe') === 1 ? self::STATUS_OK : self::STATUS_WARN, config('cache.default'));
        } catch (Throwable) {
            $rows[] = $this->row('Cache', self::STATUS_FAIL, 'The cache store is not working.');
        }

        $rows[] = $this->row('Storage', is_writable(storage_path()) ? self::STATUS_OK : self::STATUS_FAIL, is_writable(storage_path()) ? 'storage/ is writable.' : 'storage/ is not writable.');
        $rows[] = $this->row('Mail', config('mail.default') === 'log' || config('mail.default') === 'array' ? self::STATUS_WARN : self::STATUS_OK,
            config('mail.default') === 'log' ? 'Emails are written to the log, not delivered (MAIL_MAILER=log).' : (string) config('mail.default'));

        return $rows;
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function integrations(): array
    {
        return array_merge($this->agora(), $this->phonePe(), $this->firebase(), $this->chat(), $this->socialSignIn());
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function agora(): array
    {
        $id = (string) config('doctorapp.video.agora.app_id');
        $cert = (string) config('doctorapp.video.agora.app_certificate');

        return [
            $this->row('Agora video: App ID', $id !== '' ? self::STATUS_OK : self::STATUS_FAIL, Mask::value($id)),
            $this->row('Agora video: App Certificate', $cert !== '' ? self::STATUS_OK : self::STATUS_FAIL, Mask::secret($cert).($cert === '' ? ' (without it no join tokens can be issued)' : '')),
            $this->row('Agora video: provider', $this->video->isConfigured() ? self::STATUS_OK : self::STATUS_FAIL, $this->video->isConfigured() ? 'Configured: tokens are issued server-side.' : 'Pending configuration: the app shows "pending configuration".'),
        ];
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function phonePe(): array
    {
        $c = config('doctorapp.phonepe');
        $missing = collect(['client_id' => 'Client ID', 'client_secret' => 'Client secret', 'client_version' => 'Client version', 'merchant_id' => 'Merchant ID'])
            ->reject(fn ($label, $key) => filled($c[$key] ?? null))->values()->all();
        $production = ($c['env'] ?? 'sandbox') === 'production';

        return [
            $this->row('PhonePe: credentials', $missing === [] ? self::STATUS_OK : self::STATUS_FAIL,
                $missing === [] ? 'Client ID '.Mask::value($c['client_id']).' · Merchant '.Mask::value($c['merchant_id']).' · secret '.Mask::secret($c['client_secret']) : 'Missing: '.implode(', ', $missing)),
            $this->row('PhonePe: environment', $production ? self::STATUS_OK : self::STATUS_WARN, $production ? 'production (real money)' : 'sandbox (test payments only)'),
            $this->row('PhonePe: webhook', filled($c['webhook_username'] ?? null) && filled($c['webhook_password'] ?? null) ? self::STATUS_OK : self::STATUS_WARN,
                (filled($c['webhook_username'] ?? null) && filled($c['webhook_password'] ?? null) ? 'Credentials set. ' : 'Webhook username/password not set: webhooks are rejected, so only the scheduler confirms payments. ').'Register: '.rtrim((string) config('app.url'), '/').'/api/v1/webhooks/phonepe'),
            $this->row('PhonePe: payments enabled', $this->settings->paymentsEnabled() ? self::STATUS_OK : self::STATUS_OFF, $this->settings->paymentsEnabled() ? 'Bookings with a fee require payment.' : 'Off (Settings): appointments confirm without payment.'),
        ];
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function firebase(): array
    {
        $enabled = (bool) config('doctorapp.fcm.enabled');
        $path = (string) config('doctorapp.fcm.credentials');
        $project = (string) config('doctorapp.fcm.project_id');
        $file = $path !== '' && is_readable($path);
        $email = null;
        if ($file) {
            $json = json_decode((string) file_get_contents($path), true);
            $email = is_array($json) ? ($json['client_email'] ?? null) : null;
        }

        return [
            $this->row('Firebase push (FCM): enabled', $enabled ? self::STATUS_OK : self::STATUS_OFF, $enabled ? 'FCM_ENABLED=true' : 'Off (FCM_ENABLED=false): no push notifications are sent.'),
            $this->row('Firebase push (FCM): project', $project !== '' ? self::STATUS_OK : ($enabled ? self::STATUS_FAIL : self::STATUS_OFF), $project !== '' ? $project : 'FCM_PROJECT_ID not set'),
            $this->row('Firebase push (FCM): service account', $file && $email ? self::STATUS_OK : ($enabled ? self::STATUS_FAIL : self::STATUS_OFF),
                $file ? ($email ? 'File readable · '.Mask::value($email, 6) : 'File is not a valid service-account JSON.') : 'FCM_CREDENTIALS does not point to a readable file.'),
            $this->row('Firebase push (FCM): devices', self::STATUS_OK, \App\Models\DeviceToken::count().' registered device token(s)'),
        ];
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function socialSignIn(): array
    {
        $rows = [];
        foreach (['google' => 'Google', 'microsoft' => 'Microsoft'] as $key => $label) {
            $ok = filled(config("services.{$key}.client_id")) && filled(config("services.{$key}.client_secret"));
            if ($key === 'microsoft' && $ok && in_array((string) config('services.microsoft.tenant'), ['common', 'organizations'], true)) {
                $rows[] = $this->row('Sign-in with Microsoft', self::STATUS_FAIL, 'MICROSOFT_TENANT must be your tenant id or "consumers": "common" is refused (anyone could sign in as any address).');

                continue;
            }
            $detail = $ok
                ? 'Client id '.Mask::value((string) config("services.{$key}.client_id"), 6).' · callback '.url("/auth/{$key}/callback")
                : strtoupper($key).'_CLIENT_ID / _CLIENT_SECRET not set: the button shows a "not available" message.';
            $rows[] = $this->row("Sign-in with {$label}", $ok ? self::STATUS_OK : self::STATUS_OFF, $detail);
        }

        return $rows;
    }

    /** @return list<array{label: string, status: string, detail: string}> */
    public function chat(): array
    {
        return [
            $this->row('Chat', self::STATUS_OK, 'Database-backed, delivered by app polling plus push nudges. '.ChatMessage::count().' message(s) stored. (Laravel Reverb is the upgrade path for instant delivery.)'),
        ];
    }
}
