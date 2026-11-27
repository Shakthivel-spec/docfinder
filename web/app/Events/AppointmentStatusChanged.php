<?php

namespace App\Events;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;

class AppointmentStatusChanged extends AppointmentEvent
{
    public function __construct(Appointment $appointment, public readonly AppointmentStatus $from, ?User $actor = null)
    {
        parent::__construct($appointment, $actor);
    }
}
