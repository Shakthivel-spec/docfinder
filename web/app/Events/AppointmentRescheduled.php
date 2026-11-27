<?php

namespace App\Events;

use App\Models\Appointment;
use App\Models\User;

class AppointmentRescheduled extends AppointmentEvent
{
    public function __construct(Appointment $appointment, public readonly Appointment $previous, ?User $actor = null)
    {
        parent::__construct($appointment, $actor);
    }
}
