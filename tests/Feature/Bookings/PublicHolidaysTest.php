<?php

namespace Tests\Feature\Bookings;

use App\Bookings\Availability;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicHolidaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 23 December 2026: Christmas is two days away.
        $this->travelTo(CarbonImmutable::parse('2026-12-23 08:00'));
    }

    public function test_holidays_close_the_whole_business_for_whole_days_and_loading_again_adds_nothing(): void
    {
        $holidays = require database_path('data/sa-public-holidays.php');

        $this->artisan('bookings:load-holidays')->assertSuccessful();

        $this->assertSame(count($holidays), TimeOff::query()->count());
        $christmas = TimeOff::query()->where('reason', 'Christmas Day')->orderBy('starts_at')->first();
        $this->assertNull($christmas->crew_id);
        // Midnight to midnight, Adelaide time, as the admin saves a whole day.
        $this->assertSame('2026-12-25 00:00 +10:30', $christmas->starts_at->format('Y-m-d H:i P'));
        $this->assertSame('2026-12-26 00:00 +10:30', $christmas->ends_at->format('Y-m-d H:i P'));

        $this->artisan('bookings:load-holidays')->expectsOutput('Added 0 public holidays.')->assertSuccessful();
        $this->assertSame(count($holidays), TimeOff::query()->count());

        // Nobody can book them.
        Crew::factory()->working('08:00', '16:00', [1, 2, 3, 4, 5, 6, 7])->create();
        $this->assertNull(Availability::make()->slot(CarbonImmutable::parse('2026-12-25'), 'morning', 120));
        $this->assertNotNull(Availability::make()->slot(CarbonImmutable::parse('2026-12-29'), 'morning', 120));
    }

    public function test_days_gone_by_and_days_already_closed_are_skipped_and_bookings_on_them_are_flagged(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-02 08:00'));
        TimeOff::query()->create(['crew_id' => null, 'starts_at' => '2027-01-26 00:00', 'ends_at' => '2027-01-27 00:00', 'reason' => 'Closed']);
        $booking = Booking::factory()->at(CarbonImmutable::parse('2027-03-08 09:00'))->create(['status' => BookingStatus::Confirmed]);

        $this->artisan('bookings:load-holidays')
            ->expectsOutput('Added 12 public holidays.')
            ->expectsOutput('1 booking falls on them and is marked “Needs attention”.')
            ->assertSuccessful();

        // 2026's are over and Australia Day was already closed by hand.
        $this->assertFalse(TimeOff::query()->where('starts_at', '<', '2027-01-01')->exists());
        $this->assertSame(['Closed'], TimeOff::query()->where('starts_at', '2027-01-26 00:00:00')->pluck('reason')->all());
        $this->assertTrue($booking->fresh()->needs_attention);
        $this->assertSame('The business is closed: Adelaide Cup Day.', $booking->fresh()->attention_reason);
    }
}
