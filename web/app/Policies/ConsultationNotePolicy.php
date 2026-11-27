<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Consultation notes are medical data: only the two people in the consultation can see them, and only the
 * authoring doctor can write. A stranger gets a 404 (not 403) so ids cannot be probed. Administrators have no
 * access through this policy either: they manage the platform, not the clinical record.
 */
class ConsultationNotePolicy
{
    /** The doctor of the appointment may start notes for it. */
    public function create(User $user, Appointment $appointment): Response
    {
        if (! $user->isDoctor() || $appointment->doctor_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    /** Doctor: always (including drafts). Patient: only their own, only once finalised. */
    public function view(User $user, ConsultationNote $note): Response
    {
        if ($user->isDoctor() && $note->doctor_id === $user->id) {
            return Response::allow();
        }
        if ($user->isPatient() && $note->patient_id === $user->id && $note->isFinal()) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function update(User $user, ConsultationNote $note): Response
    {
        if ($user->isDoctor() && $note->doctor_id === $user->id) {
            return Response::allow();
        }

        // A patient who can see the note gets an explicit refusal; everyone else a 404.
        return $this->view($user, $note)->allowed()
            ? Response::deny('Only the doctor who wrote these notes can edit them.')
            : Response::denyAsNotFound();
    }

    public function export(User $user, ConsultationNote $note): Response
    {
        return $this->view($user, $note);
    }
}
