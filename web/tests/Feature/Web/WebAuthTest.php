<?php

namespace Tests\Feature\Web;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\DoctorInvitationNotification;
use App\Services\DoctorAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Web auth: the site is a public landing page plus an admin-only console; patients and doctors use the app. */
class WebAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_render(): void
    {
        foreach (['/', '/doctors', '/forgot-password', '/terms', '/privacy', '/admin/login', '/done/activated', '/done/reset'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/')->assertSee('Consult Expert Doctors')->assertSee('Admin Login')->assertDontSee('Patient Login')->assertSee('Staff sign in');
        $this->get('/terms')->assertSee('Not an emergency service');
    }

    public function test_landing_page_offers_admin_login_only_no_patient_or_doctor_login(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Admin Login', $html);
        $this->assertStringNotContainsStringIgnoringCase('Patient Login', $html);
        $this->assertStringNotContainsStringIgnoringCase('Doctor Login', $html);
        $this->assertStringNotContainsString('/doctor/', $html);
    }

    public function test_patient_portal_and_web_video_room_stay_removed_and_the_doctor_area_needs_sign_in(): void
    {
        foreach (['/appointments/1/room'] as $url) {
            $this->get($url)->assertNotFound();
        }
        // The doctor area exists on the web now, but only behind a doctor sign-in.
        foreach (['/doctor', '/doctor/appointments', '/doctor/reports'] as $url) {
            $this->get($url)->assertRedirect('/doctor/login');
        }
        $this->get('/patient')->assertRedirect('/patient/login');
        $this->get('/admin/appointments')->assertRedirect('/admin/login');
        $this->actingAs($this->patient())->get('/doctor')->assertForbidden();
        // The patient web pages are gone: sign-in, registration and my appointments are app-only (guest booking is separate).
        foreach (['/register', '/my/appointments', '/book/review'] as $gone) {
            $this->get($gone)->assertNotFound();
        }
        $this->get('/login')->assertRedirect('/admin/login');
    }

    public function test_app_store_links_show_only_when_configured(): void
    {
        config(['doctorapp.app' => ['android_url' => null, 'ios_url' => null]]);
        $this->get('/')->assertSee('being prepared for release')->assertDontSee('Download for Android');

        config(['doctorapp.app' => ['android_url' => 'https://play.example.com/doctorapp', 'ios_url' => null]]);
        $this->get('/')->assertSee('Download for Android')->assertSee(route('download'), false)->assertDontSee('Download for iPhone');
    }

    public function test_guests_are_redirected_to_the_staff_sign_in_from_the_console(): void
    {
        foreach (['/admin', '/admin/settings', '/admin/patients', '/admin/doctors/create'] as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
    }

    public function test_a_signed_in_admin_is_sent_from_the_landing_page_to_the_console(): void
    {
        $this->actingAs($this->admin())->get('/')->assertRedirect('/admin');
    }

    public function test_admin_login_lands_on_the_console(): void
    {
        $admin = $this->admin();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk();
    }

    public function test_each_web_sign_in_only_accepts_its_own_role(): void
    {
        $patient = $this->patient();
        foreach (['/admin/login', '/doctor/login'] as $url) {
            $this->from($url)->post($url, ['email' => $patient->email, 'password' => 'password'])
                ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
            $this->assertGuest();
        }
        $this->post('/patient/login', ['email' => $patient->email, 'password' => 'password'])->assertRedirect('/patient');
        $this->assertAuthenticatedAs($patient);
        $this->post('/logout')->assertRedirect('/patient/login');

        // A doctor cannot use the admin or patient sign-in either.
        $d = $this->doctor();
        foreach (['/admin/login', '/patient/login'] as $url) {
            $this->from($url)->post($url, ['email' => $d->email, 'password' => 'password'])->assertSessionHasErrors('email');
            $this->assertGuest();
        }

        $doctor = $this->doctor();
        $this->post('/doctor/login', ['email' => $doctor->email, 'password' => 'password'])->assertRedirect('/doctor');
        $this->assertAuthenticatedAs($doctor);
    }

    public function test_bad_password_and_inactive_admin_are_refused(): void
    {
        $admin = $this->admin();
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => 'ghost@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');

        $admin->forceFill(['status' => 'inactive'])->save();
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Your account is not active. Please contact support.']);
        $this->assertGuest();
    }

    public function test_deactivation_ends_an_existing_web_session_immediately(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertOk();

        $admin->forceFill(['status' => 'inactive'])->save();
        $this->app['auth']->forgetGuards();

        $this->actingAs($admin->fresh())->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_session_id_is_regenerated_on_login(): void
    {
        $admin = $this->admin();
        $this->get('/admin/login');
        $before = session()->getId();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_logout_ends_the_session(): void
    {
        $this->actingAs($this->admin())->post('/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_login_throttle_applies_to_the_web_form(): void
    {
        $admin = $this->admin();
        foreach (range(1, 5) as $i) {
            $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong']);
        }
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_forced_password_change_traps_the_user_until_done(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['must_change_password' => true])->save();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/password/change');
        $this->get('/admin')->assertRedirect('/password/change');
        $this->get('/password/change')->assertOk();

        $this->post('/password/change', ['current_password' => 'password', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])
            ->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
    }

    // --- doctor invitation ------------------------------------------------

    private function invitedDoctor(): User
    {
        Notification::fake();
        $admin = $this->admin();
        $specialty = \App\Models\Specialty::create(['name' => 'General']);

        return app(DoctorAccountService::class)->create([
            'name' => 'Dr. Asha Menon', 'email' => 'asha@example.com', 'specialty_id' => $specialty->id,
            'qualifications' => 'MBBS', 'experience_years' => 5, 'consultation_fee' => 500, 'duration_minutes' => 30,
            'buffer_minutes' => 0, 'consultation_modes' => ['video'], 'approval_status' => 'approved',
        ], $admin);
    }

    public function test_admin_created_doctor_has_no_password_and_gets_an_invitation_email(): void
    {
        $doctor = $this->invitedDoctor();

        $this->assertNull($doctor->password);
        $this->assertSame('invited', $doctor->status->value);
        Notification::assertSentTo($doctor, DoctorInvitationNotification::class);
    }

    public function test_invitation_email_contains_a_signed_expiring_link_and_no_password(): void
    {
        $doctor = $this->invitedDoctor();
        $mail = (new DoctorInvitationNotification)->toMail($doctor);

        $this->assertStringContainsString("/invitation/{$doctor->id}?expires=", $mail->actionUrl);
        $this->assertStringContainsString('signature=', $mail->actionUrl);
        $this->assertTrue(URL::hasValidSignature(\Illuminate\Http\Request::create($mail->actionUrl)));
        $this->assertStringContainsString('72 hours', implode(' ', $mail->outroLines));
    }

    public function test_doctor_activates_through_the_signed_link_exactly_once(): void
    {
        $doctor = $this->invitedDoctor();
        $url = app(DoctorAccountService::class)->invitationUrl($doctor, now()->addHours(2));

        $this->get($url)->assertOk()->assertSee('Activate your account');

        $this->post($url, ['password' => 'Doctor-Pass-1', 'password_confirmation' => 'Doctor-Pass-1'])->assertSessionHasErrors('accept_terms');
        $this->post($url, ['password' => 'Doctor-Pass-1', 'password_confirmation' => 'Doctor-Pass-1', 'accept_terms' => '1'])->assertRedirect('/done/activated');

        $doctor->refresh();
        $this->assertSame('active', $doctor->status->value);
        $this->assertNotNull($doctor->email_verified_at);
        $this->assertGuest(); // activation does not sign anyone in on the web; they open the app

        // Link is single-use.
        $this->get($url)->assertStatus(410);
        $this->post($url, ['password' => 'Hijack-Pass-1', 'password_confirmation' => 'Hijack-Pass-1', 'accept_terms' => '1'])->assertStatus(410);
        $this->postJson('/api/v1/auth/login', ['email' => $doctor->email, 'password' => 'Doctor-Pass-1'])->assertOk()->assertJsonPath('user.role', 'doctor');
    }

    public function test_resending_an_invitation_revokes_the_previous_link(): void
    {
        $doctor = $this->invitedDoctor();
        $service = app(DoctorAccountService::class);
        $oldLink = $service->invitationUrl($doctor);

        $service->invite($doctor);
        $newLink = $service->invitationUrl($doctor->fresh());

        $this->get($oldLink)->assertStatus(410);
        $this->post($oldLink, ['password' => 'Hijack-Pass-1', 'password_confirmation' => 'Hijack-Pass-1', 'accept_terms' => '1'])->assertStatus(410);
        $this->get($newLink)->assertOk();
    }

    public function test_changing_the_email_of_an_invited_doctor_revokes_links_sent_to_the_old_address(): void
    {
        $doctor = $this->invitedDoctor();
        $service = app(DoctorAccountService::class);
        $typoLink = $service->invitationUrl($doctor);

        $service->update($doctor->fresh('doctorProfile'), [
            'name' => $doctor->name, 'email' => 'correct@example.com', 'specialty_id' => $doctor->doctorProfile->specialty_id,
            'qualifications' => 'MBBS', 'experience_years' => 5, 'consultation_fee' => 500, 'duration_minutes' => 30,
            'buffer_minutes' => 0, 'consultation_modes' => ['video'], 'approval_status' => 'approved',
        ], $this->admin());

        $this->get($typoLink)->assertStatus(410);
        $this->assertNull($doctor->fresh()->invitation_nonce);

        // The admin re-sends to the corrected address and that link works.
        $service->invite($doctor->fresh());
        $this->get($service->invitationUrl($doctor->fresh()))->assertOk();
    }

    public function test_an_invited_doctor_cannot_be_activated_by_deactivating_then_activating(): void
    {
        $doctor = $this->invitedDoctor();
        $service = app(DoctorAccountService::class);

        $service->deactivate($doctor, $this->admin());

        $this->expectException(\App\Exceptions\BookingRuleException::class);
        $service->activate($doctor->fresh(), $this->admin());
    }

    public function test_tampered_expired_or_unsigned_invitation_links_are_rejected(): void
    {
        $doctor = $this->invitedDoctor();

        $this->get("/invitation/{$doctor->id}")->assertForbidden();

        $valid = app(DoctorAccountService::class)->invitationUrl($doctor, now()->addHours(2));
        $other = $this->invitedDoctorFor('other@example.com');
        $this->get(str_replace("/invitation/{$doctor->id}", "/invitation/{$other->id}", $valid))->assertForbidden();

        $expired = app(DoctorAccountService::class)->invitationUrl($doctor, now()->addHours(2));
        \Carbon\CarbonImmutable::setTestNow(now()->addHours(3));
        $this->get($expired)->assertForbidden();
    }

    private function invitedDoctorFor(string $email): User
    {
        $u = User::factory()->doctor()->create(['email' => $email]);
        $u->forceFill(['status' => 'invited', 'password' => null])->save();

        return $u;
    }

    public function test_invitation_links_do_not_work_for_accounts_that_are_already_active(): void
    {
        $patient = $this->patient();
        $url = URL::temporarySignedRoute('invitation.show', now()->addHour(), ['user' => $patient->id]);

        $this->get($url)->assertStatus(410);
    }

    public function test_invited_doctor_cannot_log_in_before_activating(): void
    {
        $doctor = $this->invitedDoctor();

        $this->postJson('/api/v1/auth/login', ['email' => $doctor->email, 'password' => 'anything'])->assertStatus(422);
        $this->assertGuest();
    }

    public function test_password_reset_web_flow(): void
    {
        Notification::fake();
        $patient = $this->patient();

        $this->post('/forgot-password', ['email' => $patient->email])->assertSessionHas('success');
        $this->post('/forgot-password', ['email' => 'ghost@example.com'])->assertSessionHas('success');
        Notification::assertSentToTimes($patient, \App\Notifications\ResetPasswordNotification::class, 1);

        $token = \Illuminate\Support\Facades\Password::createToken($patient);
        $this->get("/reset-password/{$token}?email={$patient->email}")->assertOk()->assertSee('Choose a new password');
        $this->post('/reset-password', ['token' => $token, 'email' => $patient->email, 'password' => 'Reset-Pass-1', 'password_confirmation' => 'Reset-Pass-1'])
            ->assertRedirect('/done/reset');
        $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'Reset-Pass-1'])->assertOk();
    }
}
