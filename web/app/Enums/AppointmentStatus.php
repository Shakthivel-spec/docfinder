<?php

namespace App\Enums;

use App\Exceptions\BookingRuleException;

enum AppointmentStatus: string
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case Rescheduled = 'rescheduled';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Pending payment',
            self::Confirmed => 'Confirmed',
            self::Rescheduled => 'Rescheduled',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
            self::NoShow => 'No-show',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
        };
    }

    /** Tailwind colour family used for the status badge everywhere in the UI. */
    public function badge(): string
    {
        return match ($this) {
            self::PendingPayment => 'amber',
            self::Confirmed => 'sky',
            // Not teal: that is now the brand colour, and a status must not look like a brand element.
            self::InProgress => 'violet',
            self::Completed => 'emerald',
            self::NoShow => 'orange',
            self::Cancelled, self::Expired => 'rose',
            self::Rescheduled => 'slate',
        };
    }

    /**
     * Allowed transitions. The backend is the only place these are decided.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Confirmed, self::Cancelled, self::Expired],
            self::Confirmed => [self::InProgress, self::Completed, self::NoShow, self::Cancelled, self::Rescheduled],
            self::InProgress => [self::Completed, self::NoShow],
            default => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function assertCanTransitionTo(self $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw new BookingRuleException(
                'invalid_status_transition',
                "An appointment that is {$this->label()} cannot change to {$next->label()}."
            );
        }
    }

    /** Statuses that occupy the doctor's calendar slot. */
    public function holdsSlot(): bool
    {
        return in_array($this, self::slotHolding(), true);
    }

    /** @return list<self> */
    public static function slotHolding(): array
    {
        return [self::PendingPayment, self::Confirmed, self::InProgress, self::Completed];
    }

    /** @return list<self> */
    public static function upcoming(): array
    {
        return [self::PendingPayment, self::Confirmed, self::InProgress];
    }

    /** @return list<self> */
    public static function past(): array
    {
        return [self::Completed, self::NoShow, self::Cancelled, self::Expired, self::Rescheduled];
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
