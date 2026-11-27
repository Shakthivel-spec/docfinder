<?php

namespace App\Events;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base for domain events raised by BookingService AFTER its database transaction commits.
 * Notification listeners are attached in AppServiceProvider.
 */
abstract class AppointmentEvent
{
    use Dispatchable;

    public function __construct(public readonly Appointment $appointment, public readonly ?User $actor = null) {}
}
