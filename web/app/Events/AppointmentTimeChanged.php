<?php

namespace App\Events;

use App\Models\Appointment;
use App\Models\AppointmentTimeChange;
use App\Models\User;

/** A Super Admin moved an appointment to another time (same appointment, same reference). Raised after the change committed. */
class AppointmentTimeChanged extends AppointmentEvent
{
    public function __construct(Appointment $appointment, public readonly AppointmentTimeChange $change, ?User $actor = null)
    {
        parent::__construct($appointment, $actor);
    }
}
