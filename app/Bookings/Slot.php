<?php

namespace App\Bookings;

use Carbon\CarbonImmutable;

/** A concrete time a crew can do a job: who, and when they start and finish. */
final readonly class Slot
{
    public function __construct(
        public int $crewId,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}
}
