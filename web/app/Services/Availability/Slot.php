<?php

namespace App\Services\Availability;

use Carbon\CarbonImmutable;

/** A single grid slot for a doctor on a given day. Times are UTC instants. */
final readonly class Slot
{
    public const AVAILABLE = 'available';

    public const BOOKED = 'booked';

    /** In the past, inside the minimum-notice period, or beyond the advance-booking window. */
    public const UNAVAILABLE = 'unavailable';

    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $state,
    ) {}

    public function isAvailable(): bool
    {
        return $this->state === self::AVAILABLE;
    }

    public function toArray(string $timezone): array
    {
        return [
            'starts_at' => $this->startsAt->utc()->toIso8601String(),
            'ends_at' => $this->endsAt->utc()->toIso8601String(),
            'start_local' => $this->startsAt->setTimezone($timezone)->format('H:i'),
            'end_local' => $this->endsAt->setTimezone($timezone)->format('H:i'),
            'label' => $this->startsAt->setTimezone($timezone)->format('g:i A'),
            'available' => $this->isAvailable(),
            'state' => $this->state,
        ];
    }
}
