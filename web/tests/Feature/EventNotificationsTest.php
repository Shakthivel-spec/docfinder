<?php

namespace Tests\Feature;

use App\Enums\ConsultationMode;
use App\Enums\PaymentStatus;
use App\Events\PaymentOutcome;
use App\Models\AdminRole;
use App\Models\DeviceToken;
use App\Models\Hospital;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Fcm\FcmClient;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EventNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Hospital $hospital;

    private User $doctor;

    private User $patient;

    private User $hospitalAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
        $this->hospital = Hospital::create(['name' => 'Alpha', 'slug' => 'alpha', 'status' => 'active', 'subscription_status' => 'active']);
        $this->doctor = $this->doctor();
        $this->doctor->forceFill(['hospital_id' => $this->hospital->id])->save();
        $this->patient = $this->patient();
        $this->hospitalAdmin = $this->admin(false);
        $this->hospitalAdmin->forceFill(['hospital_id' => $this->hospital->id, 'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id')])->save();
    }

    private function payment(): Payment
    {
        $a = app(BookingService::class)->book($this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);

        return Payment::create([
            'appointment_id' => $a->id, 'patient_id' => $this->patient->id, 'hospital_id' => $this->hospital->id, 'provider' => 'phonepe',
            'merchant_order_id' => 'DA-TEST-1', 'amount' => 500, 'currency' => 'INR', 'status' => PaymentStatus::Paid,
        ]);
    }

    public function test_a_verified_payment_notifies_the_patient_and_only_this_hospitals_admins_once(): void
    {
        $other = Hospital::create(['name' => 'Beta', 'slug' => 'beta', 'status' => 'active', 'subscription_status' => 'active']);
        $outsider = $this->admin(false);
        $outsider->forceFill(['hospital_id' => $other->id, 'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id')])->save();
        $payment = $this->payment();
        $this->patient->notifications()->delete();
        $this->hospitalAdmin->notifications()->delete();

        PaymentOutcome::dispatch($payment, 'paid');
        PaymentOutcome::dispatch($payment, 'paid'); // a repeat must not notify twice

        $mine = $this->patient->notifications()->get();
        $this->assertCount(1, $mine);
        $this->assertSame('payment_success', $mine[0]->data['kind']);
        $this->assertSame("/patient/appointment/{$payment->appointment_id}", $mine[0]->data['route']);
        $this->assertSame(1, $this->hospitalAdmin->notifications()->where('data->kind', 'admin_payment_success')->count());
        $this->assertSame(0, $outsider->notifications()->count(), "another hospital's admin hears nothing");
        $this->assertStringNotContainsString('500', $mine[0]->data['body'], 'no amounts in a push-visible message');
    }

    public function test_a_failed_payment_says_so_in_plain_words(): void
    {
        $payment = $this->payment();
        $this->patient->notifications()->delete();

        PaymentOutcome::dispatch($payment, 'failed');

        $n = $this->patient->notifications()->firstOrFail()->data;
        $this->assertSame('Payment unsuccessful', $n['title']);
        $this->assertStringNotContainsString('exception', strtolower($n['body']));
    }

    public function test_a_new_booking_notifies_the_hospital_admins(): void
    {
        app(BookingService::class)->book($this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);

        $n = $this->hospitalAdmin->notifications()->where('data->kind', 'admin_new_appointment')->get();
        $this->assertCount(1, $n);
        $this->assertStringStartsWith('/admin/appointments/', $n[0]->data['route']);
    }

    public function test_an_admin_without_appointment_access_is_not_told_about_bookings(): void
    {
        $this->hospitalAdmin->permissions()->detach();
        $this->hospitalAdmin->forceFill(['admin_role_id' => null])->save();
        $viewer = $this->admin(false);
        $viewer->forceFill(['hospital_id' => $this->hospital->id])->save();
        $viewer->permissions()->sync(Permission::where('key', 'reports.view')->pluck('id'));

        app(BookingService::class)->book($this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);

        $this->assertSame(0, $viewer->notifications()->count());
        $this->assertSame(0, $this->hospitalAdmin->notifications()->count());
    }

    // --- FCM transport ---------------------------------------------------------

    private function fcm(): FcmClient
    {
        config(['doctorapp.fcm.project_id' => 'demo-project']);
        Cache::put('fcm.access_token', 'oauth-token', 600);

        return new FcmClient;
    }

    public function test_the_push_message_targets_the_app_channel_and_replaces_duplicates_by_tag(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo-project/messages/1'])]);

        $this->assertTrue($this->fcm()->send('device-token', 'Title', 'Body', ['route' => '/patient/appointment/5'], 'booked-5'));

        Http::assertSent(function (HttpRequest $r) {
            $m = $r['message'];

            return $r->hasHeader('Authorization', 'Bearer oauth-token')
                && $m['token'] === 'device-token'
                && $m['android']['priority'] === 'HIGH'
                && $m['android']['notification']['channel_id'] === FcmClient::ANDROID_CHANNEL
                && $m['android']['notification']['tag'] === 'booked-5'
                && $m['data']['route'] === '/patient/appointment/5';
        });
    }

    public function test_transient_fcm_failures_are_retried_and_then_succeed(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['status' => 'UNAVAILABLE']], 503)
            ->push(['error' => ['status' => 'INTERNAL']], 500)
            ->push(['name' => 'ok'], 200)]);

        $this->assertTrue($this->fcm()->send('t', 'T', 'B'));
        Http::assertSentCount(3);
    }

    public function test_permanent_fcm_errors_are_not_retried_and_dead_tokens_are_reported(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNREGISTERED']], 404)]);
        $this->assertFalse($this->fcm()->send('dead', 'T', 'B'));
        Http::assertSentCount(1);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'INVALID_ARGUMENT']], 400)]);
        $this->expectException(\RuntimeException::class);
        $this->fcm()->send('t', 'T', 'B');
    }

    public function test_a_phone_signing_in_as_someone_else_takes_over_its_device_token_and_logout_drops_it(): void
    {
        $other = $this->patient();
        \Laravel\Sanctum\Sanctum::actingAs($this->patient);
        $this->postJson('/api/v1/devices', ['token' => 'shared-phone', 'platform' => 'android'])->assertCreated();
        $this->postJson('/api/v1/devices', ['token' => 'second-phone', 'platform' => 'android'])->assertCreated();
        $this->assertSame(2, $this->patient->deviceTokens()->count(), 'multiple devices per user');

        \Laravel\Sanctum\Sanctum::actingAs($other);
        $this->postJson('/api/v1/devices', ['token' => 'shared-phone', 'platform' => 'android'])->assertCreated();
        $this->assertSame($other->id, DeviceToken::where('token', 'shared-phone')->value('user_id'), 'the previous user stops receiving on that phone');
        $this->assertSame(1, $this->patient->deviceTokens()->count());

        $token = $other->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/logout', ['device_token' => 'shared-phone'])->assertOk();
        $this->assertSame(0, $other->deviceTokens()->count());
    }

    public function test_hospital_admins_are_told_when_a_doctor_changes_their_availability_but_not_every_edit(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($this->doctor);
        $this->hospitalAdmin->notifications()->delete();

        $this->putJson('/api/v1/doctor/availability', ['hours' => [['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00']], 'breaks' => []])->assertOk();
        $this->putJson('/api/v1/doctor/availability', ['hours' => [['weekday' => 2, 'start_time' => '09:00', 'end_time' => '12:00']], 'breaks' => []])->assertOk();

        $n = $this->hospitalAdmin->notifications()->where('data->kind', 'admin_doctor_availability')->get();
        $this->assertCount(1, $n, 'two quick edits make one notification');
        $this->assertStringContainsString('updated their weekly hours', $n[0]->data['body']);
        $this->assertSame("/admin/doctors/{$this->doctor->id}/availability", $n[0]->data['route']);
    }

    public function test_a_malformed_device_token_is_treated_as_dead_not_retried_forever(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => 'The registration token is not a valid FCM registration token']], 400)]);

        $this->assertFalse($this->fcm()->send('garbage', 'T', 'B'));
        Http::assertSentCount(1);

        // A real client mistake (bad payload) is still an error, not a dead token.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => 'Invalid JSON payload']], 400)]);
        $this->expectException(\RuntimeException::class);
        $this->fcm()->send('t', 'T', 'B');
    }
}
