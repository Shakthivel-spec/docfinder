<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Jobs\SendAppointmentReminder;
use App\Models\Appointment;
use App\Models\DeviceToken;
use App\Models\DoctorAvailability;
use App\Notifications\AppointmentNotification;
use App\Services\BookingService;
use App\Services\ReminderService;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The automatic reminders: 30 minutes before, 10 minutes before and at the start time (a Join Consultation
 * notification), all measured from the booked instant in IST. Delivered by the scheduler + queue, never by the app.
 */
class RemindersTest extends TestCase
{
    use RefreshDatabase;

    private function book($patient, $doctor, $start): Appointment
    {
        return app(BookingService::class)->book($patient, $doctor, $start, ConsultationMode::Video);
    }

    private function at(CarbonImmutable $when): void
    {
        CarbonImmutable::setTestNow($when);
    }

    /** @return list<string> kinds delivered to the user, oldest first */
    private function kindsFor($user): array
    {
        return $user->notifications()->reorder('created_at')->get()->pluck('data.kind')->all();
    }

    public function test_30_minute_10_minute_and_start_reminders_each_arrive_once_at_the_right_time(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $start = $this->slot(10, '10:00');
        $a = $this->book($patient, $doctor, $start);
        $patient->notifications()->delete();
        $doctor->notifications()->delete();
        $reminders = app(ReminderService::class);

        $this->at($start->subMinutes(31));
        $this->assertSame(['reminder_30m' => 0, 'reminder_10m' => 0, 'reminder_start' => 0], $reminders->sendDue(), 'nothing is due 31 minutes out');

        $this->at($start->subMinutes(30));
        $this->assertSame(1, $reminders->sendDue()['reminder_30m']);
        $this->assertSame(0, $reminders->sendDue()['reminder_30m'], 'a second run in the same minute sends nothing');

        $this->at($start->subMinutes(20));
        $this->assertSame(['reminder_30m' => 0, 'reminder_10m' => 0, 'reminder_start' => 0], $reminders->sendDue());

        $this->at($start->subMinutes(10));
        $this->assertSame(1, $reminders->sendDue()['reminder_10m']);
        $this->assertSame(0, $reminders->sendDue()['reminder_10m']);

        $this->at($start->subMinutes(5));
        $this->assertSame(['reminder_30m' => 0, 'reminder_10m' => 0, 'reminder_start' => 0], $reminders->sendDue());

        $this->at($start);
        $this->assertSame(1, $reminders->sendDue()['reminder_start']);
        $this->assertSame(0, $reminders->sendDue()['reminder_start']);

        $this->at($start->addMinutes(2));
        $this->assertSame(['reminder_30m' => 0, 'reminder_10m' => 0, 'reminder_start' => 0], $reminders->sendDue(), 'never repeated');

        $expected = ['reminder_30m', 'reminder_10m', 'reminder_start'];
        $this->assertSame($expected, $this->kindsFor($patient));
        $this->assertSame($expected, $this->kindsFor($doctor), 'the doctor is reminded too');

        $a = $a->fresh();
        $this->assertNotNull($a->reminder_30m_sent_at);
        $this->assertNotNull($a->reminder_10m_sent_at);
        $this->assertNotNull($a->reminder_start_sent_at);
    }

    public function test_reminder_text_names_the_other_party_the_ist_time_range_and_the_consultation_type(): void
    {
        // The reference appointment: 14 Nov 2026, 10:00 PM - 10:30 PM IST, video, 30 minutes.
        $patient = $this->patient(['name' => 'Priya Sharma']);
        $doctor = $this->doctor(['display_name' => null], withHours: false);
        $doctor->forceFill(['name' => 'Asha Rao'])->save();
        DoctorAvailability::create(['doctor_id' => $doctor->id, 'weekday' => 6, 'start_time' => '08:00', 'end_time' => '23:00', 'type' => 'work']);
        $start = $this->slot(12, '22:00');
        $this->assertSame('2026-11-14 16:30:00', $start->format('Y-m-d H:i:s'), '10:00 PM IST is 16:30 UTC');

        $a = $this->book($patient, $doctor, $start);
        $this->assertSame('2026-11-14 22:30', $a->endsAtLocal()->format('Y-m-d H:i'), '30-minute session');
        $patient->notifications()->delete();
        $doctor->notifications()->delete();

        $this->at($start->subMinutes(30));
        app(ReminderService::class)->sendDue();

        $forPatient = $patient->notifications()->first()->data;
        $this->assertSame('Appointment in 30 minutes', $forPatient['title']);
        $this->assertStringContainsString('video consultation', $forPatient['body']);
        $this->assertStringContainsString($doctor->doctorProfile->displayName(), $forPatient['body']);
        $this->assertStringContainsString('10:00 PM IST', $forPatient['body'], 'IST, whatever the patient\'s device timezone is');

        $forDoctor = $doctor->notifications()->first()->data;
        $this->assertStringContainsString('Priya Sharma', $forDoctor['body']);
        $this->assertStringContainsString('10:00 PM IST', $forDoctor['body']);

        // The room opens 10 minutes before (21:50) and closes 30 minutes after the booked end (23:00): the same times everywhere.
        $window = app(VideoService::class)->joinWindow($a);
        $this->assertSame('21:50', $window['opens_at']->setTimezone('Asia/Kolkata')->format('H:i'));
        $this->assertSame('23:00', $window['closes_at']->setTimezone('Asia/Kolkata')->format('H:i'));
    }

