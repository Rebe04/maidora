<?php

namespace App\Events\Bookings;

use App\Models\Booking;
use Illuminate\Foundation\Events\Dispatchable;

/** A booking was made: by the customer on the website, or by the team (who may choose not to email the customer). */
final class BookingCreated
{
    use Dispatchable;

    /**
     * @param  'customer'|'team'  $by
     */
    public function __construct(
        public Booking $booking,
        public string $by,
        public bool $notifyCustomer = true,
    ) {}
}
