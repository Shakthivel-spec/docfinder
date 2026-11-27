<?php

namespace App\Events;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A video call was ended (by a participant's hang-up). Dispatched exactly once per call end. */
class CallEnded
{
    use Dispatchable;

    public function __construct(public readonly Appointment $appointment, public readonly User $endedBy) {}
}
