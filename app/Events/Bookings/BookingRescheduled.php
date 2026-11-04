<?php

namespace App\Events\Bookings;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/** A booking moved to another time (its new time is on the booking; `$from` is the old start). */
final class BookingRescheduled
{
    use Dispatchable;

    /**
     * @param  'customer'|'team'  $by
     */
    public function __construct(
        public Booking $booking,
        public CarbonImmutable $from,
        public string $by,
        public bool $notifyCustomer = true,
    ) {}
}
