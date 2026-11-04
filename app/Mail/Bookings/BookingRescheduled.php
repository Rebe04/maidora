<?php

namespace App\Mail\Bookings;

use App\Models\Booking;
use Carbon\CarbonImmutable;

/** The booking moved (by the team or the customer), with an updated calendar file. */
class BookingRescheduled extends CustomerBookingMail
{
    public function __construct(Booking $booking, public CarbonImmutable $previousStart)
    {
        parent::__construct($booking);
    }

    protected function subjectLine(): string
    {
        return "Your clean has moved to {$this->booking->starts_at->format('D j M')}, {$this->booking->arrivalLabel()}";
    }

    protected function headline(?string $firstName): string
    {
        return 'Your booking has a new time'.($firstName ? ", {$firstName}" : '').'.';
    }

    protected function introText(): string
    {
        $from = $this->previousStart->setTimezone(config('app.timezone'));

        return "It was on {$from->format('l j F')}. The new time is below.";
    }

    protected function attachesCalendar(): bool
    {
        return $this->isConfirmed();
    }
}
