<?php

namespace App\Mail\Bookings;

/** The booking is confirmed, with a calendar invite. */
class BookingConfirmed extends CustomerBookingMail
{
    protected function subjectLine(): string
    {
        return "Your clean is booked: {$this->booking->starts_at->format('D j M')}, {$this->booking->arrivalLabel()}";
    }

    protected function headline(?string $firstName): string
    {
        return 'You’re booked in'.($firstName ? ", {$firstName}" : '').'.';
    }

    protected function introText(): string
    {
        return "Our team will arrive {$this->booking->arrivalPhrase()} on {$this->booking->starts_at->format('l j F')}. Add it to your calendar with the attached file.";
    }

    protected function note(): ?string
    {
        return 'Please make sure we can get in on the day. If you need to tell us about access, parking or pets, just reply to this email.';
    }

    protected function attachesCalendar(): bool
    {
        return true;
    }
}
