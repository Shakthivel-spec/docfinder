<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clinical notes a doctor writes during (or right after) a video consultation.
     *
     * A "consultation" in this platform IS an appointment with its video session, so notes hang off the
     * appointment instead of introducing a parallel consultation entity: `appointment_id` is UNIQUE (one note per
     * consultation, which is also the database-level guard against duplicate submissions) and the consultation id
     * shown to users is the appointment reference. `video_session_id` links the call the notes were taken in.
     * doctor_id / patient_id are snapshots of the appointment's participants so access checks never need a join.
     */
    public function up(): void
    {
        Schema::create('consultation_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('video_session_id')->nullable()->constrained('video_sessions')->nullOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('users')->restrictOnDelete();

            $table->dateTime('consultation_date'); // UTC, copied from the appointment start

            $table->text('chief_complaints')->nullable();
            $table->text('symptoms')->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('clinical_observations')->nullable();
            $table->text('treatment_plan')->nullable();
            $table->json('prescribed_medicines')->nullable(); // [{name, dosage, frequency, duration, instructions}]
            $table->text('follow_up_instructions')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->text('additional_notes')->nullable();

            // draft = private to the doctor; final = visible to the patient and exportable by both.
            $table->string('status', 16)->default('draft');
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedSmallInteger('revision')->default(1);

            $table->timestamps();

            $table->index(['doctor_id', 'consultation_date']);
            $table->index(['patient_id', 'status', 'consultation_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_notes');
    }
};
