<?php

namespace App\Listeners\Bookings;

use App\Bookings\BookingMailer;
use App\Enums\BookingStatus;
use App\Events\Bookings\BookingCreated;
use App\Mail\Bookings\BookingConfirmed;
use App\Mail\Bookings\BookingRequested;
use App\Mail\Bookings\TeamBookingMail;

/** A new booking: the customer hears it's requested or confirmed; the team hears about the website's. */
class SendBookingCreatedEmails
{
    public function handle(BookingCreated $event): void
    {
        $booking = $event->booking;
        $confirmed = $booking->status === BookingStatus::Confirmed;

        if ($event->by === 'customer') {
            BookingMailer::toTeam(new TeamBookingMail($booking, $confirmed ? 'booked' : 'requested'));
        }

        if ($event->notifyCustomer) {
            // The website's address is typed by a visitor: capped, like the forms' confirmations.
            BookingMailer::toCustomer($booking, $confirmed ? new BookingConfirmed($booking) : new BookingRequested($booking), limited: $event->by === 'customer');
        }
    }
}
