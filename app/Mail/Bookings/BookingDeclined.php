<?php

namespace App\Mail\Bookings;

use App\Models\Booking;

/** The team couldn't take the requested time; their reason (if any) is included. */
class BookingDeclined extends CustomerBookingMail
{
    public function __construct(Booking $booking, public ?string $reason = null)
    {
        parent::__construct($booking);
    }

    protected function subjectLine(): string
    {
        return "About your booking request ({$this->booking->reference})";
    }

    protected function headline(?string $firstName): string
    {
        return 'Sorry'.($firstName ? ", {$firstName}" : '').', we can’t take this booking.';
    }

    protected function introText(): string
    {
        return "We’re not able to clean on {$this->booking->starts_at->format('l j F')} ({$this->booking->arrivalLabel()}).";
    }

    protected function note(): ?string
    {
        $reason = $this->reason !== null && trim($this->reason) !== '' ? trim($this->reason)."\n\n" : '';

        return $reason.'Reply to this email and we’ll help you find another time.';
    }
}
