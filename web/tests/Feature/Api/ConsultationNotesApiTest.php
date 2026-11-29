<?php

namespace Tests\Feature\Api;

use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConsultationNotesApiTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $patient;

    private Appointment $appointment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->doctor = $this->doctor();
        $this->patient = $this->patient();
        $this->appointment = $this->bookFor($this->patient, $this->doctor, 1, '10:00');
        // The consultation is under way: inside the join window.
        CarbonImmutable::setTestNow($this->slot(1, '10:05'));
    }

    private function bookFor(User $patient, User $doctor, int $days, string $hm): Appointment
    {
        return app(BookingService::class)->book($patient, $doctor, $this->slot($days, $hm), ConsultationMode::Video);
    }

    private function as(User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'status' => 'final',
            'chief_complaints' => 'Fever and sore throat for 3 days',
            'symptoms' => 'Fever 101F, cough',
            'diagnosis' => 'Acute viral pharyngitis',
            'clinical_observations' => 'Throat congested, no exudate',
            'treatment_plan' => 'Rest, fluids, paracetamol',
            'prescribed_medicines' => [
                ['name' => 'Paracetamol', 'dosage' => '500 mg', 'frequency' => 'Thrice daily', 'duration' => '3 days', 'instructions' => 'After food'],
                ['name' => 'Cetirizine', 'dosage' => '10 mg'],
            ],
            'follow_up_instructions' => 'Return if fever persists beyond 3 days',
            'follow_up_date' => $this->slot(5, '10:00')->setTimezone('Asia/Kolkata')->format('Y-m-d'),
            'additional_notes' => 'Advised steam inhalation',
        ], $over);
    }

    private function create(array $over = []): ConsultationNote
    {
        $this->as($this->doctor);
        $id = $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", $this->payload($over))
            ->assertCreated()->json('data.id');

        return ConsultationNote::findOrFail($id);
    }

    public function test_doctor_saves_complete_notes_tied_to_the_appointment(): void
    {
        $this->as($this->doctor);
        $res = $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.consultation_id', $this->appointment->reference)
            ->assertJsonPath('data.status', 'final')
            ->assertJsonPath('data.diagnosis', 'Acute viral pharyngitis')
            ->assertJsonPath('data.prescribed_medicines.0.name', 'Paracetamol')
            ->assertJsonPath('data.patient.name', $this->patient->name)
            ->assertJsonPath('data.can_edit', true);

        $this->assertDatabaseHas('consultation_notes', [
            'id' => $res->json('data.id'),
            'appointment_id' => $this->appointment->id,
            'doctor_id' => $this->doctor->id,
            'patient_id' => $this->patient->id,
            'status' => 'final',
        ]);
        $this->assertEquals($this->appointment->starts_at, ConsultationNote::first()->consultation_date);
        $this->assertNotNull(ConsultationNote::first()->finalized_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'consultation_note.created']);
    }

    public function test_final_notes_require_complaints_and_diagnosis_and_named_medicines(): void
    {
        $this->as($this->doctor);
        $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", [
            'status' => 'final', 'prescribed_medicines' => [['dosage' => '5 mg']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['chief_complaints', 'diagnosis', 'prescribed_medicines.0.name']);

        $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", $this->payload([
            'follow_up_date' => '2020-01-01',
        ]))->assertUnprocessable()->assertJsonValidationErrors('follow_up_date');

        $this->assertDatabaseCount('consultation_notes', 0);
    }

    public function test_a_draft_needs_only_some_content_and_stays_private_to_the_doctor(): void
    {
        $this->as($this->doctor);
        $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", ['status' => 'draft'])
            ->assertUnprocessable()->assertJsonValidationErrors('chief_complaints');

        $id = $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", ['status' => 'draft', 'symptoms' => 'Headache'])
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->assertNull(ConsultationNote::find($id)->finalized_at);

        $this->getJson("/api/v1/doctor/notes/{$id}")->assertOk();

        $this->as($this->patient);
        $this->getJson("/api/v1/notes/{$id}")->assertNotFound();
        $this->getJson('/api/v1/notes')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_duplicate_submission_cannot_create_a_second_note(): void
    {
        $first = $this->create();

        $this->as($this->doctor);
        $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", $this->payload())
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'note_exists')
            ->assertJsonPath('error.id', $first->id);

        $this->assertDatabaseCount('consultation_notes', 1);
    }

    public function test_the_authoring_doctor_can_edit_and_a_final_note_cannot_go_back_to_draft(): void
    {
        $note = $this->create(['status' => 'draft']);

        $this->patchJson("/api/v1/doctor/notes/{$note->id}", ['status' => 'final', 'chief_complaints' => 'Cough', 'diagnosis' => 'Bronchitis'])
            ->assertOk()->assertJsonPath('data.status', 'final')->assertJsonPath('data.revision', 2);

        // Once final, edits are held to the final standard...
        $this->patchJson("/api/v1/doctor/notes/{$note->id}", ['diagnosis' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('diagnosis');

        // ...and it cannot be withdrawn into a draft.
        $this->patchJson("/api/v1/doctor/notes/{$note->id}", ['status' => 'draft'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'note_finalised');

        $this->patchJson("/api/v1/doctor/notes/{$note->id}", ['treatment_plan' => 'Steam inhalation'])
            ->assertOk()->assertJsonPath('data.treatment_plan', 'Steam inhalation')->assertJsonPath('data.revision', 3);
        $this->assertSame('Bronchitis', $note->fresh()->diagnosis);
    }

    public function test_other_doctors_and_patients_cannot_read_write_or_export(): void
    {
        $note = $this->create();
        $otherDoctor = $this->doctor();
        $otherPatient = $this->patient();

        // Another doctor: cannot create for, read, edit or export someone else's consultation.
        $this->as($otherDoctor);
        $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", $this->payload())->assertNotFound();
        $this->getJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes")->assertNotFound();
        $this->getJson("/api/v1/doctor/notes/{$note->id}")->assertNotFound();
        $this->patchJson("/api/v1/doctor/notes/{$note->id}", ['diagnosis' => 'Hacked'])->assertNotFound();
        $this->getJson("/api/v1/doctor/notes/{$note->id}/pdf")->assertNotFound();
        $this->getJson('/api/v1/doctor/notes')->assertOk()->assertJsonCount(0, 'data');

        // Another patient sees nothing.
        $this->as($otherPatient);
        $this->getJson("/api/v1/notes/{$note->id}")->assertNotFound();
        $this->getJson("/api/v1/notes/{$note->id}/pdf")->assertNotFound();
        $this->getJson('/api/v1/notes')->assertOk()->assertJsonCount(0, 'data');

        // The patient of the consultation can read but never write, and the doctor-only routes are role-gated.
        $this->as($this->patient);
        $this->getJson("/api/v1/notes/{$note->id}")->assertOk()->assertJsonPath('data.can_edit', false);
        $this->patchJson("/api/v1/doctor/notes/{$note->id}", ['diagnosis' => 'x'])->assertForbidden();
        $this->postJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes", $this->payload())->assertForbidden();

        // Administrators have no route into the clinical record.
        $this->as($this->admin());
        $this->getJson("/api/v1/notes/{$note->id}")->assertForbidden();
        $this->getJson("/api/v1/doctor/notes/{$note->id}")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/notes/{$note->id}")->assertUnauthorized();
        $this->assertSame('Acute viral pharyngitis', $note->fresh()->diagnosis);
    }

    public function test_notes_cannot_be_started_for_cancelled_or_not_yet_open_consultations(): void
    {
        $future = $this->bookFor($this->patient, $this->doctor, 4, '11:00');
        $this->as($this->doctor);
        $this->postJson("/api/v1/doctor/appointments/{$future->id}/notes", $this->payload())
            ->assertUnprocessable()->assertJsonPath('error.code', 'notes_unavailable');
        $this->getJson("/api/v1/doctor/appointments/{$future->id}/notes")
            ->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.can_write', false);

        $this->getJson("/api/v1/doctor/appointments/{$this->appointment->id}/notes")
            ->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.can_write', true);
    }

    public function test_history_is_scoped_filtered_searched_and_sorted(): void
    {
        $older = $this->create(['diagnosis' => 'Migraine']);                    // tomorrow 10:00
        $other = $this->patient(['name' => 'Zed Zebra']);
        $second = $this->bookFor($other, $this->doctor, 3, '12:00');
        CarbonImmutable::setTestNow($this->slot(3, '12:05'));
        $this->as($this->doctor);
        $newerId = $this->postJson("/api/v1/doctor/appointments/{$second->id}/notes", $this->payload(['diagnosis' => 'Asthma', 'follow_up_date' => null]))
            ->assertCreated()->json('data.id');

        // Doctor: both, newest first by default; oldest first on request.
        $this->getJson('/api/v1/doctor/notes')->assertOk()->assertJsonPath('data.0.id', $newerId)->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/doctor/notes?sort=oldest')->assertJsonPath('data.0.id', $older->id);

        // Search the patient's name, the diagnosis and the reference.
        $this->getJson('/api/v1/doctor/notes?q=Zebra')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $newerId);
        $this->getJson('/api/v1/doctor/notes?q=Migraine')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $older->id);
        $this->getJson('/api/v1/doctor/notes?q='.$second->reference)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/doctor/notes?q=%25')->assertJsonCount(0, 'data'); // wildcard characters are literal

        // Date filters: "today" is 2026-11-05 here (the clock is at the 3rd appointment), the week/month contain both.
        $this->getJson('/api/v1/doctor/notes?period=today')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $newerId);
        $this->getJson('/api/v1/doctor/notes?period=month')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/doctor/notes?from=2026-11-03&to=2026-11-03')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $older->id);
        $this->getJson('/api/v1/doctor/notes?from=2026-12-01')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/doctor/notes?from=2026-11-09&to=2026-11-01')->assertUnprocessable();

        // Patient: only their own, and they can search by doctor name.
        $this->as($this->patient);
        $this->getJson('/api/v1/notes')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $older->id);
        $this->getJson('/api/v1/notes?q='.urlencode($this->doctor->name))->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/notes?q=NobodyHere')->assertJsonCount(0, 'data');
    }

    public function test_both_participants_download_the_complete_report_as_a_pdf(): void
    {
        $note = $this->create(['additional_notes' => 'UNIQUE-ADDITIONAL-MARKER '.str_repeat('long text ', 400)]);
        $expected = 'Consultation_Report_'.preg_replace('/[^A-Za-z0-9]+/', '', $this->patient->name).'_'.$note->consultationDateLocal()->format('Y-m-d').'.pdf';

        foreach ([[$this->doctor, "/api/v1/doctor/notes/{$note->id}/pdf"], [$this->patient, "/api/v1/notes/{$note->id}/pdf"]] as [$user, $url]) {
            $this->as($user);
            $res = $this->get($url, ['Accept' => 'application/pdf'])->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->assertStringContainsString('filename="'.$expected.'"', $res->headers->get('Content-Disposition'));
            $body = $res->getContent();
            $this->assertStringStartsWith('%PDF-', $body);
            $this->assertGreaterThan(5000, strlen($body));
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'consultation_note.exported']);
    }

    public function test_the_pdf_view_contains_every_saved_field(): void
    {
        $note = $this->create();
        $html = view('pdf.consultation-report', [
            'note' => $note->load(['doctor.doctorProfile.specialty', 'patient.customerProfile', 'appointment']),
            'date' => $note->consultationDateLocal(), 'doctorProfile' => $note->doctor->doctorProfile,
            'patientProfile' => $note->patient->customerProfile, 'generatedAt' => now(), 'timezone' => 'Asia/Kolkata', 'appName' => 'Doctor Around',
        ])->render();

        foreach (['Fever and sore throat for 3 days', 'Fever 101F, cough', 'Acute viral pharyngitis', 'Throat congested, no exudate',
            'Rest, fluids, paracetamol', 'Paracetamol', '500 mg', 'Thrice daily', 'Cetirizine', 'Return if fever persists', 'Advised steam inhalation',
            $this->appointment->reference, $this->patient->name, 'Generated on'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
    }
}
