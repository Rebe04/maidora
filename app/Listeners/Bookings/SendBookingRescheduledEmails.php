<?php

namespace App\Listeners\Bookings;

use App\Bookings\BookingMailer;
use App\Events\Bookings\BookingRescheduled;
use App\Mail\Bookings\BookingRescheduled as BookingRescheduledMail;
use App\Mail\Bookings\TeamBookingMail;

/** A new time: the customer gets the details (and an updated calendar file); the team hears when the customer moved it. */
class SendBookingRescheduledEmails
{
    public function handle(BookingRescheduled $event): void
    {
        $byCustomer = $event->by === 'customer';

        if ($byCustomer) {
            BookingMailer::toTeam(new TeamBookingMail($event->booking, 'rescheduled', $event->from));
        }

        if ($event->notifyCustomer || $byCustomer) {
            BookingMailer::toCustomer($event->booking, new BookingRescheduledMail($event->booking, $event->from));
        }
    }
}
