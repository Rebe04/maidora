<?php

namespace App\Bookings;

use RuntimeException;

/** The chosen day and window has no free crew any more (someone else just booked it). */
final class SlotTaken extends RuntimeException
{
    public function __construct(string $message = 'That time was just taken. Please choose another.')
    {
        parent::__construct($message);
    }
}
