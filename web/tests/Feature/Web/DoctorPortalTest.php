<?php

namespace Tests\Feature\Web;

use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Doctors sign in on the web too: their own schedule, notes and availability, and nothing of anyone else's. */
class DoctorPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $patient;

    private Appointment $appointment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
        $this->doctor = $this->doctor();
        $this->patient = $this->patient();
        $this->appointment = $this->book($this->patient, $this->doctor, 1, '10:00');
    }

    private function book(User $patient, User $doctor, int $days, string $hm): Appointment
    {
        return app(BookingService::class)->book($patient, $doctor, $this->slot($days, $hm), ConsultationMode::Video);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function notePayload(array $over = []): array
    {
        return array_merge([
            'status' => 'final', 'chief_complaints' => 'Fever for 3 days', 'diagnosis' => 'Viral fever',
            'treatment_plan' => 'Rest and fluids',
            'prescribed_medicines' => [['name' => 'Paracetamol', 'dosage' => '500 mg']],
        ], $over);
    }

    public function test_a_doctor_signs_in_at_the_staff_login_and_lands_on_the_doctor_dashboard(): void
    {
        $doctor = $this->doctor(['name' => 'Dr Web']);
        $doctor->forceFill(['password' => 'Secret12345', 'must_change_password' => false])->save();

        $this->post('/doctor/login', ['email' => $doctor->email, 'password' => 'Secret12345'])->assertRedirect('/doctor');
        $this->get('/doctor')->assertOk()->assertSee('Welcome');
    }

    public function test_patients_cannot_sign_in_on_the_web_and_cannot_reach_the_doctor_area(): void
    {
        $this->patient->forceFill(['password' => 'Secret12345'])->save();
        $this->post('/admin/login', ['email' => $this->patient->email, 'password' => 'Secret12345'])->assertSessionHasErrors();

        $this->as($this->patient)->get('/doctor')->assertForbidden();
        $this->as($this->patient)->get('/doctor/appointments')->assertForbidden();
    }

    public function test_admins_do_not_use_the_doctor_area_and_doctors_do_not_use_the_admin_console(): void
    {
        $this->as($this->admin())->get('/doctor')->assertForbidden();
        $this->as($this->doctor)->get('/admin')->assertForbidden();
    }

    public function test_dashboard_and_pages_render_with_the_doctors_own_appointments(): void
    {
        $this->as($this->doctor);
        $this->get('/doctor')->assertOk()->assertSee('Upcoming');
        $this->get('/doctor/appointments')->assertOk()->assertSee($this->patient->name);
        $this->get('/doctor/appointments?scope=all&status=confirmed&q='.urlencode($this->patient->name))->assertOk()->assertSee($this->appointment->reference);
        $this->get("/doctor/appointments/{$this->appointment->id}")->assertOk()->assertSee('Video consultation')->assertSee($this->appointment->reference);
        $this->get('/doctor/reports')->assertOk();
        $this->get('/doctor/inbox')->assertOk();
    }

    public function test_another_doctors_appointment_is_a_404(): void
    {
        $other = $this->doctor();
        $theirs = $this->book($this->patient(), $other, 1, '11:00');

        $this->as($this->doctor);
        $this->get("/doctor/appointments/{$theirs->id}")->assertNotFound();
        $this->post("/doctor/appointments/{$theirs->id}/cancel", ['reason' => 'x'])->assertNotFound();
        $this->post("/doctor/appointments/{$theirs->id}/outcome", ['outcome' => 'completed'])->assertNotFound();
        $this->get("/doctor/appointments/{$theirs->id}/notes")->assertNotFound();
        $this->assertSame('confirmed', $theirs->fresh()->status->value);
    }

    public function test_doctor_cancels_an_appointment_and_the_patient_is_told(): void
    {
        $this->as($this->doctor)->post("/doctor/appointments/{$this->appointment->id}/cancel", ['reason' => 'Emergency surgery'])->assertSessionHas('success');

        $this->assertSame('cancelled', $this->appointment->fresh()->status->value);
        $this->assertTrue($this->patient->notifications()->exists());
        $this->as($this->doctor)->post("/doctor/appointments/{$this->appointment->id}/cancel", [])->assertSessionHasErrors('reason');
    }

    public function test_doctor_records_the_outcome_during_the_consultation(): void
    {
        CarbonImmutable::setTestNow($this->slot(1, '10:10'));

        $this->as($this->doctor)->post("/doctor/appointments/{$this->appointment->id}/outcome", ['outcome' => 'completed', 'note' => 'All good'])->assertSessionHas('success');

        $a = $this->appointment->fresh();
        $this->assertSame('completed', $a->status->value);
        $this->assertSame('All good', $a->session_note);
    }

    public function test_notes_are_written_edited_and_exported_by_their_doctor_only(): void
    {
        CarbonImmutable::setTestNow($this->slot(1, '10:10'));
        $this->as($this->doctor);

        $this->get("/doctor/appointments/{$this->appointment->id}/notes")->assertOk()->assertSee('Chief complaints');
        $response = $this->post("/doctor/appointments/{$this->appointment->id}/notes", $this->notePayload());
        $note = ConsultationNote::where('appointment_id', $this->appointment->id)->firstOrFail();
        $response->assertRedirect("/doctor/reports/{$note->id}");

        $this->get("/doctor/reports/{$note->id}")->assertOk()->assertSee('Viral fever')->assertSee('Paracetamol');
        $this->get('/doctor/reports')->assertOk()->assertSee($this->patient->name);
        $this->patch("/doctor/notes/{$note->id}", $this->notePayload(['diagnosis' => 'Bacterial fever']))->assertRedirect();
        $this->assertSame('Bacterial fever', $note->fresh()->diagnosis);
        $this->get("/doctor/reports/{$note->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Another doctor and the patient cannot read, edit or export it.
        foreach ([$this->doctor(), $this->patient] as $outsider) {
            $this->as($outsider);
            foreach ([$this->get("/doctor/reports/{$note->id}"), $this->get("/doctor/reports/{$note->id}/pdf"), $this->patch("/doctor/notes/{$note->id}", $this->notePayload())] as $r) {
                $this->assertContains($r->getStatusCode(), [403, 404], "an outsider must never reach another doctor's note");
            }
        }
    }

    public function test_notes_validation_errors_come_back_on_the_form(): void
    {
        CarbonImmutable::setTestNow($this->slot(1, '10:10'));

        $this->as($this->doctor)->from("/doctor/appointments/{$this->appointment->id}/notes")
            ->post("/doctor/appointments/{$this->appointment->id}/notes", ['status' => 'final'])
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('consultation_notes', 0);
    }

    public function test_availability_is_editable_only_when_the_hospital_allows_it(): void
    {
        $this->doctor->doctorProfile->update(['can_manage_availability' => true]);
        $this->as($this->doctor)->get('/doctor/availability')->assertOk()->assertSee('availability');

        $locked = $this->doctor(['can_manage_availability' => false]);
        $this->as($locked)->get('/doctor/availability')->assertForbidden();
        $this->as($locked)->put('/doctor/availability', ['hours' => []])->assertForbidden();
        $this->as($locked)->post('/doctor/time-off', ['from_date' => '2026-12-01', 'to_date' => '2026-12-02'])->assertForbidden();
    }

    public function test_doctor_can_add_and_remove_time_off_when_allowed(): void
    {
        $this->doctor->doctorProfile->update(['can_manage_availability' => true]);
        $this->as($this->doctor)->post('/doctor/time-off', ['from_date' => '2026-12-01', 'to_date' => '2026-12-02', 'reason' => 'Conference'])->assertSessionHas('success');

        $entry = $this->doctor->unavailableDates()->firstOrFail();
        $this->as($this->doctor)->delete("/doctor/time-off/{$entry->id}")->assertSessionHas('success');
        $this->assertSame(0, $this->doctor->unavailableDates()->count());
    }

    public function test_inbox_read_all_and_clear_all_work_for_doctors(): void
    {
        $this->as($this->doctor)->get('/doctor/inbox')->assertOk();
        $this->as($this->doctor)->post('/doctor/inbox/read-all')->assertRedirect();
        $this->as($this->doctor)->delete('/doctor/inbox')->assertRedirect();
        $this->assertSame(0, $this->doctor->notifications()->count());
    }
}
