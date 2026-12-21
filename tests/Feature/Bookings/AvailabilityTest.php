<?php

namespace Tests\Feature\Bookings;

use App\Bookings\Availability;
use App\Bookings\BookingDraft;
use App\Bookings\BookingPlacer;
use App\Bookings\BookingQuote;
use App\Bookings\SlotTaken;
use App\Enums\BookingFrequency;
use App\Enums\BookingStatus;
use App\Models\Address;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\Customer;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Models\TimeOff;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;
    use WithTwoHourWindows;

    private const TUESDAY = '2026-11-03';

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 8 am in Adelaide. Default notice: 24 hours, buffer: 30 minutes.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        $this->useTwoHourWindows();
    }

    public function test_free_windows_follow_the_crews_working_hours(): void
    {
        Crew::factory()->working('08:00', '16:00')->create();

        $days = Availability::make()->days(CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-08'), 180);

        // Today is inside the 24-hour notice; Tuesday 8 am is exactly 24 hours away.
        $this->assertSame(['morning' => false, 'midday' => false, 'afternoon' => false], $days['2026-11-02']);
        $this->assertSame(['morning' => true, 'midday' => true, 'afternoon' => true], $days[self::TUESDAY]);
        $this->assertSame(['morning' => false, 'midday' => false, 'afternoon' => false], $days['2026-11-07']);
        $this->assertSame(['morning' => false, 'midday' => false, 'afternoon' => false], $days['2026-11-08']);

        // A 6-hour job must finish by 4 pm: starting at 10 am at the latest.
        $long = Availability::make()->days(CarbonImmutable::parse(self::TUESDAY), CarbonImmutable::parse(self::TUESDAY), 360);
        $this->assertSame(['morning' => true, 'midday' => true, 'afternoon' => false], $long[self::TUESDAY]);
    }

    public function test_paused_crews_and_days_without_hours_offer_nothing(): void
    {
        Crew::factory()->working()->create(['is_active' => false]);

        $days = Availability::make()->days(CarbonImmutable::parse(self::TUESDAY), CarbonImmutable::parse(self::TUESDAY), 120);

        $this->assertSame(['morning' => false, 'midday' => false, 'afternoon' => false], $days[self::TUESDAY]);
    }

    public function test_existing_jobs_block_their_time_plus_the_travel_buffer(): void
    {
        $crew = Crew::factory()->working('08:00', '16:00')->create();
        // Tuesday: a job 8–11 am. With 30 minutes' travel, the next can start at 11:30.
        Booking::factory()->at(CarbonImmutable::parse(self::TUESDAY.' 08:00'))->create(['crew_id' => $crew->id, 'status' => BookingStatus::Confirmed]);
        // Wednesday: a cancelled job doesn't block anything.
        Booking::factory()->at(CarbonImmutable::parse('2026-11-04 08:00'))->create(['crew_id' => $crew->id, 'status' => BookingStatus::Cancelled]);
        // Thursday: a pending request holds its time like a confirmed one.
        Booking::factory()->at(CarbonImmutable::parse('2026-11-05 08:00'))->create(['crew_id' => $crew->id]);
        // Friday: a job at 11 am leaves no room before it (8 + 3 h + travel > 11) nor after it inside any window.
        Booking::factory()->at(CarbonImmutable::parse('2026-11-06 11:00'))->create(['crew_id' => $crew->id]);

        $days = Availability::make()->days(CarbonImmutable::parse(self::TUESDAY), CarbonImmutable::parse('2026-11-06'), 180);

        $this->assertSame(['morning' => false, 'midday' => true, 'afternoon' => true], $days[self::TUESDAY]);
        $this->assertSame(['morning' => true, 'midday' => true, 'afternoon' => true], $days['2026-11-04']);
        $this->assertFalse($days['2026-11-05']['morning']);
        $this->assertSame(['morning' => false, 'midday' => false, 'afternoon' => false], $days['2026-11-06']);

        $slot = Availability::make()->slot(CarbonImmutable::parse(self::TUESDAY), 'midday', 180);
        $this->assertSame(self::TUESDAY.' 11:30', $slot->startsAt->format('Y-m-d H:i'));
    }

    public function test_time_off_and_business_closures(): void
    {
        $crew = Crew::factory()->working('08:00', '16:00')->create();
        TimeOff::query()->create(['crew_id' => $crew->id, 'starts_at' => self::TUESDAY.' 00:00', 'ends_at' => '2026-11-04 00:00', 'reason' => 'Leave']);
        // The whole business closes at noon on Wednesday.
        TimeOff::query()->create(['crew_id' => null, 'starts_at' => '2026-11-04 12:00', 'ends_at' => '2026-11-05 00:00', 'reason' => 'Staff event']);

        $days = Availability::make()->days(CarbonImmutable::parse(self::TUESDAY), CarbonImmutable::parse('2026-11-04'), 180);

        $this->assertSame(['morning' => false, 'midday' => false, 'afternoon' => false], $days[self::TUESDAY]);
        $this->assertSame(['morning' => true, 'midday' => false, 'afternoon' => false], $days['2026-11-04']);
    }

    public function test_notice_period_and_how_far_ahead_customers_can_book(): void
    {
        Crew::factory()->working('08:00', '16:00')->create();
        $tuesday = fn () => Availability::make()->days(CarbonImmutable::parse(self::TUESDAY), CarbonImmutable::parse(self::TUESDAY), 120)[self::TUESDAY];

        // 26 hours' notice: Tuesday 10 am, still inside the morning window (its end is included).
        Settings::set(['bookings.lead_hours' => 26]);
        $this->assertSame(['morning' => true, 'midday' => true, 'afternoon' => true], $tuesday());

        // 27 hours: 11 am, too late for the morning.
        Settings::set(['bookings.lead_hours' => 27]);
        $this->assertSame(['morning' => false, 'midday' => true, 'afternoon' => true], $tuesday());

        // An odd notice rounds up to the next quarter hour: 8:07 am → 8:15 am.
        Settings::set(['bookings.lead_hours' => 24]);
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:07'));
        $this->assertSame(self::TUESDAY.' 08:15', Availability::make()->slot(CarbonImmutable::parse(self::TUESDAY), 'morning', 120)->startsAt->format('Y-m-d H:i'));

        // Seven days ahead at most: later days aren't offered at all.
        Settings::set(['bookings.horizon_days' => 7]);
        $days = Availability::make()->days(CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-30'), 120);
        $this->assertSame('2026-11-09', array_key_last($days));
        $this->assertNull(Availability::make()->slot(CarbonImmutable::parse('2026-11-10'), 'morning', 120));
    }

    public function test_the_earliest_start_wins_then_the_least_busy_crew(): void
    {
        $ana = Crew::factory()->working()->create(['name' => 'Team Ana', 'sort_order' => 0]);
        $ben = Crew::factory()->working()->create(['name' => 'Team Ben', 'sort_order' => 1]);
        // Tuesday: both can start at 8, but Ana already has an afternoon job, so Ben gets it.
        Booking::factory()->at(CarbonImmutable::parse(self::TUESDAY.' 13:00'), 120)->create(['crew_id' => $ana->id]);
        // Wednesday: Ben is busy until 10, so Ana starts earlier and gets it.
        Booking::factory()->at(CarbonImmutable::parse('2026-11-04 08:00'), 120)->create(['crew_id' => $ben->id]);

        $tuesday = Availability::make()->slot(CarbonImmutable::parse(self::TUESDAY), 'morning', 120);
        $wednesday = Availability::make()->slot(CarbonImmutable::parse('2026-11-04'), 'morning', 120);

        $this->assertSame($ben->id, $tuesday->crewId);
        $this->assertSame('08:00', $tuesday->startsAt->format('H:i'));
        $this->assertSame($ana->id, $wednesday->crewId);
        $this->assertSame('10:00', $wednesday->endsAt->format('H:i'));

        // With equal starts and equal loads, crew order decides.
        $this->assertSame($ana->id, Availability::make()->slot(CarbonImmutable::parse('2026-11-05'), 'morning', 120)->crewId);
        $this->assertNull(Availability::make()->slot(CarbonImmutable::parse('2026-11-05'), 'evening', 120));
    }

    public function test_a_booking_being_moved_does_not_block_itself(): void
    {
        $crew = Crew::factory()->working()->create();
        $booking = Booking::factory()->at(CarbonImmutable::parse(self::TUESDAY.' 08:00'))->create(['crew_id' => $crew->id]);

        $this->assertNull(Availability::make()->slot(CarbonImmutable::parse(self::TUESDAY), 'morning', 180));
        $this->assertSame('08:00', Availability::make()->slot(CarbonImmutable::parse(self::TUESDAY), 'morning', 180, $booking->id)->startsAt->format('H:i'));
    }

    public function test_daylight_saving_changes_keep_local_times_and_real_durations(): void
    {
        Crew::factory()->working('08:00', '16:00', [7])->create();

        // Clocks go forward on Sunday 4 October 2026 (2 am → 3 am).
        $this->travelTo(CarbonImmutable::parse('2026-10-01 08:00'));
        $slot = Availability::make()->slot(CarbonImmutable::parse('2026-10-04'), 'morning', 180);
        $this->assertSame('2026-10-04 08:00 +10:30', $slot->startsAt->format('Y-m-d H:i P'));
        $this->assertSame('11:00', $slot->endsAt->format('H:i'));
        $this->assertEquals(180, $slot->startsAt->diffInMinutes($slot->endsAt));

        // Clocks go back on Sunday 4 April 2027 (3 am → 2 am).
        $this->travelTo(CarbonImmutable::parse('2027-04-01 08:00'));
        $slot = Availability::make()->slot(CarbonImmutable::parse('2027-04-04'), 'afternoon', 180);
        $this->assertSame('2027-04-04 12:00 +09:30', $slot->startsAt->format('Y-m-d H:i P'));
        $this->assertSame('15:00', $slot->endsAt->format('H:i'));
    }

    public function test_the_quote_charges_the_hours_booked_and_the_extras_time(): void
    {
        $service = Service::factory()->create([
            'hourly_rate' => 4000, 'min_minutes' => 120, 'booking_fee' => 2500, 'asks_frequency' => true,
            'duration_base' => 120, 'duration_per_bedroom' => 30, 'duration_per_bathroom' => 22,
        ]);
        $oven = PriceExtra::query()->create(['name' => 'Inside the oven', 'duration_minutes' => 30]);
        $hidden = PriceExtra::query()->create(['name' => 'Hidden', 'duration_minutes' => 60, 'is_published' => false]);

        // Suggested: 120 + 60 + 22 = 202 minutes → 3 h 30; the oven adds 30 minutes, charged at the rate.
        $quote = BookingQuote::for($service, '3', '2', 'once', [$oven->id, $hidden->id, 999]);
        $this->assertSame(210, BookingQuote::suggestedMinutes($service, '3', '2'));
        $this->assertSame(240, $quote->minutes);
        // $80 for the first 2 hours, 2 more hours at $40, plus the $25 booking fee.
        $this->assertSame(8000 + 8000 + 2500, $quote->price);
        $this->assertSame(2500, $quote->fee);
        $this->assertSame([['id' => $oven->id, 'name' => 'Inside the oven', 'minutes' => 30]], $quote->extras);

        // The hours chosen win over the suggestion; never less than the minimum is suggested.
        $this->assertSame(150, BookingQuote::for($service, '3', '2', 'once', [], 150)->minutes);
        $this->assertSame(120, BookingQuote::suggestedMinutes(Service::factory()->create(['min_minutes' => 120, 'duration_base' => 60]), '1', '1'));
        // Without times the suggestion is the minimum.
        $this->assertSame(180, BookingQuote::suggestedMinutes(Service::factory()->create(['min_minutes' => 180]), '5+', '4+'));

        // Recurring discounts come from the price settings and leave the fee alone.
        Settings::set(['prices.weekly_discount' => 10]);
        $this->assertSame((int) round((8000 + 6000) * 0.9) + 2500, BookingQuote::for($service, '3', '2', 'weekly')->price);

        // No rate: the time still counts, there's no price and no fee.
        $unpriced = Service::factory()->create(['duration_base' => 100, 'booking_fee' => 2500]);
        $this->assertNull(BookingQuote::for($unpriced, '1', '1', 'once')->price);
        $this->assertSame(0, BookingQuote::for($unpriced, '1', '1', 'once')->fee);
        $this->assertSame(120, BookingQuote::for($unpriced, '1', '1', 'once')->minutes);
    }

    public function test_placing_a_booking_takes_the_slot_and_the_next_attempt_is_refused(): void
    {
        $crew = Crew::factory()->working()->create();
        $draft = $this->draft();

        $booking = BookingPlacer::make()->place($draft);

        $this->assertSame($crew->id, $booking->crew_id);
        $this->assertSame(self::TUESDAY.' 08:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('11:00', $booking->ends_at->format('H:i'));
        $this->assertSame('8–10 am', $booking->window_label);
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertNull($booking->confirmed_at);
        $this->assertSame(['created'], $booking->events->pluck('type')->all());
        $this->assertNotNull($draft->customer->fresh()->last_booked_at);

        // The same morning can't take a second 3-hour job: the crew is busy until 11:30.
        try {
            BookingPlacer::make()->place($this->draft());
            $this->fail('The second booking should have been refused.');
        } catch (SlotTaken $exception) {
            $this->assertSame('That time was just taken. Please choose another.', $exception->getMessage());
        }
        $this->assertSame(1, Booking::query()->count());

        // Confirmed straight away (instant booking) records when.
        $confirmed = BookingPlacer::make()->place($this->draft(window: 'midday', status: BookingStatus::Confirmed));
        $this->assertNotNull($confirmed->confirmed_at);
        $this->assertSame('11:30', $confirmed->starts_at->format('H:i'));
    }

    public function test_rescheduling_moves_the_booking_or_leaves_it_untouched(): void
    {
        Crew::factory()->working()->create();
        $booking = BookingPlacer::make()->place($this->draft());
        $blocker = BookingPlacer::make()->place($this->draft(date: '2026-11-04'));

        BookingPlacer::make()->reschedule($booking, CarbonImmutable::parse('2026-11-05'), 'midday', 'customer');

        $booking = $booking->fresh();
        $this->assertSame('2026-11-05 10:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('10 am–12 pm', $booking->window_label);
        $event = $booking->events->last();
        $this->assertSame('rescheduled', $event->type);
        $this->assertSame('customer', $event->data['by']);
        $this->assertStringStartsWith(self::TUESDAY.'T08:00', $event->data['from']);

        // Wednesday morning is taken by the other booking: nothing changes.
        try {
            BookingPlacer::make()->reschedule($booking, CarbonImmutable::parse('2026-11-04'), 'morning');
            $this->fail('The move should have been refused.');
        } catch (SlotTaken) {
            $this->assertSame('2026-11-05 10:00', $booking->fresh()->starts_at->format('Y-m-d H:i'));
        }
        $this->assertSame('2026-11-04 08:00', $blocker->fresh()->starts_at->format('Y-m-d H:i'));
    }

    public function test_conflicts_explain_why_a_crew_cannot_take_a_time(): void
    {
        $crew = Crew::factory()->working('08:00', '16:00')->create(['name' => 'Team Ana']);
        $customer = Customer::factory()->create(['name' => 'Ben Jones']);
        Booking::factory()->at(CarbonImmutable::parse(self::TUESDAY.' 09:00'))->create(['crew_id' => $crew->id, 'customer_id' => $customer->id]);
        TimeOff::query()->create(['crew_id' => $crew->id, 'starts_at' => '2026-11-04 00:00', 'ends_at' => '2026-11-05 00:00', 'reason' => 'Leave']);
        TimeOff::query()->create(['crew_id' => null, 'starts_at' => '2026-11-05 00:00', 'ends_at' => '2026-11-06 00:00', 'reason' => null]);
        $conflicts = fn (string $start, string $end) => Availability::make()->conflicts($crew->id, CarbonImmutable::parse($start), CarbonImmutable::parse($end));

        $this->assertSame(['Overlaps with Ben Jones, 9:00 am–12:00 pm (travel time included).'], $conflicts(self::TUESDAY.' 12:15', self::TUESDAY.' 14:00'));
        $this->assertSame([], $conflicts(self::TUESDAY.' 12:30', self::TUESDAY.' 14:00'));
        $this->assertSame(["Outside Team Ana's hours (8:00 am–4:00 pm)."], $conflicts(self::TUESDAY.' 14:00', self::TUESDAY.' 17:00'));
        $this->assertSame(["Team Ana doesn't work on Saturdays."], $conflicts('2026-11-07 09:00', '2026-11-07 12:00'));
        $this->assertSame(['Team Ana is off: Leave.'], $conflicts('2026-11-04 09:00', '2026-11-04 12:00'));
        $this->assertSame(['The business is closed.'], $conflicts('2026-11-05 09:00', '2026-11-05 12:00'));
    }

    public function test_the_travel_buffer_is_exact_before_and_after_a_job(): void
    {
        $crew = Crew::factory()->working('08:00', '16:00')->create();
        Booking::factory()->at(CarbonImmutable::parse(self::TUESDAY.' 11:00'), 60)->create(['crew_id' => $crew->id]);
        Booking::factory()->at(CarbonImmutable::parse('2026-11-04 08:00'), 60)->create(['crew_id' => $crew->id]);
        $morning = fn (string $date) => Availability::make()->slot(CarbonImmutable::parse($date), 'morning', 60)?->startsAt->format('H:i');

        // Before the 11 am job: 9:30–10:30 leaves exactly 30 minutes' travel; 9:45 would not.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 09:30'));
        $this->assertSame('09:30', $morning(self::TUESDAY));
        $this->travelTo(CarbonImmutable::parse('2026-11-02 09:31'));
        $this->assertNull($morning(self::TUESDAY));

        // After the 8–9 am job: 9:30 at the earliest, not 9:15.
        $this->travelTo(CarbonImmutable::parse('2026-11-03 09:00'));
        $this->assertSame('09:30', $morning('2026-11-04'));
    }

    public function test_time_off_covering_part_of_a_window_and_one_crew_on_leave(): void
    {
        $ana = Crew::factory()->working('08:00', '16:00')->create(['sort_order' => 0]);
        $ben = Crew::factory()->working('08:00', '16:00')->create(['sort_order' => 1]);
        // Ana: off until 9 on Tuesday, until 10:30 on Wednesday. Ben: on leave all Thursday.
        TimeOff::query()->create(['crew_id' => $ana->id, 'starts_at' => self::TUESDAY.' 07:00', 'ends_at' => self::TUESDAY.' 09:00']);
        TimeOff::query()->create(['crew_id' => $ana->id, 'starts_at' => '2026-11-04 07:00', 'ends_at' => '2026-11-04 10:30']);
        TimeOff::query()->create(['crew_id' => $ben->id, 'starts_at' => '2026-11-05 00:00', 'ends_at' => '2026-11-06 00:00']);
        $ben->update(['is_active' => false]);

        $slot = fn (string $date, string $window) => Availability::make()->slot(CarbonImmutable::parse($date), $window, 60);

        $this->assertSame('09:00', $slot(self::TUESDAY, 'morning')->startsAt->format('H:i'));
        $this->assertNull($slot('2026-11-04', 'morning'));
        $this->assertSame('10:30', $slot('2026-11-04', 'midday')->startsAt->format('H:i'));

        // With Ben back at work: on Thursday he is on leave, so Ana takes it.
        $ben->update(['is_active' => true]);
        $this->assertSame($ana->id, $slot('2026-11-05', 'morning')->crewId);
        // On Tuesday Ana can't start until 9, Ben can at 8.
        $this->assertSame($ben->id, $slot(self::TUESDAY, 'morning')->crewId);
    }

    public function test_short_working_days_late_notice_and_the_last_bookable_day(): void
    {
        Crew::factory()->working('09:00', '11:00')->create();

        // A crew starting at 9 starts the 8–10 window at 9; a 3-hour job doesn't fit their 2-hour day.
        $this->assertSame('09:00', Availability::make()->slot(CarbonImmutable::parse(self::TUESDAY), 'morning', 120)->startsAt->format('H:i'));
        $this->assertNull(Availability::make()->slot(CarbonImmutable::parse(self::TUESDAY), 'morning', 180));

        // At 8 pm with 24 hours' notice, Tuesday is gone and Wednesday is open.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 20:00'));
        $days = Availability::make()->days(CarbonImmutable::parse(self::TUESDAY), CarbonImmutable::parse('2026-11-04'), 60);
        $this->assertFalse($days[self::TUESDAY]['morning']);
        $this->assertTrue($days['2026-11-04']['morning']);

        // The horizon's last day itself can be booked.
        Settings::set(['bookings.horizon_days' => 8]);
        $this->assertTrue(Availability::make()->days(CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-10'), 60)['2026-11-10']['morning']);
        $this->assertNotNull(Availability::make()->slot(CarbonImmutable::parse('2026-11-10'), 'morning', 60));
    }

    public function test_jobs_across_the_actual_clock_change_last_their_real_length(): void
    {
        // A night window and a crew working midnight to 6 am on Sundays, to cross 2–3 am.
        Settings::set(['bookings.windows' => [['key' => 'night', 'label' => 'Night', 'start' => '01:00', 'end' => '04:00']]]);
        Crew::factory()->working('00:00', '06:00', [7])->create();

        // Forward: 1 am + 2 real hours = 4 am, as 2–3 am doesn't exist that night.
        $this->travelTo(CarbonImmutable::parse('2026-10-01 08:00'));
        $slot = Availability::make()->slot(CarbonImmutable::parse('2026-10-04'), 'night', 120);
        $this->assertSame('01:00 +09:30', $slot->startsAt->format('H:i P'));
        $this->assertSame('04:00 +10:30', $slot->endsAt->format('H:i P'));

        // Back: 1 am + 2 real hours = the second 2 am.
        $this->travelTo(CarbonImmutable::parse('2027-04-01 08:00'));
        $slot = Availability::make()->slot(CarbonImmutable::parse('2027-04-04'), 'night', 120);
        $this->assertSame('01:00 +10:30', $slot->startsAt->format('H:i P'));
        $this->assertSame('02:00 +09:30', $slot->endsAt->format('H:i P'));
    }

    public function test_malformed_or_repeated_windows_fall_back_to_the_defaults(): void
    {
        Settings::set(['bookings.windows' => [
            ['key' => 'am', 'label' => 'Morning', 'start' => '08:00', 'end' => '10:00'],
            ['key' => 'am', 'label' => 'Late morning', 'start' => '10:00', 'end' => '12:00'],
        ]]);
        $this->assertSame(Settings::DEFAULT_BOOKING_WINDOWS, Settings::bookings()['windows']);

        Settings::set(['bookings.windows' => [['key' => 'am', 'label' => 'Morning', 'start' => '10:00', 'end' => '08:00']]]);
        $this->assertSame(Settings::DEFAULT_BOOKING_WINDOWS, Settings::bookings()['windows']);
    }

    public function test_a_refused_booking_releases_the_day_and_only_live_bookings_move(): void
    {
        Crew::factory()->working()->create();
        $booking = BookingPlacer::make()->place($this->draft());

        try {
            BookingPlacer::make()->place($this->draft());
        } catch (SlotTaken) {
            // The day's lock was released despite the failure.
            $this->assertTrue(Cache::lock('bookings:day:'.self::TUESDAY, 1)->get());
        }

        $booking->update(['status' => BookingStatus::Cancelled]);
        $this->expectException(\LogicException::class);
        BookingPlacer::make()->reschedule($booking, CarbonImmutable::parse('2026-11-05'), 'morning');
    }

    private function draft(string $date = self::TUESDAY, string $window = 'morning', BookingStatus $status = BookingStatus::Pending): BookingDraft
    {
        $address = Address::factory()->create();

        return new BookingDraft(
            customer: $address->customer,
            address: $address,
            service: null,
            serviceTitle: 'Regular Domestic Cleaning',
            bedrooms: '3',
            bathrooms: '2',
            frequency: BookingFrequency::Once,
            quote: new BookingQuote(25000, 180, []),
            date: CarbonImmutable::parse($date),
            windowKey: $window,
            status: $status,
        );
    }
}
