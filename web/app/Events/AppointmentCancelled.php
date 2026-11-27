<?php

namespace App\Events;

use App\Models\Appointment;
use App\Models\User;

class AppointmentCancelled extends AppointmentEvent
{
    public function __construct(Appointment $appointment, ?User $actor = null, public readonly ?string $reason = null)
    {
        parent::__construct($appointment, $actor);
    }
}
