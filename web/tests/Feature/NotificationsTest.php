<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\DeviceToken;
use App\Models\NotificationLog;
use App\Notifications\AppointmentNotification;
use App\Notifications\Channels\FcmChannel;
use App\Services\BookingService;
use App\Services\ReminderService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function book($patient, $doctor, $start): Appointment
    {
        return app(BookingService::class)->book($patient, $doctor, $start, ConsultationMode::Video);
    }

    public function test_booking_sends_database_and_mail_notifications_to_both_parties(): void
    {
        Notification::fake();
        $patient = $this->patient();
        $doctor = $this->doctor();

        $this->book($patient, $doctor, $this->slot(3, '10:00'));

        Notification::assertSentTo($patient, AppointmentNotification::class, fn ($n, $channels) => $n->kind === 'booked' && $channels === ['database', 'mail']);
        Notification::assertSentTo($doctor, AppointmentNotification::class, fn ($n) => $n->kind === 'booked');
    }

    public function test_cancellation_notifies_the_other_party_but_not_the_actor(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $patient->notifications()->delete();
        $doctor->notifications()->delete();

        app(BookingService::class)->cancel($a, $patient, 'Private medical reason');

        $this->assertSame(0, $patient->notifications()->count(), 'the person who cancelled is not notified');
        $this->assertSame(1, $doctor->notifications()->count());
        $this->assertSame('Appointment cancelled', $doctor->notifications()->first()->data['title']);
    }

    public function test_reschedule_notifies_the_doctor(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $doctor->notifications()->delete();

        app(BookingService::class)->reschedule($a, $patient, $this->slot(4, '11:00'));

        $this->assertSame('Appointment rescheduled', $doctor->notifications()->first()->data['title']);
    }

    public function test_push_and_in_app_text_name_the_parties_but_never_contain_reasons_notes_or_health_details(): void
    {
        $patient = $this->patient(['name' => 'Priya Sharma']);
        $doctor = $this->doctor();
        $a = app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video, 'I have severe depression and anxiety');
        app(BookingService::class)->cancel($a, $patient, 'Chemotherapy appointment clash');

        foreach ([$patient, $doctor] as $user) {
            $stored = json_encode($user->notifications()->get()->map->data);
            $this->assertStringNotContainsString('depression', $stored);
            $this->assertStringNotContainsString('Chemotherapy', $stored);
        }
        // The doctor's notifications name the patient (the product asks for it); the patient's name the doctor.
        $this->assertStringContainsString('Priya Sharma', json_encode($doctor->notifications()->get()->map->data));
        $this->assertStringContainsString($doctor->doctorProfile->displayName(), json_encode($patient->notifications()->get()->map->data));
        foreach ([$patient, $doctor] as $user) {
            $this->assertStringNotContainsString('depression', json_encode($user->notifications()->get()->map->data));
        }

        $n = new AppointmentNotification('cancelled', $a->fresh());
        $payload = json_encode($n->toFcm($doctor));
        $this->assertStringNotContainsString('Chemotherapy', $payload);
        $this->assertStringNotContainsString('depression', $payload);
    }

    public function test_notification_failures_never_break_the_booking(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        // Break the mail layer completely.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));

        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame(1, Appointment::count());
    }

    public function test_mail_channel_can_be_switched_off(): void
    {
        config(['doctorapp.mail_notifications_enabled' => false]);
        $patient = $this->patient();

        $channels = (new AppointmentNotification('booked', $this->book($patient, $this->doctor(), $this->slot(3, '10:00'))))->via($patient);

        $this->assertSame(['database'], $channels);
    }

    public function test_delivery_attempts_are_logged_per_channel(): void
    {
        $patient = $this->patient();
        $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));

        $logs = NotificationLog::where('user_id', $patient->id)->get();
        $this->assertEqualsCanonicalizing(['database', 'mail'], $logs->pluck('channel')->all());
        $this->assertSame(['sent'], $logs->pluck('status')->unique()->all());
        $this->assertSame('AppointmentNotification:booked', $logs->first()->notification);
    }

    // --- FCM ---------------------------------------------------------------------

    private function fcmCredentials(): string
    {
        // Windows PHP needs to be told where openssl.cnf lives to generate keys.
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($cnf)) {
            $options['config'] = $cnf;
        }

        $key = openssl_pkey_new($options);
        if ($key === false) {
            $this->markTestSkipped('OpenSSL cannot generate a test key in this environment.');
        }
        openssl_pkey_export($key, $pem, null, $options);
        $path = sys_get_temp_dir().'/fcm-test-'.uniqid().'.json';
        file_put_contents($path, json_encode(['client_email' => 'svc@proj.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token']));

        return $path;
    }

    public function test_fcm_is_used_only_when_enabled_and_the_user_has_a_device(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));
        $n = new AppointmentNotification('booked', $a);

        $this->assertNotContains(FcmChannel::class, $n->via($patient));

        config(['doctorapp.fcm.enabled' => true]);
        $this->assertNotContains(FcmChannel::class, $n->via($patient), 'no registered device');

        DeviceToken::create(['user_id' => $patient->id, 'token' => 'tok-1']);
        $this->assertContains(FcmChannel::class, $n->via($patient->fresh()));
    }

    public function test_fcm_sends_a_generic_message_with_a_signed_service_account_token(): void
    {
        config(['doctorapp.fcm.enabled' => true, 'doctorapp.fcm.project_id' => 'proj-1', 'doctorapp.fcm.credentials' => $this->fcmCredentials()]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.fake', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/proj-1/messages/1']),
        ]);

        $patient = $this->patient();
        DeviceToken::create(['user_id' => $patient->id, 'token' => 'device-token-1']);
        $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'oauth2.googleapis.com')) {
                return false;
            }
            [$h, $c, $s] = explode('.', $request['assertion']);
            $claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);

            return $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && $claims['iss'] === 'svc@proj.iam.gserviceaccount.com'
                && $claims['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
                && json_decode(base64_decode(strtr($h, '-_', '+/')), true)['alg'] === 'RS256'
                && $s !== '';
        });
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'fcm.googleapis.com/v1/projects/proj-1/messages:send')
                && $request->hasHeader('Authorization', 'Bearer ya29.fake')
                && $request['message']['token'] === 'device-token-1'
                && $request['message']['notification']['title'] === 'Appointment confirmed'
                // Names, date, IST time range and type are part of the push (the product asks for them); reasons and notes never are.
                && str_contains($request['message']['notification']['body'], 'IST')
                && str_contains($request['message']['notification']['body'], 'video consultation');
        });
        $this->assertDatabaseHas('notification_logs', ['user_id' => $patient->id, 'status' => 'sent']);
    }

    public function test_unregistered_device_tokens_are_deleted_and_failures_are_logged_not_thrown(): void
    {
        config(['doctorapp.fcm.enabled' => true, 'doctorapp.fcm.project_id' => 'proj-1', 'doctorapp.fcm.credentials' => $this->fcmCredentials()]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.fake']),
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['status' => 'NOT_FOUND']], 404)
                ->push(['error' => ['status' => 'INTERNAL']], 500),
        ]);

        $patient = $this->patient();
        DeviceToken::create(['user_id' => $patient->id, 'token' => 'dead-token']);
        DeviceToken::create(['user_id' => $patient->id, 'token' => 'flaky-token']);

        $a = $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));

        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame(['flaky-token'], DeviceToken::pluck('token')->all(), 'unregistered token removed, transient failure keeps it');
        $this->assertDatabaseHas('notification_logs', ['user_id' => $patient->id, 'channel' => 'fcm', 'status' => 'failed']);
    }

    // Reminders (30 min / 10 min / start, queue job, retries) are covered in RemindersTest.

    // --- scheduled housekeeping ------------------------------------------------------

    public function test_expire_command_releases_unpaid_reservations(): void
    {
        app(SettingsService::class)->update(['payments_enabled' => true]);
        $a = $this->book($this->patient(), $this->doctor(), $this->slot(3, '10:00'));
        CarbonImmutable::setTestNow(now()->addMinutes(20));

        $this->artisan('appointments:expire-pending')->expectsOutputToContain('Expired 1')->assertSuccessful();
        $this->assertSame(AppointmentStatus::Expired, $a->fresh()->status);
    }

    public function test_retention_prune_honours_the_configured_periods(): void
    {
        NotificationLog::create(['notification' => 'x', 'channel' => 'mail', 'status' => 'sent', 'created_at' => now()->subDays(100)]);
        NotificationLog::create(['notification' => 'y', 'channel' => 'mail', 'status' => 'sent', 'created_at' => now()->subDays(10)]);
        AuditLog::create(['action' => 'old', 'created_at' => now()->subDays(900)]);

        $this->artisan('retention:prune')->assertSuccessful(); // defaults: logs 90 days, audit forever

        $this->assertSame(['y'], NotificationLog::pluck('notification')->all());
        $this->assertSame(1, AuditLog::count(), 'audit log is kept indefinitely by default');

        app(SettingsService::class)->update(['retention_audit_logs_days' => 365]);
        $this->artisan('retention:prune')->assertSuccessful();
        $this->assertSame(0, AuditLog::count());
    }

    public function test_seeders_are_idempotent_and_never_overwrite_edited_templates(): void
    {
        $this->seed(PlatformSeeder::class);
        \App\Models\NotificationTemplate::where('key', 'booked')->update(['subject' => 'Edited by admin']);
        $this->seed(PlatformSeeder::class);

        $this->assertSame('Edited by admin', \App\Models\NotificationTemplate::where('key', 'booked')->value('subject'));
        $this->assertSame(11, \App\Models\NotificationTemplate::count());
        $this->assertSame(count(\App\Models\Permission::CATALOG) + count(\App\Models\Permission::LEGACY), \App\Models\Permission::count());
    }

    public function test_security_headers_are_present_and_private_pages_are_not_cacheable(): void
    {
        $this->get('/admin/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $res = $this->actingAs($this->admin())->get('/admin');
        $res->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
    }
}
