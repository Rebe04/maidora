<?php

namespace App\Bookings;

use RuntimeException;

/** The team chose a time that clashes with hours, time off or other jobs; the reasons say how. */
final class SlotConflict extends RuntimeException
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(public readonly array $reasons)
    {
        parent::__construct(implode(' ', $reasons));
    }
}
