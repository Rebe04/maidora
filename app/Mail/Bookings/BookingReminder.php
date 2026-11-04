<?php

namespace App\Mail\Bookings;

use App\Enums\BookingStatus;

/** A day or two before: the time, the address and how to change it while there's still time. */
class BookingReminder extends CustomerBookingMail
{
    /** Read again when the queue gets to it: a booking cancelled or moved meanwhile gets no "see you soon". */
    public function send($mailer)
    {
        $booking = $this->booking->fresh();
        if ($booking === null || $booking->status !== BookingStatus::Confirmed || $booking->starts_at->isPast() || $booking->reminder_sent_at === null) {
            return null;
        }
        $this->booking = $booking;

        return parent::send($mailer);
    }

    protected function subjectLine(): string
    {
        return "Reminder: your clean on {$this->booking->starts_at->format('l j F')}, {$this->booking->arrivalLabel()}";
    }

    protected function headline(?string $firstName): string
    {
        return 'See you soon'.($firstName ? ", {$firstName}" : '').'.';
    }

    protected function introText(): string
    {
        return "Our team will arrive {$this->booking->arrivalPhrase()} on {$this->booking->starts_at->format('l j F')}.";
    }

    protected function note(): ?string
    {
        return 'Please make sure we can get in, and let us know about anything new: access, parking or pets. Just reply to this email.';
    }
}
