<?php

namespace App\Http\Resources;

use App\Models\ConsultationNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A consultation note as one of its two participants sees it. It always carries the COMPLETE note (the app's
 * detail screen and the PDF must never be shorter than what was saved); list endpoints add the same fields.
 *
 * @mixin ConsultationNote
 */
class ConsultationNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $appointment = $this->appointment;
        $doctorProfile = $this->doctor->doctorProfile;
        $patientProfile = $this->patient->customerProfile;
        $age = $patientProfile?->date_of_birth?->age;

        return [
            'id' => $this->id,
            // The consultation id people see is the appointment reference (a consultation is an appointment).
            'consultation_id' => $appointment->reference,
            'appointment_id' => $this->appointment_id,
            'status' => $this->status,
            'revision' => $this->revision,
            'consultation_date' => $this->consultation_date->utc()->toIso8601String(),
            'consultation_date_local' => $this->consultationDateLocal()->format('Y-m-d H:i'),
            'duration_minutes' => $appointment->duration_minutes,

            'doctor' => [
                'id' => $this->doctor_id,
                'name' => $doctorProfile?->displayName() ?? $this->doctor->name,
                'specialty' => $doctorProfile?->specialty?->name,
                'qualifications' => $doctorProfile?->qualifications,
                'photo_url' => $this->doctor->photoUrl(),
                'license_number' => $doctorProfile?->license_number,
            ],
            // Name, age and gender only: contact details never travel with a clinical record.
            'patient' => [
                'id' => $this->patient_id,
                'name' => $this->patient->name,
                'photo_url' => $this->patient->photoUrl(),
                'age' => $age,
                'gender' => $patientProfile?->gender,
            ],

            'chief_complaints' => $this->chief_complaints,
            'symptoms' => $this->symptoms,
            'diagnosis' => $this->diagnosis,
            'clinical_observations' => $this->clinical_observations,
            'treatment_plan' => $this->treatment_plan,
            'prescribed_medicines' => $this->prescribed_medicines ?? [],
            'follow_up_instructions' => $this->follow_up_instructions,
            'follow_up_date' => $this->follow_up_date?->format('Y-m-d'),
            'additional_notes' => $this->additional_notes,

            'can_edit' => $viewer->isDoctor() && $this->doctor_id === $viewer->id,
            'finalized_at' => $this->finalized_at?->utc()->toIso8601String(),
            'created_at' => $this->created_at->utc()->toIso8601String(),
            'updated_at' => $this->updated_at->utc()->toIso8601String(),
        ];
    }
}
