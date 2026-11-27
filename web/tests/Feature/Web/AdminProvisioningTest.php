<?php

namespace Tests\Feature\Web;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\DoctorInvitationNotification;
use App\Services\DoctorAccountService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The admin console provisions patients (and doctors); everyone else signs in on the mobile app. */
class AdminProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
        $this->admin = $this->admin();
        $this->actingAs($this->admin);
    }

    private function payload(array $override = []): array
    {
        return array_merge(['name' => 'Walk In Patient', 'email' => 'walkin@example.com', 'phone' => '+91 90000 11111', 'date_of_birth' => '1990-04-12', 'gender' => 'female'], $override);
    }

    public function test_admin_adds_a_patient_who_is_invited_not_given_a_password(): void
    {
        Notification::fake();

        $this->post('/admin/patients', $this->payload())->assertRedirect();

        $patient = User::where('email', 'walkin@example.com')->firstOrFail();
        $this->assertSame(Role::Patient, $patient->role);
        $this->assertSame(UserStatus::Invited, $patient->status);
        $this->assertNull($patient->password);
        $this->assertSame('1990-04-12', $patient->customerProfile->date_of_birth->format('Y-m-d'));
        Notification::assertSentTo($patient, DoctorInvitationNotification::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'patient.created', 'auditable_id' => $patient->id, 'actor_id' => $this->admin->id]);
    }

    public function test_patient_invitation_email_mentions_the_app_and_the_patient_activates_then_signs_in_on_the_app(): void
    {
        Notification::fake();
        $this->post('/admin/patients', $this->payload());
        $patient = User::where('email', 'walkin@example.com')->firstOrFail();

        $mail = (new DoctorInvitationNotification)->toMail($patient);
        $this->assertStringContainsString('patient account', implode(' ', $mail->introLines));
        $this->assertStringContainsString('mobile app', implode(' ', $mail->introLines));

        $this->app['auth']->forgetGuards();
        auth()->logout();
        $url = app(DoctorAccountService::class)->invitationUrl($patient->fresh(), now()->addHours(2));
        $this->get($url)->assertOk();
        $this->post($url, ['password' => 'Patient-Pass-1', 'password_confirmation' => 'Patient-Pass-1', 'accept_terms' => '1'])->assertRedirect('/done/activated');

        $this->assertSame(UserStatus::Active, $patient->fresh()->status);
        $this->postJson('/api/v1/auth/login', ['email' => 'walkin@example.com', 'password' => 'Patient-Pass-1'])->assertOk()->assertJsonPath('user.role', 'patient');
    }

    public function test_patient_form_validates_and_rejects_duplicates(): void
    {
        $this->patient(['email' => 'taken@example.com']);

        $this->post('/admin/patients', $this->payload(['name' => '', 'email' => 'bad']))->assertSessionHasErrors(['name', 'email']);
        $this->post('/admin/patients', $this->payload(['email' => 'taken@example.com']))->assertSessionHasErrors('email');
        $this->post('/admin/patients', $this->payload(['date_of_birth' => '2999-01-01']))->assertSessionHasErrors('date_of_birth');
        $this->assertSame(1, User::query()->role(Role::Patient)->count());
    }

    public function test_admin_edits_a_patient_and_the_change_is_audited(): void
    {
        $patient = $this->patient();

        $this->put("/admin/patients/{$patient->id}", $this->payload(['name' => 'Renamed Patient', 'email' => $patient->email, 'phone' => null]))->assertRedirect("/admin/patients/{$patient->id}");

        $this->assertSame('Renamed Patient', $patient->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'patient.updated', 'auditable_id' => $patient->id]);
    }

    public function test_changing_an_invited_patients_email_revokes_the_old_link_and_resend_works_only_while_invited(): void
    {
        Notification::fake();
        $this->post('/admin/patients', $this->payload());
        $patient = User::where('email', 'walkin@example.com')->firstOrFail();
        $service = app(DoctorAccountService::class);
        $oldLink = $service->invitationUrl($patient);

        $this->put("/admin/patients/{$patient->id}", $this->payload(['email' => 'fixed@example.com']))->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->get($oldLink)->assertStatus(410);

        $this->actingAs($this->admin)->post("/admin/patients/{$patient->id}/invite")->assertSessionHas('success');
        Notification::assertSentToTimes($patient->fresh(), DoctorInvitationNotification::class, 2);

        $active = $this->patient();
        $this->actingAs($this->admin)->from('/admin/patients')->post("/admin/patients/{$active->id}/invite")->assertSessionHas('error');
    }

    public function test_an_invited_patient_cannot_be_activated_around_the_invitation(): void
    {
        Notification::fake();
        $this->post('/admin/patients', $this->payload());
        $patient = User::where('email', 'walkin@example.com')->firstOrFail();

        $this->post("/admin/patients/{$patient->id}/activate")->assertSessionHas('error');
        $this->assertSame(UserStatus::Invited, $patient->fresh()->status);
    }

    public function test_provisioning_needs_the_manage_patients_permission(): void
    {
        $limited = $this->admin(false);
        $this->actingAs($limited);

        $this->get('/admin/patients/create')->assertForbidden();
        $this->post('/admin/patients', $this->payload())->assertForbidden();
    }

    public function test_doctor_accounts_cannot_be_created_by_self_registration_anywhere(): void
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/register', ['name' => 'Fake Doc', 'email' => 'fake@example.com', 'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'accept_terms' => true, 'role' => 'doctor'])
            ->assertCreated()->assertJsonPath('user.role', 'patient');
    }
}