    public function test_the_start_reminder_is_the_join_consultation_notification_and_opens_the_room(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $start = $this->slot(10, '10:00');
        $a = $this->book($patient, $doctor, $start);
        $patient->notifications()->delete();
        $doctor->notifications()->delete();

        $this->at($start);
        app(ReminderService::class)->sendDue();

        foreach ([$patient, $doctor] as $user) {
            $n = $user->notifications()->first()->data;
            $this->assertSame('reminder_start', $n['kind']);
            $this->assertSame('Join your consultation now', $n['title']);
            $this->assertSame("/room/{$a->id}", $n['route'], 'a tap goes straight into the video room');
            $this->assertSame($a->id, $n['appointment_id']);
        }

        $toFcm = (new AppointmentNotification('reminder_start', $a))->toFcm($patient);
        $this->assertSame('join', $toFcm['data']['action']);
        $this->assertSame("/room/{$a->id}", $toFcm['data']['route']);
    }

    public function test_a_late_scheduler_run_skips_the_30_minute_reminder_once_the_10_minute_one_is_due(): void
    {
        $this->book($this->patient(), $this->doctor(), $start = $this->slot(10, '10:00'));

        $this->at($start->subMinutes(8)); // the scheduler was down for a while
        $due = app(ReminderService::class)->sendDue();

        $this->assertSame(0, $due['reminder_30m'], 'a stale "30 minutes" reminder 8 minutes before the start would be wrong');
        $this->assertSame(1, $due['reminder_10m']);
    }

    public function test_bookings_made_inside_the_lead_time_skip_that_reminder(): void
    {
        $start = $this->slot(0, '11:30'); // now is 09:30 IST: booked 2 hours ahead
        $a = $this->book($this->patient(), $this->doctor(), $start);
        $a->forceFill(['created_at' => $start->subMinutes(20)])->save(); // i.e. it was booked 20 minutes before the start

        $this->at($start->subMinutes(15));
        $this->assertSame(0, app(ReminderService::class)->sendDue()['reminder_30m'], 'the booking confirmation is the 30-minute notice');

        $this->at($start->subMinutes(10));
        $this->assertSame(1, app(ReminderService::class)->sendDue()['reminder_10m']);
    }

    public function test_cancelled_rescheduled_and_started_appointments_get_no_reminders(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $start = $this->slot(10, '10:00');
        $cancelled = $this->book($patient, $doctor, $start);
        app(BookingService::class)->cancel($cancelled, $patient);
        $patient->notifications()->delete();
        $doctor->notifications()->delete();

        $this->at($start->subMinutes(10));
        $this->assertSame(['reminder_30m' => 0, 'reminder_10m' => 0, 'reminder_start' => 0], app(ReminderService::class)->sendDue());

        // Someone already joined (in progress): no "join now" nudge at the start time.
        $other = $this->book($patient, $doctor, $this->slot(10, '11:00'));
        $other->forceFill(['status' => AppointmentStatus::InProgress])->save();
        $this->at($this->slot(10, '11:00'));
        $this->assertSame(0, app(ReminderService::class)->sendDue()['reminder_start']);
        $this->assertSame(0, $patient->notifications()->where('data->kind', 'like', 'reminder_%')->count());
    }

