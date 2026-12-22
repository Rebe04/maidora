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
        if ($this->booking->isRequest()) {
            return "Your clean is set for {$this->booking->starts_at->format('D j M')}, {$this->booking->arrivalLabel()}";
        }

        return "Your clean has moved to {$this->booking->starts_at->format('D j M')}, {$this->booking->arrivalLabel()}";
    }

    protected function headline(?string $firstName): string
    {
        if ($this->booking->isRequest()) {
            return 'Your clean has a day and time'.($firstName ? ", {$firstName}" : '').'.';
        }

        return 'Your booking has a new time'.($firstName ? ", {$firstName}" : '').'.';
    }

    protected function introText(): string
    {
        // A website request's old time was only where it waited: never mention it.
        if ($this->booking->isRequest()) {
            return 'Here are the day and time we agreed. We’ll confirm your booking soon.';
        }

        $from = $this->previousStart->setTimezone(config('app.timezone'));

        return "It was on {$from->format('l j F')}. The new time is below.";
    }

    protected function attachesCalendar(): bool
    {
        return $this->isConfirmed();
    }
}
