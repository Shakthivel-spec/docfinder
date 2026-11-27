<?php

namespace App\Events;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A participant connected to the video room for the first time in this session (not a reconnect). */
class CallParticipantJoined
{
    use Dispatchable;

    public function __construct(public readonly Appointment $appointment, public readonly User $user) {}
}
