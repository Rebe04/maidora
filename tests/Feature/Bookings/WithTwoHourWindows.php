<?php

namespace Tests\Feature\Bookings;

use App\Support\Settings;

/**
 * The three two-hour windows (8–10 am, 10 am–12 pm, 12–2 pm) the scheduling tests were
 * written around. They test how slots are found, moved and labelled, not the defaults,
 * which changed to the client's 8–11 / 11–2 / 2–5 on 2026-12-21 (see BookingWindowsTest).
 */
trait WithTwoHourWindows
{
    protected function useTwoHourWindows(): void
    {
        Settings::set(['bookings.windows' => [
            ['key' => 'morning', 'label' => '8–10 am', 'start' => '08:00', 'end' => '10:00'],
            ['key' => 'midday', 'label' => '10 am–12 pm', 'start' => '10:00', 'end' => '12:00'],
            ['key' => 'afternoon', 'label' => '12–2 pm', 'start' => '12:00', 'end' => '14:00'],
        ]]);
    }
}
