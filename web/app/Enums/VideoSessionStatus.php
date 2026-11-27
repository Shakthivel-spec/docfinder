<?php

namespace App\Enums;

enum VideoSessionStatus: string
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Ended = 'ended';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
