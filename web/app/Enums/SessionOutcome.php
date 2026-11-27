<?php

namespace App\Enums;

enum SessionOutcome: string
{
    case Completed = 'completed';
    case NoShow = 'no_show';
    case FollowUpRequired = 'follow_up_required';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::NoShow => 'No-show',
            self::FollowUpRequired => 'Follow-up required',
        };
    }

    /** The appointment status this outcome resolves to. */
    public function resultingStatus(): AppointmentStatus
    {
        return match ($this) {
            self::Completed, self::FollowUpRequired => AppointmentStatus::Completed,
            self::NoShow => AppointmentStatus::NoShow,
        };
    }
}
