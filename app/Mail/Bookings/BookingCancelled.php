<?php

namespace App\Mail\Bookings;

/** The booking was cancelled (by the team or the customer); the calendar file removes it. */
class BookingCancelled extends CustomerBookingMail
{
    protected function subjectLine(): string
    {
        return "Your booking is cancelled ({$this->booking->reference})";
    }

    protected function headline(?string $firstName): string
    {
        return 'Your booking is cancelled'.($firstName ? ", {$firstName}" : '').'.';
    }

    protected function introText(): string
    {
        return $this->booking->cancelled_by === 'customer'
            ? 'As you asked, we’ve cancelled the clean below.'
            : 'We’ve cancelled the clean below.';
    }

    protected function note(): ?string
    {
        return 'Want to book another time? Just reply to this email.';
    }

    protected function attachesCalendar(): bool
    {
        return $this->booking->confirmed_at !== null;
    }
}
