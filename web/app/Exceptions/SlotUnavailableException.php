<?php

namespace App\Exceptions;

/** The requested slot is no longer bookable (HTTP 409 so clients can refresh slots). */
class SlotUnavailableException extends BookingRuleException
{
    public function __construct(string $message = 'That time slot is no longer available. Please choose another slot.')
    {
        parent::__construct('slot_unavailable', $message, 409);
    }
}
