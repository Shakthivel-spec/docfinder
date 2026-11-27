<?php

namespace Tests\Feature\Web;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\NotificationTemplate;
use App\Models\Specialty;
use App\Models\User;
use App\Notifications\DoctorInvitationNotification;
use App\Services\BookingService;
use App\Services\SettingsService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPortalTest extends TestCase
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

    private function doctorPayload(array $override = []): array
    {
        return array_merge([
            'name' => 'Dr. Meera Nair', 'email' => 'meera@example.com', 'phone' => '+91 90000 00001', 'title' => 'Dr.',
            'specialty_id' => Specialty::first()->id, 'qualifications' => 'MBBS, DDVL', 'experience_years' => 7,
            'bio' => 'Skin specialist.', 'consultation_fee' => 800, 'duration_minutes' => 20, 'buffer_minutes' => 5,
            'consultation_modes' => ['video'], 'can_manage_availability' => '1', 'approval_status' => 'approved', 'default_hours' => '1',
            'hospital_id' => \Database\Factories\UserFactory::defaultHospitalId(),
        ], $override);
    }

    public function test_every_admin_screen_renders_with_data_present(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
        $specialty = Specialty::first();
        $template = NotificationTemplate::first();
        AuditLog::create(['actor_id' => $this->admin->id, 'action' => 'test.seed', 'new_values' => ['k' => 'v']]);

        $urls = [
            '/admin', '/admin/doctors', '/admin/doctors/create', "/admin/doctors/{$doctor->id}", "/admin/doctors/{$doctor->id}/edit",
            "/admin/doctors/{$doctor->id}/availability", '/admin/specialties', '/admin/specialties/create', "/admin/specialties/{$specialty->id}/edit",
            '/admin/patients', '/admin/patients/create', "/admin/patients/{$patient->id}", "/admin/patients/{$patient->id}/edit", '/admin/appointments', "/admin/appointments/{$a->id}",
            '/admin/payments', '/admin/notifications', "/admin/notifications/templates/{$template->id}",
            '/admin/reports', '/admin/reports?from=2026-10-01&to=2026-11-30', '/admin/admins', '/admin/admins/create',
            "/admin/admins/{$this->admin->id}/edit", '/admin/settings', '/admin/audit', '/admin/audit?action=test',
            '/admin/doctors?status=active&q=a', '/admin/appointments?status=confirmed&from=2026-11-01&to=2026-11-30',
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk("GET {$url}");
        }
    }

    public function test_dashboard_reports_real_totals(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);

        $this->get('/admin')->assertOk()->assertSee('Active doctors')->assertSee('Recent appointments')->assertSee('Upcoming consultations')->assertSee('Status breakdown')->assertSee($patient->name)
            ->assertSee('Video provider is not configured');
    }

    public function test_reports_totals_and_csv_export(): void
    {
        $doctor = $this->doctor();
        $doctor->forceFill(['name' => '=HYPERLINK("http://evil")'])->save();
        $p = $this->patient();
        $a = app(BookingService::class)->book($p, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
        app(BookingService::class)->cancel($a, $p);
        app(BookingService::class)->book($p, $doctor, $this->slot(4, '10:00'), ConsultationMode::Video);

        $this->get('/admin/reports?from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('Total bookings');

        $csv = $this->get('/admin/reports?from=2026-11-01&to=2026-11-30&export=csv')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $this->assertStringContainsString('Doctor,Total,Completed,Cancelled,No-show', $csv);
        $this->assertStringContainsString(',2,0,1,0,0', $csv);
        $this->assertStringNotContainsString("\n=HYPERLINK", $csv, 'spreadsheet formulas are neutralised');
    }

    // --- doctors ------------------------------------------------------------

    public function test_admin_creates_a_doctor_who_must_activate_by_invitation(): void
    {
        Notification::fake();
        Storage::fake('public');

        $this->post('/admin/doctors', $this->doctorPayload(['photo' => UploadedFile::fake()->image('meera.jpg', 400, 400)]))
            ->assertRedirect();

        $doctor = User::where('email', 'meera@example.com')->firstOrFail();
        $this->assertSame('doctor', $doctor->role->value);
        $this->assertSame('invited', $doctor->status->value);
        $this->assertNull($doctor->password);
        $this->assertSame(20, $doctor->doctorProfile->duration_minutes);
        $this->assertSame(['video'], $doctor->doctorProfile->consultation_modes);
        $this->assertSame(10, $doctor->availability()->count()); // Mon-Fri: 5 work + 5 break
        Storage::disk('public')->assertExists($doctor->doctorProfile->profile_photo);
        Notification::assertSentTo($doctor, DoctorInvitationNotification::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'doctor.created', 'actor_id' => $this->admin->id, 'auditable_id' => $doctor->id]);

        // Not bookable until activated.
        $this->getJson("/api/v1/doctors/{$doctor->id}")->assertNotFound();
    }

    public function test_doctor_form_validation(): void
    {
        $this->post('/admin/doctors', [])->assertSessionHasErrors(['name', 'email', 'specialty_id', 'qualifications', 'consultation_fee', 'consultation_modes']);
        $this->post('/admin/doctors', $this->doctorPayload(['photo' => UploadedFile::fake()->create('virus.exe', 100, 'application/x-msdownload')]))->assertSessionHasErrors('photo');
        $this->post('/admin/doctors', $this->doctorPayload(['photo' => UploadedFile::fake()->create('huge.jpg', 5000, 'image/jpeg')]))->assertSessionHasErrors('photo');
        $this->post('/admin/doctors', $this->doctorPayload(['consultation_modes' => ['teleport']]))->assertSessionHasErrors('consultation_modes.0');
        $this->post('/admin/doctors', $this->doctorPayload(['duration_minutes' => 2]))->assertSessionHasErrors('duration_minutes');

        $existing = $this->doctor();
        $this->post('/admin/doctors', $this->doctorPayload(['email' => $existing->email]))->assertSessionHasErrors('email');
    }

    public function test_doctor_role_and_status_cannot_be_injected_through_the_form(): void
    {
        Notification::fake();
        $this->post('/admin/doctors', $this->doctorPayload(['role' => 'admin', 'status' => 'active', 'is_super_admin' => '1', 'password' => 'Hacked-123']));

        $doctor = User::where('email', 'meera@example.com')->firstOrFail();
        $this->assertSame('doctor', $doctor->role->value);
        $this->assertSame('invited', $doctor->status->value);
        $this->assertFalse($doctor->is_super_admin);
        $this->assertNull($doctor->password);
    }

    public function test_admin_edits_a_doctor_and_changes_are_audited(): void
    {
        $doctor = $this->doctor();

        $this->put("/admin/doctors/{$doctor->id}", $this->doctorPayload(['email' => $doctor->email, 'name' => 'Dr. Renamed', 'consultation_fee' => 1500, 'default_hours' => null]))
            ->assertRedirect("/admin/doctors/{$doctor->id}");

        $doctor->refresh();
        $this->assertSame('Dr. Renamed', $doctor->name);
        $this->assertSame(1500, $doctor->doctorProfile->consultation_fee);
        $log = AuditLog::where('action', 'doctor.updated')->firstOrFail();
        $this->assertSame(500, $log->old_values['consultation_fee']);
        $this->assertSame(1500, $log->new_values['consultation_fee']);
    }

    public function test_deactivating_a_doctor_signs_them_out_and_hides_them_from_patients(): void
    {
        $doctor = $this->doctor();
        $token = $doctor->createToken('phone')->plainTextToken;
        $this->getJson("/api/v1/doctors/{$doctor->id}")->assertOk();

        $this->post("/admin/doctors/{$doctor->id}/deactivate")->assertSessionHas('success');

        $doctor->refresh();
        $this->assertSame('inactive', $doctor->status->value);
        $this->assertSame(0, $doctor->tokens()->count());
        $this->getJson("/api/v1/doctors/{$doctor->id}")->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'doctor.deactivated', 'auditable_id' => $doctor->id]);

        $this->app['auth']->forgetGuards();
        $this->post('/logout');
        $this->postJson('/api/v1/auth/login', ['email' => $doctor->email, 'password' => 'password'])->assertForbidden()->assertJsonPath('error.code', 'account_inactive');

        $this->actingAs($this->admin)->post("/admin/doctors/{$doctor->id}/activate")->assertSessionHas('success');
        $this->assertSame('active', $doctor->fresh()->status->value);
    }

    public function test_invitation_can_be_resent_only_while_invited(): void
    {
        Notification::fake();
        $invited = $this->doctor();
        $invited->forceFill(['status' => 'invited'])->save();
        $active = $this->doctor();

        $this->post("/admin/doctors/{$invited->id}/invite")->assertSessionHas('success');
        Notification::assertSentToTimes($invited, DoctorInvitationNotification::class, 1);

        $this->from('/admin')->post("/admin/doctors/{$active->id}/invite")->assertSessionHas('error');
        Notification::assertNotSentTo($active, DoctorInvitationNotification::class);

        $this->post("/admin/doctors/{$invited->id}/activate")->assertSessionHas('error'); // cannot skip the invitation
    }

    public function test_admin_manages_a_doctors_availability_even_without_the_doctors_permission(): void
    {
        $doctor = $this->doctor(['can_manage_availability' => false]);

        $this->put("/admin/doctors/{$doctor->id}/availability", ['hours' => [['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00']], 'breaks' => []])
            ->assertSessionHas('success');
        $this->assertSame(1, $doctor->availability()->count());

        $this->post("/admin/doctors/{$doctor->id}/time-off", ['from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'Admin block'])->assertSessionHas('success');
        $this->assertSame(1, $doctor->unavailableDates()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'doctor.availability_updated']);
    }

    public function test_admin_doctor_routes_404_for_non_doctors(): void
    {
        $patient = $this->patient();
        $this->get("/admin/doctors/{$patient->id}")->assertNotFound();
        $this->get("/admin/doctors/{$patient->id}/edit")->assertNotFound();
        $this->post("/admin/doctors/{$patient->id}/deactivate")->assertNotFound();
    }

    // --- specialties / patients ----------------------------------------------

    public function test_specialty_crud_and_archive_instead_of_delete_when_in_use(): void
    {
        $this->post('/admin/specialties', ['name' => 'Cardiology', 'description' => 'Heart', 'status' => 'active'])->assertRedirect('/admin/specialties');
        $cardio = Specialty::where('name', 'Cardiology')->firstOrFail();
        $this->assertSame('cardiology', $cardio->slug);

        $this->post('/admin/specialties', ['name' => 'Cardiology', 'status' => 'active'])->assertSessionHasErrors('name');

        $this->put("/admin/specialties/{$cardio->id}", ['name' => 'Cardiology & Vascular', 'status' => 'active'])->assertRedirect();
        $this->assertSame('Cardiology & Vascular', $cardio->fresh()->name);

        $this->doctor(['specialty_id' => $cardio->id]);
        $this->delete("/admin/specialties/{$cardio->id}")->assertSessionHas('success');
        $this->assertSame('archived', $cardio->fresh()->status);
        $this->assertNull(Specialty::onlyTrashed()->find($cardio->id));

        $empty = Specialty::create(['name' => 'Unused']);
        $this->delete("/admin/specialties/{$empty->id}");
        $this->assertSoftDeleted($empty);
    }

    public function test_deactivating_a_patient_blocks_them(): void
    {
        $patient = $this->patient();
        $token = $patient->createToken('t')->plainTextToken;

        $this->post("/admin/patients/{$patient->id}/deactivate")->assertSessionHas('success');
        $this->assertSame(0, $patient->tokens()->count());
        $this->assertSame('inactive', $patient->fresh()->status->value);

        $this->get('/admin/patients?q='.urlencode($patient->email).'&status=inactive')->assertOk()->assertSee($patient->name);
        $this->post("/admin/patients/{$patient->id}/activate");
        $this->assertSame('active', $patient->fresh()->status->value);
    }

    public function test_patient_detail_shows_history_but_no_clinical_notes(): void
    {
        $patient = $this->patient();
        $a = app(BookingService::class)->book($patient, $this->doctor(), $this->slot(3, '10:00'), ConsultationMode::Video);
        $a->forceFill(['session_note' => 'Highly confidential clinical note'])->save();

        $this->get("/admin/patients/{$patient->id}")->assertOk()->assertSee('Booking history')->assertDontSee('Highly confidential clinical note');
    }

    // --- appointments ----------------------------------------------------------

    public function test_admin_filters_and_inspects_appointments(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient(['name' => 'Searchable Patient']);
        $a = app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);

        $this->get('/admin/appointments?q=Searchable')->assertOk()->assertSee($a->reference);
        $this->get('/admin/appointments?q='.$a->reference)->assertOk()->assertSee('Searchable Patient');
        $this->get('/admin/appointments?q=nobody-here')->assertOk()->assertSee('No appointments match');
        $this->get("/admin/appointments?doctor_id={$doctor->id}&status=confirmed")->assertOk()->assertSee($a->reference);
        $this->get('/admin/appointments?status=cancelled')->assertOk()->assertDontSee($a->reference);
        $this->get('/admin/appointments?status=nonsense')->assertSessionHasErrors('status');

        $this->get("/admin/appointments/{$a->id}")->assertOk()->assertSee('Status timeline')->assertSee('Admin actions');
    }

    public function test_admin_cancel_requires_a_reason_notifies_and_is_audited(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
        $patient->notifications()->delete();

        $this->post("/admin/appointments/{$a->id}/cancel", [])->assertSessionHasErrors('reason');
        $this->post("/admin/appointments/{$a->id}/cancel", ['reason' => 'Clinic closed'])->assertSessionHas('success');

        $a->refresh();
        $this->assertSame(AppointmentStatus::Cancelled, $a->status);
        $this->assertSame($this->admin->id, $a->cancelled_by);
        $this->assertSame(1, $patient->notifications()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'appointment.cancelled_by_admin', 'auditable_id' => $a->id]);
    }

    public function test_admin_status_override_follows_the_state_machine_and_is_audited(): void
    {
        $a = app(BookingService::class)->book($this->patient(), $this->doctor(), $this->slot(3, '10:00'), ConsultationMode::Video);

        $this->post("/admin/appointments/{$a->id}/status", ['status' => 'completed'])->assertSessionHasErrors('reason');
        $this->post("/admin/appointments/{$a->id}/status", ['status' => 'pending_payment', 'reason' => 'oops'])->assertSessionHas('error');
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);

        $this->post("/admin/appointments/{$a->id}/status", ['status' => 'no_show', 'reason' => 'Patient never joined, per doctor'])->assertSessionHas('success');
        $this->assertSame(AppointmentStatus::NoShow, $a->fresh()->status);
        $log = AuditLog::where('action', 'appointment.status_override')->firstOrFail();
        $this->assertSame('confirmed', $log->old_values['status']);
        $this->assertSame('no_show', $log->new_values['status']);

        // Terminal appointments cannot be reopened, even by an admin.
        $this->post("/admin/appointments/{$a->id}/status", ['status' => 'confirmed', 'reason' => 'reopen'])->assertSessionHas('error');
        $this->assertSame(AppointmentStatus::NoShow, $a->fresh()->status);
    }

    public function test_manual_payment_and_refund_workflow(): void
    {
        app(SettingsService::class)->update(['payments_enabled' => true]);
        $patient = $this->patient();
        $a = app(BookingService::class)->book($patient, $this->doctor(), $this->slot(3, '10:00'), ConsultationMode::Video);
        $this->assertSame(AppointmentStatus::PendingPayment, $a->status);

        $this->get('/admin/payments')->assertOk()->assertSee($a->reference);
        $this->get("/admin/appointments/{$a->id}")->assertOk()->assertSee('Record payment received');

        $this->post("/admin/appointments/{$a->id}/mark-paid")->assertSessionHas('success');
        $a->refresh();
        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame('paid', $a->payment_status->value);
        $this->assertSame(1, $a->payments()->count());

        // Cancelling a paid booking queues a refund, tracked apart from the appointment status.
        app(BookingService::class)->cancel($a, $patient);
        $a->refresh();
        $this->assertSame('refund_pending', $a->payment_status->value);
        $this->get('/admin')->assertSee('Needs attention')->assertSee('refund due');

        $this->post("/admin/appointments/{$a->id}/mark-refunded")->assertSessionHas('success');
        $this->assertSame('refunded', $a->fresh()->payment_status->value);
        $this->assertSame(AppointmentStatus::Cancelled, $a->fresh()->status);

        $this->post("/admin/appointments/{$a->id}/mark-refunded")->assertSessionHas('error');
    }

    // --- settings, notifications, admins, audit -----------------------------

    public function test_settings_update_applies_to_new_bookings_and_is_audited(): void
    {
        $payload = array_merge(app(SettingsService::class)->all(), [
            'cancellation_deadline_hours' => 2, 'join_minutes_before' => 5, 'currency' => 'usd',
            'enabled_modes' => ['video'], 'payments_enabled' => null,
        ]);

        $this->put('/admin/settings', $payload)->assertSessionHas('success');

        $settings = app(SettingsService::class);
        $this->assertSame(2, $settings->int('cancellation_deadline_hours'));
        $this->assertSame(5, $settings->int('join_minutes_before'));
        $this->assertSame('USD', $settings->currency());
        $log = AuditLog::where('action', 'settings.updated')->firstOrFail();
        $this->assertSame(24, $log->old_values['cancellation_deadline_hours']);
        $this->assertSame(2, $log->new_values['cancellation_deadline_hours']);

        $this->getJson('/api/v1/config')->assertJsonPath('data.booking.cancellation_deadline_hours', 2);
    }

    public function test_settings_validation(): void
    {
        $this->put('/admin/settings', ['timezone' => 'Mars/Base', 'currency' => 'RUPEES', 'join_minutes_before' => 500, 'enabled_modes' => []])
            ->assertSessionHasErrors(['timezone', 'currency', 'join_minutes_before', 'enabled_modes']);
    }

    public function test_notification_template_editing_changes_the_email_wording(): void
    {
        $template = NotificationTemplate::where('key', 'booked')->firstOrFail();

        $this->put("/admin/notifications/templates/{$template->id}", ['subject' => 'Booked: {reference}', 'body' => 'Hi {recipient_name}, see you {when}.', 'is_active' => '1'])
            ->assertRedirect('/admin/notifications');

        $doctor = $this->doctor();
        $patient = $this->patient(['name' => 'Priya']);
        $a = app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
        $mail = (new \App\Notifications\AppointmentNotification('booked', $a))->toMail($patient);

        $this->assertSame("Booked: {$a->reference}", $mail->subject);
        $this->assertStringContainsString('Hi Priya, see you Thu, 5 Nov 2026', implode(' ', $mail->introLines));

        $this->get('/admin/notifications')->assertOk()->assertSee('Delivery log')->assertSee('Appointment booked');
    }

    public function test_admin_user_management_and_super_admin_protection(): void
    {
        $this->post('/admin/admins', ['name' => 'Ops Admin', 'email' => 'ops@example.com', 'password' => 'Temp-Password-1', 'hospital_id' => \Database\Factories\UserFactory::defaultHospitalId(), 'permissions' => ['reports.view', 'patients.view']])
            ->assertRedirect('/admin/admins');

        $ops = User::where('email', 'ops@example.com')->firstOrFail();
        $this->assertSame('admin', $ops->role->value);
        $this->assertFalse($ops->is_super_admin, 'UI can never create a super admin');
        $this->assertTrue($ops->must_change_password);
        $this->assertEqualsCanonicalizing(['reports.view', 'patients.view', 'view_reports', 'manage_patients'], $ops->permissionKeys());
        $this->assertSame(\Database\Factories\UserFactory::defaultHospitalId(), $ops->hospital_id);

        $this->post('/admin/admins', ['name' => 'Weak', 'email' => 'weak@example.com', 'password' => 'short'])->assertSessionHasErrors('password');
        $this->post('/admin/admins', ['name' => 'Bad', 'email' => 'bad@example.com', 'password' => 'Temp-Password-1', 'hospital_id' => \Database\Factories\UserFactory::defaultHospitalId(), 'permissions' => ['do_anything']])->assertSessionHasErrors('permissions.0');

        // A limited admin may not edit or deactivate the super admin, nor deactivate themselves.
        $limited = $this->admin(false);
        $limited->permissions()->attach(\App\Models\Permission::where('key', 'manage_admins')->pluck('id'));
        $this->actingAs($limited);
        $this->put("/admin/admins/{$this->admin->id}", ['name' => 'Taken Over', 'email' => 'owned@example.com'])->assertNotFound(); // a hospital admin cannot even see platform admins
        $this->post("/admin/admins/{$this->admin->id}/toggle")->assertNotFound();
        $this->post("/admin/admins/{$limited->id}/toggle")->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin)->post("/admin/admins/{$ops->id}/toggle")->assertSessionHas('success');
        $this->assertSame('inactive', $ops->fresh()->status->value);

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.created']);
    }

    public function test_audit_log_page_filters_and_hides_secrets(): void
    {
        $this->post('/admin/admins', ['name' => 'Ops', 'email' => 'ops2@example.com', 'password' => 'Temp-Password-9', 'hospital_id' => \Database\Factories\UserFactory::defaultHospitalId(), 'permissions' => []]);

        $html = $this->get('/admin/audit')->assertOk()->assertSee('admin.created')->getContent();
        $this->assertStringNotContainsString('Temp-Password-9', $html);
        $this->assertSame(0, AuditLog::where('new_values', 'like', '%Temp-Password-9%')->count());

        // The action dropdown always lists known actions, so look for the log *row*.
        $row = '<code class="rounded bg-slate-100 px-2 py-0.5 text-xs">admin.created</code>';
        $this->get('/admin/audit?action=admin')->assertOk()->assertSee($row, false);
        $this->get('/admin/audit?action=doctor')->assertOk()->assertDontSee($row, false)->assertSee('Nothing recorded yet');
    }
}