    public function test_reminders_are_queued_jobs_and_the_command_runs_every_minute(): void
    {
        Queue::fake();
        $this->book($this->patient(), $this->doctor(), $start = $this->slot(10, '10:00'));
        $this->at($start->subMinutes(10));

        $this->artisan('appointments:send-reminders')->expectsOutputToContain('reminder_10m: 1')->assertSuccessful();

        Queue::assertPushed(SendAppointmentReminder::class, fn ($job) => $job->kind === 'reminder_10m');
        $this->assertTrue(collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->contains(fn ($e) => str_contains($e->command, 'appointments:send-reminders') && $e->expression === '* * * * *'),
            'the scheduler runs the reminder command every minute');
    }

    public function test_a_recipient_already_notified_is_not_notified_again_when_the_job_retries(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));
        $patient->notifications()->delete();
        $doctor->notifications()->delete();

        // Attempt 1 reached the patient and failed for the doctor; this is attempt 2.
        Cache::put("reminder:{$a->id}:reminder_10m:{$a->starts_at->getTimestamp()}:{$patient->id}", 1, now()->addHour());
        (new SendAppointmentReminder($a->id, 'reminder_10m'))->handle(app(ReminderService::class));

        $this->assertSame(0, $patient->notifications()->count(), 'no duplicate for the patient');
        $this->assertSame(['reminder_10m'], $this->kindsFor($doctor));

        // Running the whole job again changes nothing.
        (new SendAppointmentReminder($a->id, 'reminder_10m'))->handle(app(ReminderService::class));
        $this->assertSame(1, $doctor->notifications()->count());
    }

    public function test_when_every_retry_is_used_up_the_claim_is_released_so_the_scheduler_offers_it_again(): void
    {
        $this->book($this->patient(), $this->doctor(), $start = $this->slot(10, '10:00'));
        $this->at($start->subMinutes(10));
        Queue::fake();
        app(ReminderService::class)->sendDue();
        $a = Appointment::first();
        $this->assertNotNull($a->reminder_10m_sent_at, 'claimed when queued');

        (new SendAppointmentReminder($a->id, 'reminder_10m'))->failed(new \RuntimeException('FCM down'));

        $this->assertNull($a->fresh()->reminder_10m_sent_at);
        $this->at($start->subMinutes(9));
        $this->assertSame(1, app(ReminderService::class)->sendDue()['reminder_10m'], 'offered again while still relevant');
    }

    public function test_the_reminder_reaches_a_registered_device_through_fcm(): void
    {
        config(['doctorapp.fcm.enabled' => true, 'doctorapp.fcm.project_id' => 'demo-project', 'doctorapp.fcm.credentials' => $this->fakeServiceAccount()]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.fake']),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo-project/messages/1']),
        ]);

        $patient = $this->patient();
        $doctor = $this->doctor();
        // One user, two devices: both are pushed to.
        DeviceToken::create(['user_id' => $patient->id, 'token' => 'phone-1', 'platform' => 'android']);
        DeviceToken::create(['user_id' => $patient->id, 'token' => 'tablet-1', 'platform' => 'android']);
        $a = $this->book($patient, $doctor, $start = $this->slot(10, '10:00'));
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.fake']),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo-project/messages/2']),
        ]);

        $this->at($start);
        app(ReminderService::class)->sendDue();

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            if (str_contains($request->url(), 'fcm.googleapis.com')) {
                $sent[] = $request->data()['message'];
            }

            return true;
        });

        $join = collect($sent)->filter(fn ($m) => ($m['data']['kind'] ?? null) === 'reminder_start');
        $this->assertCount(2, $join, 'one push per device');
        $this->assertEqualsCanonicalizing(['phone-1', 'tablet-1'], $join->pluck('token')->all());
        $m = $join->first();
        $this->assertSame('Join your consultation now', $m['notification']['title']);
        $this->assertSame("/room/{$a->id}", $m['data']['route']);
        $this->assertSame('join', $m['data']['action']);
        $this->assertSame('doctorapp_default', $m['android']['notification']['channel_id']);
        $this->assertSame("reminder_start-{$a->id}", $m['android']['notification']['tag'], 'same tag: replaces, never stacks');
    }

    /** A throw-away RSA service account so the FCM client can sign its OAuth request (Google itself is faked). */
    private function fakeServiceAccount(): string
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
        $path = sys_get_temp_dir().'/fake-fcm-'.bin2hex(random_bytes(4)).'.json';
        file_put_contents($path, json_encode(['client_email' => 'svc@demo-project.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token']));
        $this->beforeApplicationDestroyed(fn () => @unlink($path));
        Cache::forget('fcm.access_token');

        return $path;
    }
}
