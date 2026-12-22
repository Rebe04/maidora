<?php

namespace App\Mail\Bookings;

/** The customer asked for a time, or sent a website request; the team confirms it soon. */
class BookingRequested extends CustomerBookingMail
{
    protected function subjectLine(): string
    {
        return "We’ve got your booking request ({$this->booking->reference})";
    }

    protected function headline(?string $firstName): string
    {
        return 'Thanks'.($firstName ? ", {$firstName}" : '').'. We’ve got your request.';
    }

    protected function introText(): string
    {
        return $this->booking->hasPlaceholderTime()
            ? 'We’ll call you soon to agree the day, the time and your cleaner, then confirm your booking by email. Nothing is charged until the clean is done.'
            : 'We’ll check our teams’ schedule and confirm your booking soon. Nothing is charged until the clean is done.';
    }
}
