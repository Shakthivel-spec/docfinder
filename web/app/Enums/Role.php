<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Doctor = 'doctor';
    case Patient = 'patient';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Named route a signed-in person lands on (web channel). Admins and doctors have a web portal; patients use the app. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Admin => 'admin.dashboard',
            self::Doctor => 'doctor.dashboard',
            self::Patient => 'patient.dashboard',
        };
    }
}
