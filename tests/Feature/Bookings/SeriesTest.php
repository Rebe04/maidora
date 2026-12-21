<?php

namespace Tests\Feature\Bookings;

use App\Bookings\SeriesGenerator;
use App\Enums\BookingFrequency;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\SeriesStatus;
use App\Events\Bookings\BookingStatusChanged;
use App\Models\Booking;
use App\Models\BookingSeries;
use App\Models\Crew;
use App\Models\Service;
use App\Models\TimeOff;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class SeriesTest extends TestCase
{
    use RefreshDatabase;
    use WithTwoHourWindows;

    private Crew $ana;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026: visits are planned 8 weeks ahead, up to Monday 28 December.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        $this->useTwoHourWindows();
        $this->ana = Crew::factory()->working()->create(['name' => 'Team Ana', 'sort_order' => 0]);
    }

    /** A confirmed Tuesday 9–12 booking with Team Ana. */
    private function firstVisit(array $attributes = []): Booking
    {
        return Booking::factory()->at(CarbonImmutable::parse('2026-11-03 09:00'))->create([
            'crew_id' => $this->ana->id, 'status' => BookingStatus::Confirmed, 'price_estimate' => 20000, ...$attributes,
        ]);
    }

    /** @return list<string> */
    private function visitDates(BookingSeries $series): array
    {
        return $series->bookings()->orderBy('starts_at')->get()->map(fn (Booking $visit) => $visit->starts_at->format('Y-m-d H:i'))->all();
    }

    public function test_a_weekly_clean_plans_eight_weeks_of_visits_with_the_usual_team(): void
    {
        $first = $this->firstVisit();

        $series = SeriesGenerator::make()->startFrom($first, BookingFrequency::Weekly);

        $this->assertSame(BookingFrequency::Weekly, $first->fresh()->frequency);
        $this->assertSame($series->id, $first->fresh()->series_id);
        $this->assertSame([
            '2026-11-03 09:00', '2026-11-10 09:00', '2026-11-17 09:00', '2026-11-24 09:00',
            '2026-12-01 09:00', '2026-12-08 09:00', '2026-12-15 09:00', '2026-12-22 09:00',
        ], $this->visitDates($series));
        $visit = $series->bookings()->latest('starts_at')->first();
        $this->assertSame($this->ana->id, $visit->crew_id);
        $this->assertSame(BookingStatus::Confirmed, $visit->status);
        $this->assertSame(BookingSource::Series, $visit->source);
        $this->assertSame(20000, $visit->price_estimate);
        $this->assertFalse($visit->needs_attention);
        $this->assertSame('2026-12-28', $series->fresh()->generated_until->toDateString());
    }

    public function test_fortnightly_and_every_four_weeks(): void
    {
        $fortnightly = SeriesGenerator::make()->startFrom($this->firstVisit(), BookingFrequency::Fortnightly);
        $monthly = SeriesGenerator::make()->startFrom($this->firstVisit(['starts_at' => '2026-11-04 09:00', 'ends_at' => '2026-11-04 12:00']), BookingFrequency::Monthly);

        $this->assertSame(['2026-11-03 09:00', '2026-11-17 09:00', '2026-12-01 09:00', '2026-12-15 09:00'], $this->visitDates($fortnightly));
        $this->assertSame(['2026-11-04 09:00', '2026-12-02 09:00'], $this->visitDates($monthly));
    }

    public function test_running_again_is_harmless_and_the_daily_command_adds_new_weeks(): void
    {
        $series = SeriesGenerator::make()->startFrom($this->firstVisit(), BookingFrequency::Weekly);

        $this->assertSame(0, SeriesGenerator::make()->generate($series->fresh()));
        $this->artisan('bookings:generate-series')->expectsOutput('Planned 0 visits.')->assertSuccessful();

        // A week later, one more week comes into view.
        $this->travelTo(CarbonImmutable::parse('2026-11-09 02:00'));
        $this->artisan('bookings:generate-series')->expectsOutput('Planned 1 visit.')->assertSuccessful();
        $this->assertContains('2026-12-29 09:00', $this->visitDates($series));
    }

    public function test_a_visit_the_usual_team_cannot_do_goes_to_another_team_or_is_flagged(): void
    {
        TimeOff::query()->create(['crew_id' => $this->ana->id, 'starts_at' => '2026-11-24 00:00', 'ends_at' => '2026-11-25 00:00', 'reason' => 'Leave']);
        $series = SeriesGenerator::make()->startFrom($this->firstVisit(), BookingFrequency::Weekly);

        // Nobody else: kept at the usual time, flagged with the reason.
        $visit = $series->bookings()->whereDate('starts_at', '2026-11-24')->sole();
        $this->assertSame('09:00', $visit->starts_at->format('H:i'));
        $this->assertSame($this->ana->id, $visit->crew_id);
        $this->assertTrue($visit->needs_attention);
        $this->assertSame('Team Ana is off: Leave.', $visit->attention_reason);

        // With another free team, they take it (flagged, as it isn't the usual team).
        $ben = Crew::factory()->working()->create(['name' => 'Team Ben', 'sort_order' => 1]);
        TimeOff::query()->create(['crew_id' => $this->ana->id, 'starts_at' => '2026-12-01 00:00', 'ends_at' => '2026-12-02 00:00']);
        $other = SeriesGenerator::make()->startFrom($this->firstVisit(['starts_at' => '2026-11-03 13:00', 'ends_at' => '2026-11-03 15:00', 'duration_minutes' => 120]), BookingFrequency::Weekly);
        $visit = $other->bookings()->whereDate('starts_at', '2026-12-01')->sole();
        $this->assertSame($ben->id, $visit->crew_id);
        $this->assertSame('Someone other than usual: the usual cleaner or team isn’t free.', $visit->attention_reason);
    }

    public function test_a_removed_window_flags_unassigned_visits(): void
    {
        $first = Booking::factory()->at(CarbonImmutable::parse('2026-11-03 09:00'))->create(['status' => BookingStatus::Confirmed, 'crew_id' => null]);
        Settings::set(['bookings.windows' => [['key' => 'late', 'label' => 'Late', 'start' => '13:00', 'end' => '15:00']]]);

        $series = SeriesGenerator::make()->startFrom($first, BookingFrequency::Weekly);

        $visit = $series->bookings()->whereDate('starts_at', '2026-11-10')->sole();
        $this->assertNull($visit->crew_id);
        $this->assertTrue($visit->needs_attention);
        $this->assertSame('Its arrival window is no longer offered.', $visit->attention_reason);
    }

    public function test_a_skipped_visit_stays_skipped(): void
    {
        $series = SeriesGenerator::make()->startFrom($this->firstVisit(), BookingFrequency::Weekly);
        $series->bookings()->whereDate('starts_at', '2026-12-01')->sole()->update(['status' => BookingStatus::Cancelled]);

        // Even if planning starts over, the cancelled date isn't filled again.
        $series->update(['generated_until' => $series->starts_on]);
        $this->assertSame(0, SeriesGenerator::make()->generate($series->fresh()));
        $this->assertSame(1, $series->bookings()->whereDate('starts_at', '2026-12-01')->count());
    }

    public function test_pause_resume_and_end(): void
    {
        Event::fake([BookingStatusChanged::class]);
        $series = SeriesGenerator::make()->startFrom($this->firstVisit(), BookingFrequency::Weekly);
        $owner = $this->owner();

        $this->actingAs($owner)->patch("/admin/series/{$series->id}/status", ['action' => 'pause'])->assertSessionHas('success');
        $this->assertSame(SeriesStatus::Paused, $series->fresh()->status);
        $this->travelTo(CarbonImmutable::parse('2026-11-16 02:00'));
        $this->artisan('bookings:generate-series')->expectsOutput('Planned 0 visits.');

        // Resumed: planning continues from today.
        $this->actingAs($owner)->patch("/admin/series/{$series->id}/status", ['action' => 'resume'])->assertSessionHas('success', 'Regular clean resumed: 2 new visits planned.');
        $this->assertContains('2027-01-05 09:00', $this->visitDates($series));

        // Ended: the visits from now on are cancelled, without an email for each.
        $this->actingAs($owner)->patch("/admin/series/{$series->id}/status", ['action' => 'end'])->assertSessionHas('success');
        $series->refresh();
        $this->assertSame(SeriesStatus::Ended, $series->status);
        $this->assertSame(0, $series->bookings()->holdingSlot()->where('starts_at', '>=', now())->count());
        $this->assertSame(BookingStatus::Confirmed, $series->bookings()->whereDate('starts_at', '2026-11-03')->sole()->status);
        Event::assertDispatched(BookingStatusChanged::class, fn (BookingStatusChanged $event) => ! $event->notifyCustomer);
        $this->actingAs($owner)->patch("/admin/series/{$series->id}/status", ['action' => 'pause'])->assertSessionHas('error');

        // Restarted: the visits the end cancelled are planned again, the same eight weeks ahead.
        $cancelled = $series->bookings()->where('status', BookingStatus::Cancelled)->count();
        $this->actingAs($owner)->patch("/admin/series/{$series->id}/status", ['action' => 'resume'])
            ->assertSessionHas('success', "Regular clean restarted: {$cancelled} new visits planned.");
        $series->refresh();
        $this->assertSame(SeriesStatus::Active, $series->status);
        $this->assertNull($series->ends_on);
        $this->assertSame($cancelled, $series->bookings()->holdingSlot()->where('starts_at', '>=', now())->count());
    }

    public function test_this_and_future_visits_change_together_except_ones_changed_on_their_own(): void
    {
        $ben = Crew::factory()->working()->create(['name' => 'Team Ben', 'sort_order' => 1]);
        $series = SeriesGenerator::make()->startFrom($this->firstVisit(), BookingFrequency::Weekly);
        $visits = $series->bookings()->orderBy('starts_at')->get();
        // The 24 Nov visit was moved on its own to 1 pm.
        $visits[3]->update(['starts_at' => '2026-11-24 13:00', 'ends_at' => '2026-11-24 16:00', 'edited_individually' => true]);

        $this->actingAs($this->editor())->patch("/admin/series/{$series->id}", [
            'from' => $visits[2]->id, 'crew_id' => $ben->id, 'start_time' => '10:00', 'price' => '220', 'duration_minutes' => 180,
        ])->assertSessionHas('success', 'Regular clean updated from this visit on. Let the customer know about the new time.');

        $visits = $series->bookings()->orderBy('starts_at')->get();
        $this->assertSame([$this->ana->id, '09:00'], [$visits[1]->crew_id, $visits[1]->starts_at->format('H:i')]);
        $this->assertSame([$ben->id, '10:00', 22000], [$visits[2]->crew_id, $visits[2]->starts_at->format('H:i'), $visits[2]->price_estimate]);
        $this->assertSame([$this->ana->id, '13:00'], [$visits[3]->crew_id, $visits[3]->starts_at->format('H:i')]);
        $this->assertSame([$ben->id, '10:00'], [$visits[4]->crew_id, $visits[4]->starts_at->format('H:i')]);
        $this->assertFalse($visits[4]->edited_individually);
        $this->assertSame([$ben->id, '10:00:00'], [$series->fresh()->crew_id, $series->fresh()->start_time]);

        // The "from" visit must belong to this regular clean.
        $this->actingAs($this->editor())->patch("/admin/series/{$series->id}", [
            'from' => Booking::factory()->create()->id, 'start_time' => '10:00', 'duration_minutes' => 180,
        ])->assertSessionHasErrors('from');
    }

    public function test_the_booking_fee_stays_on_the_first_visit_only(): void
    {
        // $200 for the clean plus the $25 booking fee.
        $first = $this->firstVisit(['price_estimate' => 22500, 'booking_fee' => 2500]);
        $series = SeriesGenerator::make()->startFrom($first, BookingFrequency::Weekly);

        $this->assertSame(20000, $series->price);
        $visits = $series->bookings()->orderBy('starts_at')->get();
        $this->assertSame([22500, 2500], [$visits[0]->price_estimate, $visits[0]->booking_fee]);
        $this->assertSame([20000, 0], [$visits[1]->price_estimate, $visits[1]->booking_fee]);

        // A new price per visit from the first one on: the first keeps its fee on top.
        $this->actingAs($this->editor())->patch("/admin/series/{$series->id}", [
            'from' => $first->id, 'start_time' => '09:00', 'price' => '180', 'duration_minutes' => 180, 'crew_id' => $this->ana->id,
        ])->assertSessionHasNoErrors();
        $visits = $series->bookings()->orderBy('starts_at')->get();
        $this->assertSame([20500, 18000], [$visits[0]->price_estimate, $visits[1]->price_estimate]);
    }

    public function test_review_fixes_pending_starts_crew_only_edits_and_the_new_window(): void
    {
        $editor = $this->editor();

        // A pending booking can't start a regular clean (its visits would be confirmed).
        $pending = $this->firstVisit(['status' => BookingStatus::Pending]);
        $this->actingAs($editor)->post("/admin/bookings/{$pending->id}/series", ['frequency' => 'weekly'])
            ->assertSessionHas('error', 'Confirm the booking first: a regular clean starts from a confirmed booking.');
        $this->assertNull($pending->fresh()->series_id);

        // Another team for one visit, at the same time, is kept when the series changes.
        $ben = Crew::factory()->working()->create(['name' => 'Team Ben', 'sort_order' => 1]);
        $series = SeriesGenerator::make()->startFrom($this->firstVisit(['starts_at' => '2026-11-04 09:00', 'ends_at' => '2026-11-04 12:00']), BookingFrequency::Weekly);
        $visits = $series->bookings()->orderBy('starts_at')->get();
        $this->actingAs($editor)->post("/admin/bookings/{$visits[2]->id}/move", ['date' => '2026-11-18', 'mode' => 'exact', 'start_time' => '09:00', 'crew_id' => $ben->id])->assertSessionHasNoErrors();
        $this->assertTrue($visits[2]->fresh()->edited_individually);

        // Moving the series to the afternoon: its window follows, the edited visit stays with Ben.
        $this->actingAs($editor)->patch("/admin/series/{$series->id}", ['from' => $visits[1]->id, 'crew_id' => $this->ana->id, 'start_time' => '12:30', 'price' => '200', 'duration_minutes' => 120])
            ->assertSessionHas('success', 'Regular clean updated from this visit on. Let the customer know about the new time.');
        $this->assertSame('afternoon', $series->fresh()->window_key);
        $this->assertSame([$ben->id, '09:00'], [$visits[2]->fresh()->crew_id, $visits[2]->fresh()->starts_at->format('H:i')]);
        $this->assertSame('12:30', $visits[3]->fresh()->starts_at->format('H:i'));
    }

    public function test_the_team_starts_a_regular_clean_from_a_booking_or_when_adding_one(): void
    {
        $booking = $this->firstVisit();
        $editor = $this->editor();

        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/series", ['frequency' => 'fortnightly'])
            ->assertSessionHas('success', 'Regular clean set up: 3 more visits planned.');
        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/series", ['frequency' => 'weekly'])->assertSessionHas('error');
        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/series", ['frequency' => 'once'])->assertSessionHasErrors('frequency');

        $service = Service::factory()->create(['is_bookable' => true, 'duration_base' => 120]);
        $this->actingAs($editor)->post('/admin/bookings', [
            'name' => 'Ben Jones', 'email' => 'ben@example.com', 'line1' => '1 Beach Rd', 'suburb' => 'Glenelg',
            'service_id' => $service->id, 'bedrooms' => '1', 'bathrooms' => '1', 'frequency' => 'weekly', 'repeat' => true,
            'date' => '2026-11-05', 'mode' => 'window', 'window_key' => 'afternoon', 'status' => 'confirmed',
        ])->assertSessionHasNoErrors();
        $this->assertSame(8, BookingSeries::query()->latest('id')->first()->bookings()->count());

        // Repeating a booking that isn't confirmed is refused.
        $this->actingAs($editor)->post('/admin/bookings', [
            'name' => 'Cy Lee', 'email' => 'cy@example.com', 'line1' => '2 Beach Rd', 'suburb' => 'Glenelg',
            'service_id' => $service->id, 'bedrooms' => '1', 'bathrooms' => '1', 'frequency' => 'weekly', 'repeat' => true,
            'date' => '2026-11-06', 'mode' => 'window', 'window_key' => 'afternoon', 'status' => 'pending',
        ])->assertSessionHasErrors('repeat');
    }
}
