<?php

namespace App\Events\Bookings;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Foundation\Events\Dispatchable;

/** A booking was confirmed, declined, cancelled, completed or marked as a no-show. */
final class BookingStatusChanged
{
    use Dispatchable;

    /**
     * @param  'customer'|'team'|'system'  $by
     */
    public function __construct(
        public Booking $booking,
        public BookingStatus $from,
        public BookingStatus $to,
        public ?string $reason,
        public string $by,
        public bool $notifyCustomer = true,
    ) {}
}
