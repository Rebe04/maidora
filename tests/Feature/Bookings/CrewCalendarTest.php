<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CrewCalendarTest extends TestCase
{
    use RefreshDatabase;

    private Crew $crew;

    private User $cleaner;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 7 am.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 07:00'));
        $this->crew = Crew::factory()->working()->create(['name' => 'Team Ana']);
        $this->cleaner = User::factory()->create(['name' => 'Ana Cleaner', 'role' => UserRole::Cleaner]);
        $this->crew->cleaners()->attach($this->cleaner);
    }

    private function job(string $start, array $attributes = []): Booking
    {
        $booking = Booking::factory()->at(CarbonImmutable::parse($start))->create(['crew_id' => $this->crew->id, 'status' => BookingStatus::Confirmed, 'customer_notes' => 'Door code 2580', ...$attributes]);
        $booking->address->update(['access_instructions' => 'Key safe 4821']);
        $booking->customer->update(['phone' => '0412 345 678']);

        return $booking;
    }

    public function test_the_calendar_loads_when_asked_for_with_their_slot_holding_jobs_in_brief(): void
    {
        $today = $this->job('2026-11-02 09:00');
        $pending = $this->job('2026-11-20 13:00', ['status' => BookingStatus::Pending]);
        $this->job('2026-11-21 09:00', ['status' => BookingStatus::Cancelled]);
        $this->job('2026-12-03 09:00');
        Booking::factory()->at(CarbonImmutable::parse('2026-11-20 09:00'))->create(['crew_id' => Crew::factory()->create()->id, 'status' => BookingStatus::Confirmed]);

        // The list is the default; the calendar isn't sent until shown.
        $this->actingAs($this->cleaner)->get('/crew')->assertInertia(fn (Assert $page) => $page->where('view', 'upcoming')->missing('calendar'));

        $this->actingAs($this->cleaner)->get('/crew?view=calendar')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('crew/index')
            ->where('view', 'calendar')
            ->where('calendar.month', '2026-11')
            ->where('calendar.first', '2026-10')
            ->where('calendar.last', '2027-02')
            ->count('calendar.jobs', 2)
            ->where('calendar.jobs.0.id', $today->id)
            ->where('calendar.jobs.0.date', '2026-11-02')
            ->where('calendar.jobs.0.suburb', $today->address->suburb)
            ->where('calendar.jobs.1.id', $pending->id)
            ->where('calendar.jobs.1.pending', true)
            // Nothing private, even on the day: that's on the job's page.
            ->where('calendar.jobs.0', fn ($row) => collect($row)->keys()->sort()->values()->all() === ['customer', 'date', 'endsAt', 'finishedAt', 'id', 'pending', 'service', 'startedAt', 'startsAt', 'suburb', 'team'])
            // Changing month reloads only the calendar.
            ->reloadOnly(['view', 'calendar'], fn (Assert $reload) => $reload->missing('jobs')->missing('teams')->count('calendar.jobs', 2)));
    }

    public function test_the_month_stays_between_last_month_and_three_ahead(): void
    {
        $this->job('2026-12-03 09:00');
        $month = fn (string $query) => $this->actingAs($this->cleaner)->get("/crew?view=calendar&month={$query}")->assertOk();

        $month('2026-12')->assertInertia(fn (Assert $page) => $page->where('calendar.month', '2026-12')->count('calendar.jobs', 1));
        $month('2030-01')->assertInertia(fn (Assert $page) => $page->where('calendar.month', '2027-02'));
        $month('2020-05')->assertInertia(fn (Assert $page) => $page->where('calendar.month', '2026-10'));
        $month('2026-13')->assertInertia(fn (Assert $page) => $page->where('calendar.month', '2026-11'));
        $month('soon')->assertInertia(fn (Assert $page) => $page->where('calendar.month', '2026-11'));
    }

    public function test_a_job_has_its_own_page_with_access_details_only_on_the_day(): void
    {
        $today = $this->job('2026-11-02 09:00');
        $future = $this->job('2026-11-04 09:00');

        $this->actingAs($this->cleaner)->get("/crew/jobs/{$today->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('crew/job')
            ->where('showTeam', false)
            ->where('job.id', $today->id)
            ->where('job.onTheDay', true)
            ->where('job.access', 'Key safe 4821')
            ->where('job.phone', '0412 345 678')
            ->where('job.notes', 'Door code 2580'));

        $response = $this->actingAs($this->cleaner)->get("/crew/jobs/{$future->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('job.onTheDay', false)
            ->where('job.access', null)
            ->where('job.phone', null)
            ->where('job.notes', null));
        $this->assertStringNotContainsString('Key safe 4821', $response->getContent());
        $this->assertStringNotContainsString('Door code 2580', $response->getContent());
    }

    public function test_a_past_job_can_be_looked_back_on_without_private_details_or_actions(): void
    {
        $past = $this->job('2026-10-28 09:00');

        $response = $this->actingAs($this->cleaner)->get("/crew/jobs/{$past->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('job.onTheDay', false)
            ->where('job.access', null)
            ->where('job.phone', null)
            ->where('job.notes', null));
        $this->assertStringNotContainsString('Key safe 4821', $response->getContent());

        $this->actingAs($this->cleaner)->post("/crew/jobs/{$past->id}/start")->assertForbidden();
        $this->actingAs($this->cleaner)->post("/crew/jobs/{$past->id}/finish")->assertForbidden();
        $this->assertFalse($past->events()->whereIn('type', ['started', 'finished'])->exists());

        // Marked completed by the office, it stays on their calendar and its page.
        $past->update(['status' => BookingStatus::Completed]);
        $this->actingAs($this->cleaner)->get("/crew/jobs/{$past->id}")->assertOk();
        $this->actingAs($this->cleaner)->get('/crew?view=calendar&month=2026-10')
            ->assertInertia(fn (Assert $page) => $page->where('calendar.jobs', fn ($jobs) => collect($jobs)->pluck('id')->contains($past->id)));
    }

    public function test_only_their_teams_slot_holding_jobs_within_reach_have_a_page(): void
    {
        $other = Booking::factory()->at(CarbonImmutable::parse('2026-11-02 10:00'))->create(['crew_id' => Crew::factory()->create()->id, 'status' => BookingStatus::Confirmed]);
        $cancelled = $this->job('2026-11-03 09:00', ['status' => BookingStatus::Cancelled]);
        $tooEarly = $this->job('2026-09-30 09:00');
        $tooLate = $this->job('2027-03-01 09:00');

        foreach ([$other, $cancelled, $tooEarly, $tooLate] as $booking) {
            $this->actingAs($this->cleaner)->get("/crew/jobs/{$booking->id}")->assertNotFound();
        }

        // Staff use the admin, not the jobs app.
        $this->actingAs($this->owner())->get("/crew/jobs/{$this->job('2026-11-04 09:00')->id}")->assertForbidden();
    }
}
