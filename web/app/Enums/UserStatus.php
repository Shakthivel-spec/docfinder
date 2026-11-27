<?php

namespace App\Enums;

enum UserStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    /** Doctor or patient added by an admin who has not set a password yet. */
    case Invited = 'invited';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Tailwind colour family for status badges (same contract as AppointmentStatus::badge()). */
    public function badge(): string
    {
        return match ($this) {
            self::Active => 'emerald',
            self::Inactive => 'rose',
            self::Invited => 'amber',
        };
    }

    public function canSignIn(): bool
    {
        return $this === self::Active;
    }
}
