<?php

namespace App\Enums;

/** Where a booking stands. Only pending and confirmed bookings keep their time blocked. */
enum BookingStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Completed => 'Completed',
            self::Declined => 'Declined',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
        };
    }

    /** Whether the booking keeps its crew's time blocked. */
    public function holdsSlot(): bool
    {
        return in_array($this, self::holding(), true);
    }

    /** @return list<self> */
    public static function holding(): array
    {
        return [self::Pending, self::Confirmed];
    }

    /**
     * The statuses the team can move a booking to from this one. Completed and
     * no-show can be swapped to correct a mistake; declined and cancelled are final.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Declined, self::Cancelled],
            self::Confirmed => [self::Completed, self::NoShow, self::Cancelled],
            self::Completed => [self::NoShow],
            self::NoShow => [self::Completed],
            self::Declined, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->next(), true);
    }
}
