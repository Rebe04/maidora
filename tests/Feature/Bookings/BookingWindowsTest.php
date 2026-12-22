<?php

namespace Tests\Feature\Bookings;

use App\Bookings\BookingPlacer;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The client's three arrival windows (2026-12-21) and the migration that brings saved defaults up to date. */
class BookingWindowsTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = [
        ['key' => 'morning', 'label' => '8–10 am', 'start' => '08:00', 'end' => '10:00'],
        ['key' => 'midday', 'label' => '10 am–12 pm', 'start' => '10:00', 'end' => '12:00'],
        ['key' => 'afternoon', 'label' => '12–2 pm', 'start' => '12:00', 'end' => '14:00'],
    ];

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_21_000001_update_default_booking_windows.php');
    }

    public function test_the_defaults_are_the_clients_three_windows(): void
    {
        $this->assertSame([
            ['8–11 am', '08:00', '11:00'],
            ['11 am–2 pm', '11:00', '14:00'],
            ['2–5 pm', '14:00', '17:00'],
        ], array_map(fn (array $window) => [$window['label'], $window['start'], $window['end']], Settings::bookings()['windows']));
        // The keys stay, so bookings and regular cleans made before keep pointing at a window.
        $this->assertSame(['morning', 'midday', 'afternoon'], array_column(Settings::bookings()['windows'], 'key'));
    }

    public function test_an_exact_time_from_the_team_takes_the_window_it_falls_in(): void
    {
        $placer = BookingPlacer::forTeam();

        $this->assertSame(['morning', '8–11 am'], $placer->windowFor(CarbonImmutable::parse('2026-11-03 09:30')));
        $this->assertSame(['midday', '11 am–2 pm'], $placer->windowFor(CarbonImmutable::parse('2026-11-03 12:15')));
        $this->assertSame(['afternoon', '2–5 pm'], $placer->windowFor(CarbonImmutable::parse('2026-11-03 16:00')));
        $this->assertSame(['custom', 'Arriving 6:00 pm'], $placer->windowFor(CarbonImmutable::parse('2026-11-03 18:00')));
    }

    public function test_saved_old_defaults_are_replaced_and_back_again(): void
    {
        Settings::set(['bookings.windows' => self::OLD]);

        $this->migration()->up();
        $this->assertSame(Settings::DEFAULT_BOOKING_WINDOWS, Settings::get('bookings.windows'));

        $this->migration()->down();
        $this->assertSame(self::OLD, Settings::get('bookings.windows'));
    }

    public function test_windows_the_owner_set_up_are_left_alone(): void
    {
        $own = [['key' => 'early', 'label' => '7–9 am', 'start' => '07:00', 'end' => '09:00'], ...array_slice(self::OLD, 1)];
        Settings::set(['bookings.windows' => $own]);

        $this->migration()->up();

        $this->assertSame($own, Settings::get('bookings.windows'));
    }

    public function test_nothing_is_saved_when_no_windows_were(): void
    {
        $this->migration()->up();

        $this->assertNull(Settings::get('bookings.windows'));
        $this->assertSame(Settings::DEFAULT_BOOKING_WINDOWS, Settings::bookings()['windows']);
    }
}
