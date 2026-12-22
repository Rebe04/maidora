<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * The client's three arrival windows (2026-12-21): 8–11 am, 11 am–2 pm and 2–5 pm.
 * The defaults changed in `Settings::DEFAULT_BOOKING_WINDOWS`; windows saved from the
 * admin are only replaced while they are still the old defaults, so any the owner
 * set up themselves are left alone. Bookings keep the label they were made with.
 */
return new class extends Migration
{
    /** The defaults before 2026-12-21. */
    public const OLD_WINDOWS = [
        ['key' => 'morning', 'label' => '8–10 am', 'start' => '08:00', 'end' => '10:00'],
        ['key' => 'midday', 'label' => '10 am–12 pm', 'start' => '10:00', 'end' => '12:00'],
        ['key' => 'afternoon', 'label' => '12–2 pm', 'start' => '12:00', 'end' => '14:00'],
    ];

    public function up(): void
    {
        $this->swap(self::OLD_WINDOWS, Settings::DEFAULT_BOOKING_WINDOWS);
    }

    public function down(): void
    {
        $this->swap(Settings::DEFAULT_BOOKING_WINDOWS, self::OLD_WINDOWS);
    }

    /**
     * @param  list<array<string, string>>  $from
     * @param  list<array<string, string>>  $to
     */
    private function swap(array $from, array $to): void
    {
        if (Settings::get('bookings.windows') === $from) {
            Settings::set(['bookings.windows' => $to]);
        }
    }
};
