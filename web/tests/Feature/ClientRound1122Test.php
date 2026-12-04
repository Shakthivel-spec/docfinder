<?php

namespace Tests\Feature;

use App\Enums\ConsultationMode;
use App\Enums\UserStatus;
use App\Models\Appointment;
use App\Models\User;
use App\Models\VideoSession;
use App\Notifications\AccountWelcomeNotification;
use App\Notifications\DoctorInvitationNotification;
use App\Notifications\EventNotification;
use App\Notifications\ResetPasswordNotification;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Client round 22 Nov: message muting for doctors, profile photos for every role (and on hosts without a storage link),
 * the welcome / forgot-password e-mails, and the Back button on the website.
 */
class ClientRound1122Test extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $patient;

    private Appointment $appointment;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->doctor = $this->doctor();
        $this->patient = $this->patient();
        // A push-only message has a channel only when push is on and the person has a registered device.
        config(['doctorapp.fcm.enabled' => true]);
        foreach ([$this->doctor, $this->patient] as $u) {
            \App\Models\DeviceToken::create(['user_id' => $u->id, 'token' => 'phone-'.$u->id, 'platform' => 'android']);
        }
        $this->appointment = app(BookingService::class)->book($this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
    }

    // --- 7. muting messages ---------------------------------------------------------------------------------------

    private function open(User $as): int
    {
        Sanctum::actingAs($as);

        return $this->postJson('/api/v1/chat/conversations', ['appointment_id' => $this->appointment->id])->assertOk()->json('data.id');
    }

    private function say(User $as, int $conversation, string $body)
    {
        Sanctum::actingAs($as);

        return $this->postJson("/api/v1/chat/conversations/{$conversation}/messages", ['body' => $body]);
    }

    private function pushedTo(User $user): int
    {
        return Notification::sent($user, EventNotification::class)->filter(fn ($n) => $n->kind === 'chat_message')->count();
    }

    public function test_a_message_to_a_doctor_who_has_not_muted_sends_a_push(): void
    {
        Notification::fake();
        $id = $this->open($this->patient);
        $this->say($this->patient, $id, 'Hello')->assertCreated();

        $this->assertSame(1, $this->pushedTo($this->doctor));
    }

    public function test_a_doctor_who_muted_everything_is_not_pinged_but_the_patient_can_still_write_and_the_message_is_unread(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->doctor);
        $this->putJson('/api/v1/chat/settings', ['messages_muted' => true])->assertOk()->assertJsonPath('data.messages_muted', true);
        $this->getJson('/api/v1/chat/settings')->assertOk()->assertJsonPath('data.messages_muted', true);

        $id = $this->open($this->patient);
        $this->say($this->patient, $id, 'Are you there?')->assertCreated();
        $this->say($this->patient, $id, 'Second question')->assertCreated();

        $this->assertSame(0, $this->pushedTo($this->doctor), 'no push while muted');
        Sanctum::actingAs($this->doctor);
        $this->getJson('/api/v1/chat/unread')->assertJsonPath('data.unread', 2);
        $this->assertCount(2, $this->getJson("/api/v1/chat/conversations/{$id}/messages")->json('data'));

        // The doctor can still answer, and the patient is still notified of the answer.
        $this->say($this->doctor, $id, 'Yes, tell me.')->assertCreated();
        $this->assertSame(1, $this->pushedTo($this->patient));

        // Switching it off brings the pushes back.
        Sanctum::actingAs($this->doctor);
        $this->putJson('/api/v1/chat/settings', ['messages_muted' => false])->assertOk();
        Cache::flush();
        $this->say($this->patient, $id, 'Thanks')->assertCreated();
        $this->assertSame(1, $this->pushedTo($this->doctor));
    }

    public function test_a_doctor_can_mute_one_conversation_only(): void
    {
        Notification::fake();
        $id = $this->open($this->patient);

        Sanctum::actingAs($this->doctor);
        $this->putJson("/api/v1/chat/conversations/{$id}/mute", ['muted' => true])->assertOk()->assertJsonPath('data.muted', true);
        $this->say($this->patient, $id, 'Hi')->assertCreated();
        $this->assertSame(0, $this->pushedTo($this->doctor));

        Sanctum::actingAs($this->doctor);
        $this->getJson('/api/v1/chat/conversations')->assertJsonPath('data.0.muted', true)->assertJsonPath('data.0.unread', 1);

        $this->putJson("/api/v1/chat/conversations/{$id}/mute", ['muted' => false])->assertOk()->assertJsonPath('data.muted', false);
        Cache::flush();
        $this->say($this->patient, $id, 'Hi again')->assertCreated();
        $this->assertSame(1, $this->pushedTo($this->doctor));
    }

    public function test_while_the_doctor_is_in_a_video_call_message_pushes_are_held_back_automatically(): void
    {
        Notification::fake();
        $id = $this->open($this->patient);
        // The booking already made the room; the doctor now joins it.
        $session = VideoSession::firstOrCreate(['appointment_id' => $this->appointment->id], ['provider' => 'agora', 'provider_room_id' => 'room-'.uniqid(), 'status' => 'scheduled']);
        $session->forceFill(['status' => 'active', 'doctor_joined_at' => now(), 'started_at' => now()])->save();

        $this->say($this->patient, $id, 'Quick question during your call')->assertCreated();
        $this->assertSame(0, $this->pushedTo($this->doctor), 'the doctor is on a call');
        Sanctum::actingAs($this->doctor);
        $this->getJson('/api/v1/chat/settings')->assertJsonPath('data.in_consultation', true)->assertJsonPath('data.messages_muted', false);

        // After the call the pushes are back.
        $session->forceFill(['doctor_left_at' => now(), 'ended_at' => now()])->save();
        Cache::flush();
        $this->say($this->patient, $id, 'Call is over?')->assertCreated();
        $this->assertSame(1, $this->pushedTo($this->doctor));
    }

    public function test_a_patient_can_mute_a_conversation_and_only_a_doctor_has_the_global_switch(): void
    {
        Notification::fake();
        $id = $this->open($this->patient);

        Sanctum::actingAs($this->patient);
        $this->putJson("/api/v1/chat/conversations/{$id}/mute", ['muted' => true])->assertOk();
        $this->putJson('/api/v1/chat/settings', ['messages_muted' => true])->assertForbidden();
        $this->say($this->doctor, $id, 'Reply')->assertCreated();
        $this->assertSame(0, $this->pushedTo($this->patient));
    }

    public function test_nobody_else_can_mute_someone_elses_conversation(): void
    {
        $id = $this->open($this->patient);
        Sanctum::actingAs($this->patient());
        $this->putJson("/api/v1/chat/conversations/{$id}/mute", ['muted' => true])->assertNotFound();
    }

    // --- 2. profile photos ----------------------------------------------------------------------------------------

    public function test_an_administrator_can_set_a_photo_from_the_website_and_it_shows(): void
    {
        Storage::fake('public');
        $admin = $this->admin(false);

        $this->actingAs($admin)->get(route('account.profile'))->assertOk()->assertSee('My profile');
        $this->actingAs($admin)->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)])
            ->assertRedirect(route('account.profile'));

        $path = $admin->fresh()->profile_photo;
        $this->assertNotNull($path);
        $this->assertStringStartsWith('admins/', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertNotNull($admin->fresh()->photoUrl());

        $this->actingAs($admin)->delete(route('account.profile.photo.destroy'))->assertRedirect(route('account.profile'));
        $this->assertNull($admin->fresh()->profile_photo);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_patients_and_doctors_can_use_the_website_profile_page_too(): void
    {
        Storage::fake('public');
        foreach ([$this->patient, $this->doctor] as $user) {
            $this->actingAs($user)->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->image('p.png', 120, 120)])->assertRedirect();
            $this->assertNotNull($user->fresh(['doctorProfile', 'customerProfile'])->photoUrl());
        }
    }

    public function test_the_website_rejects_a_non_image_as_a_photo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->patient)->post(route('account.profile.photo'), ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');
    }

    public function test_the_api_accepts_a_photo_from_an_administrator_too(): void
    {
        Storage::fake('public');
        $admin = $this->admin(false);
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)])->assertOk();
        $this->assertNotNull($admin->fresh()->profile_photo);
    }

    public function test_photos_are_served_by_the_app_when_the_host_has_no_storage_link(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('patients/abc123.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        $this->get('/storage/patients/abc123.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/storage/patients/missing.png')->assertNotFound();
        // Only profile photos: no traversal, no other folders, no other file types.
        Storage::disk('public')->put('private/secret.txt', 'x');
        $this->get('/storage/private/secret.txt')->assertNotFound();
        $this->get('/storage/patients/..%2F..%2F.env')->assertNotFound();
        Storage::disk('public')->put('patients/page.html', '<script>1</script>');
        $this->get('/storage/patients/page.html')->assertNotFound();
    }

    public function test_a_storage_path_with_a_trailing_newline_is_a_404_not_a_500(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('patients/abc123.png', 'x');
        $this->get('/storage/patients/abc123.png%0A')->assertNotFound();
    }

    public function test_photo_responses_carry_no_session_cookie_so_a_shared_cache_can_keep_them(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('patients/abc123.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        $res = $this->get('/storage/patients/abc123.png')->assertOk();
        $this->assertSame([], $res->headers->getCookies(), 'no Set-Cookie on a public image');
    }

    public function test_a_pdf_sent_to_the_photo_api_gets_one_clear_error_not_a_second_misleading_one(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->patient);
        $res = $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);
        $this->assertSame(['Please choose a JPG, PNG or WebP image.'], $res->json('errors.photo'));
    }

    public function test_a_photo_that_the_server_cannot_receive_says_how_big_a_photo_may_be(): void
    {
        $messages = \App\Services\ProfilePhotoService::messages();
        $this->assertArrayHasKey('photo.uploaded', $messages);
        $this->assertMatchesRegularExpression('/up to [0-9.]+ MB/', $messages['photo.uploaded']);
        $this->assertLessThanOrEqual(3.0, \App\Services\ProfilePhotoService::limitMb());
    }
    // --- 5 / 6. welcome and forgot-password e-mails ---------------------------------------------------------------

    public function test_signing_up_sends_a_welcome_email_with_the_sign_in_email_and_never_the_password(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register', [
            'name' => 'New Person', 'email' => 'new.person@example.test', 'password' => 'Sup3r-Secret-Pw', 'password_confirmation' => 'Sup3r-Secret-Pw',
            'accept_terms' => true, 'device_name' => 'test',
        ])->assertCreated();

        $user = User::where('email', 'new.person@example.test')->firstOrFail();
        Notification::assertSentTo($user, AccountWelcomeNotification::class, function (AccountWelcomeNotification $n) use ($user) {
            $text = $this->renderMail($n->toMail($user));
            $this->assertStringContainsString('new.person@example.test', $text);
            $this->assertStringContainsString('Forgot password', $text);
            $this->assertStringNotContainsString('Sup3r-Secret-Pw', $text, 'a password must never be e-mailed');

            return true;
        });
    }

    public function test_an_admin_created_by_an_administrator_gets_the_sign_in_email_and_a_link_to_choose_a_password(): void
    {
        Notification::fake();
        $super = $this->admin(true);
        $role = \App\Models\AdminRole::query()->first();

        $this->actingAs($super)->post(route('admin.admins.store'), [
            'name' => 'Helper Admin', 'email' => 'helper@example.test', 'password' => 'Temp-Pass-12345', 'password_confirmation' => 'Temp-Pass-12345',
            'hospital_id' => \App\Models\Hospital::query()->value('id'), 'admin_role_id' => $role?->id, 'permissions' => [],
        ]);

        $new = User::where('email', 'helper@example.test')->first();
        $this->assertNotNull($new, 'the admin was created');
        Notification::assertSentTo($new, AccountWelcomeNotification::class, function (AccountWelcomeNotification $n) use ($new) {
            $text = $this->renderMail($n->toMail($new));
            $this->assertStringContainsString('helper@example.test', $text);
            $this->assertStringContainsString('/reset-password/', $text);
            $this->assertStringNotContainsString('Temp-Pass-12345', $text);

            return true;
        });
    }

    public function test_forgot_password_sends_a_reset_link_to_an_active_account(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->patient->email])->assertOk();

        Notification::assertSentTo($this->patient, ResetPasswordNotification::class, function (ResetPasswordNotification $n) {
            $text = $this->renderMail($n->toMail($this->patient));
            $this->assertStringContainsString('/reset-password/', $text);
            $this->assertStringContainsString('expires in 60 minutes', $text);
            $this->assertStringContainsString('Reset password', $text);

            return true;
        });
    }

    public function test_forgot_password_resends_the_invitation_to_an_account_that_was_never_activated(): void
    {
        Notification::fake();
        $invited = $this->patient();
        $invited->forceFill(['status' => UserStatus::Invited, 'password' => null, 'invitation_nonce' => 'old-nonce'])->save();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $invited->email])->assertOk();

        Notification::assertSentTo($invited, DoctorInvitationNotification::class);
        $this->assertNotSame('old-nonce', $invited->fresh()->invitation_nonce, 'the earlier link is revoked');
        Notification::assertNotSentTo($invited, ResetPasswordNotification::class);
    }

    public function test_forgot_password_answers_the_same_for_an_unknown_address_and_sends_nothing(): void
    {
        Notification::fake();
        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->patient->email]);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test']);

        $this->assertSame($known->json('message'), $unknown->json('message'));
        $this->assertSame($known->status(), $unknown->status());
        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_the_website_forgot_password_form_uses_the_same_service(): void
    {
        Notification::fake();
        $this->post(route('password.email'), ['email' => $this->patient->email])->assertSessionHas('success');
        Notification::assertSentTo($this->patient, ResetPasswordNotification::class);
    }

    public function test_a_mail_server_failure_never_breaks_forgot_password(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->patient->email])->assertOk();
    }

    // --- 3. Back button on the website ----------------------------------------------------------------------------

    public function test_inner_console_pages_have_a_back_button_and_the_dashboard_does_not(): void
    {
        $admin = $this->admin(true);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('aria-label="Back"', false);
        $this->actingAs($admin)->get(route('admin.appointments.show', $this->appointment))->assertOk()
            ->assertSee('aria-label="Back"', false)->assertSee('Back');
        $this->actingAs($admin)->get(route('account.profile'))->assertOk()->assertSee('aria-label="Back"', false);
    }

    public function test_the_patient_portal_appointment_page_has_a_back_button_to_the_list(): void
    {
        $res = $this->actingAs($this->patient)->get(route('patient.appointments.show', $this->appointment))->assertOk();
        $res->assertSee('aria-label="Back"', false)->assertSee(route('patient.appointments.index'), false);
    }

    public function test_public_pages_have_a_back_link_and_the_landing_page_does_not(): void
    {
        $this->get(route('doctors.index'))->assertOk()->assertSee('Back');
        $this->get(route('home'))->assertOk()->assertDontSee('>Back<', false);
    }

    // --- 1. "do the e-mails leave the server?" diagnostic -----------------------------------------------------------

    public function test_the_developer_panel_can_send_a_test_email_to_the_signed_in_super_admin(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test']);
        $super = $this->admin(true);

        $this->actingAs($super)->post(route('admin.developer.test', 'mail'))
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, $super->email) && str_contains($m, 'Spam'));
    }

    public function test_the_test_email_says_so_when_mail_is_only_written_to_the_log(): void
    {
        config(['mail.default' => 'log']);
        $this->actingAs($this->admin(true))->post(route('admin.developer.test', 'mail'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'never delivered'));
    }

    public function test_only_a_super_admin_can_use_the_test_email(): void
    {
        $this->actingAs($this->admin(false))->post(route('admin.developer.test', 'mail'))->assertForbidden();
    }

    // --- UI refresh: hero, woman-doctor artwork -------------------------------------------------------

    public function test_the_landing_hero_has_the_young_woman_doctor_as_background_with_lungs_and_no_cartoon(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('hero-v2', $html, 'the light-blue honeycomb hero');
        $this->assertStringContainsString('hero-photo', $html, 'full-height photo background');
        $this->assertStringContainsString('viewBox="0 0 400 460"', $html, 'the lungs illustration');
        $this->assertStringContainsString('images/hero/doctor-young.webp', $html, 'the licensed young doctor photograph');
        $this->assertStringNotContainsString('hero-arch', $html, 'the small arch frame is gone');
        $this->assertStringContainsString('aria-label="Quick actions"', $html, 'quick-action cards');
        $this->assertStringContainsString('role="search"', $html, 'the search bar is still in the hero');
        $this->assertStringContainsString('Consult Expert Doctors', $html);
        $this->assertStringNotContainsString('viewBox="0 0 440 560"', $html, 'the drawn cartoon doctor is gone');
        $this->assertStringNotContainsString('hero-path', $html, 'the old animated paths are gone');
    }

    public function test_the_sign_in_pages_use_the_doctor_portrait_and_still_have_the_back_to_website_link(): void
    {
        foreach (['admin.login', 'doctor.login', 'patient.login'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertStringContainsString('portrait-disc', $html, $route);
            $this->assertStringNotContainsString('viewBox="0 0 440 560"', $html, $route);
            $this->assertStringContainsString('Back to', $html, $route);
        }
    }
    private function renderMail(\Illuminate\Notifications\Messages\MailMessage $mail): string
    {
        return implode("\n", array_merge([$mail->subject ?? ''], $mail->introLines, [$mail->actionText ?? '', $mail->actionUrl ?? ''], $mail->outroLines));
    }
}
