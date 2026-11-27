<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Resource-level authorisation. A user who is not a participant gets a 404, not a 403,
 * so appointment ids cannot be probed (IDOR).
 */
class AppointmentPolicy
{
    private function participant(User $user, Appointment $appointment): bool
    {
        return $appointment->patient_id === $user->id || $appointment->doctor_id === $user->id;
    }

    public function view(User $user, Appointment $appointment): Response
    {
        if ($user->isAdmin() || $this->participant($user, $appointment)) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function cancel(User $user, Appointment $appointment): Response
    {
        return $this->view($user, $appointment);
    }

    /** Patients (own bookings) and admins. Doctors may not reschedule. */
    public function reschedule(User $user, Appointment $appointment): Response
    {
        if ($user->isAdmin() || $appointment->patient_id === $user->id) {
            return Response::allow();
        }

        return $appointment->doctor_id === $user->id
            ? Response::deny('Doctors cannot reschedule appointments.')
            : Response::denyAsNotFound();
    }

    public function join(User $user, Appointment $appointment): Response
    {
        return $this->participant($user, $appointment) ? Response::allow() : Response::denyAsNotFound();
    }

    public function recordOutcome(User $user, Appointment $appointment): Response
    {
        if ($user->isAdmin() || $appointment->doctor_id === $user->id) {
            return Response::allow();
        }

        return $appointment->patient_id === $user->id
            ? Response::deny('Only the doctor can record the session outcome.')
            : Response::denyAsNotFound();
    }
}
