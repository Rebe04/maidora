<?php

namespace App\Listeners\Bookings;

use App\Bookings\BookingMailer;
use App\Enums\BookingStatus;
use App\Events\Bookings\BookingStatusChanged;
use App\Mail\Bookings\BookingCancelled;
use App\Mail\Bookings\BookingConfirmed;
use App\Mail\Bookings\BookingDeclined;
use App\Mail\Bookings\BookingThanks;
use App\Mail\Bookings\TeamBookingMail;
use App\Models\Booking;

/** Confirmed, declined, cancelled or completed: the email that goes with it. */
class SendBookingStatusEmails
{
    public function handle(BookingStatusChanged $event): void
    {
        $booking = $event->booking;
        $byCustomer = $event->by === 'customer';

        if ($byCustomer && $event->to === BookingStatus::Cancelled) {
            BookingMailer::toTeam(new TeamBookingMail($booking, 'cancelled'));
        }

        // The customer always hears back about what they did themselves.
        if (! $event->notifyCustomer && ! $byCustomer) {
            return;
        }

        $mail = match ($event->to) {
            BookingStatus::Confirmed => $event->from === BookingStatus::Pending ? new BookingConfirmed($booking) : null,
            BookingStatus::Declined => new BookingDeclined($booking, $event->reason),
            BookingStatus::Cancelled => new BookingCancelled($booking),
            // A no-show corrected to completed isn't a new clean to thank them for.
            BookingStatus::Completed => $event->from !== BookingStatus::NoShow && self::thanksFor($booking) ? new BookingThanks($booking) : null,
            default => null,
        };

        if ($mail !== null) {
            BookingMailer::toCustomer($booking, $mail);
        }
    }

    /** A one-off clean, or the first visit of a regular one: not a thank-you every week. */
    private static function thanksFor(Booking $booking): bool
    {
        if ($booking->series_id === null) {
            return true;
        }

        return ! Booking::query()
            ->where('series_id', $booking->series_id)
            ->whereKeyNot($booking->id)
            ->where('status', BookingStatus::Completed)
            ->exists();
    }
}
