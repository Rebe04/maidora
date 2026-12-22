<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Models\TimeOff;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
    }

    private function settingsPayload(array $overrides = []): array
    {
        return array_merge([
            'enabled' => false,
            'days' => [5, 1, 3],
            'windows' => [
                ['key' => 'morning', 'label' => '8–10 am', 'start' => '08:00', 'end' => '10:00'],
                ['key' => null, 'label' => 'Late morning', 'start' => '10:30', 'end' => '12:00'],
            ],
            'lead_hours' => 48,
            'horizon_days' => 30,
            'buffer_minutes' => 15,
            'cancel_cutoff_hours' => 24,
            'reminder_hours' => 24,
            'series_weeks_ahead' => 12,
            'recipients' => 'owner@example.com, Office@Example.com',
            'terms' => 'Free changes up to a day before.',
            'review_url' => 'https://g.page/r/maidora',
        ], $overrides);
    }

    private function crewPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Team Ana',
            'color' => 'teal',
            'members' => 'Ana, Ben',
            'is_active' => true,
            'hours' => [
                ['weekday' => 1, 'start' => '08:00', 'end' => '16:00'],
                ['weekday' => 3, 'start' => '09:30', 'end' => '15:00'],
            ],
        ], $overrides);
    }

    public function test_only_the_owner_sets_up_online_booking(): void
    {
        $crew = Crew::factory()->create();

        $this->get('/admin/bookings/settings')->assertRedirect('/login');
        foreach ([$this->editor(), User::factory()->create(['role' => null])] as $user) {
            $this->actingAs($user)->get('/admin/bookings/settings')->assertForbidden();
            $this->actingAs($user)->put('/admin/bookings/settings', $this->settingsPayload())->assertForbidden();
            $this->actingAs($user)->get('/admin/crews')->assertForbidden();
            $this->actingAs($user)->post('/admin/crews', $this->crewPayload())->assertForbidden();
            $this->actingAs($user)->delete("/admin/crews/{$crew->id}")->assertForbidden();
            $this->actingAs($user)->post('/admin/time-off', ['all_day' => true, 'start_date' => '2026-11-10', 'end_date' => '2026-11-10'])->assertForbidden();
        }

        $this->actingAs($this->owner())->get('/admin/bookings/settings')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/bookings/settings')
                ->where('settings.enabled', false)
                ->has('settings.windows', 3)
                ->where('setup.ready', false));
    }

    public function test_the_owner_saves_booking_settings(): void
    {
        $this->actingAs($this->owner())->put('/admin/bookings/settings', $this->settingsPayload())->assertSessionHasNoErrors();

        $settings = Settings::bookings();
        $this->assertSame([
            ['key' => 'morning', 'label' => '8–10 am', 'start' => '08:00', 'end' => '10:00'],
            // New windows get a key from their name.
            ['key' => 'late-morning', 'label' => 'Late morning', 'start' => '10:30', 'end' => '12:00'],
        ], $settings['windows']);
        $this->assertSame(48, $settings['lead_hours']);
        $this->assertSame(15, $settings['buffer_minutes']);
        // The days customers can choose, in order.
        $this->assertSame([1, 3, 5], $settings['days']);
        $this->assertSame(['owner@example.com', 'Office@Example.com'], $settings['recipients']);
        $this->assertSame(['owner@example.com', 'Office@Example.com'], Settings::bookingRecipients());
        $this->assertSame('https://g.page/r/maidora', $settings['review_url']);
    }

    public function test_the_days_customers_can_choose_need_at_least_one_real_weekday(): void
    {
        $owner = $this->owner();

        $this->assertSame(Settings::DEFAULT_BOOKING_DAYS, Settings::bookings()['days']);
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['days' => []]))->assertSessionHasErrors('days');
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['days' => [0, 8]]))->assertSessionHasErrors(['days.0', 'days.1']);
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['days' => [2, 2]]))->assertSessionHasErrors('days.0');

        // Anything malformed saved some other way falls back to Monday to Saturday.
        Settings::set(['bookings.days' => 'weekdays']);
        $this->assertSame([1, 2, 3, 4, 5, 6], Settings::bookings()['days']);
    }

    public function test_an_empty_recipients_box_saves_as_no_addresses(): void
    {
        Settings::set(['bookings.recipients' => ['old@example.com']]);

        // The browser sends "" and the empty-string middleware turns it into null.
        $this->actingAs($this->owner())->put('/admin/bookings/settings', $this->settingsPayload(['recipients' => '']))->assertSessionHasNoErrors();

        $this->assertSame([], Settings::bookings()['recipients']);
    }

    public function test_windows_must_be_on_the_quarter_hour_in_order_and_apart(): void
    {
        $owner = $this->owner();
        $window = fn (string $start, string $end, ?string $key = null) => ['key' => $key, 'label' => "{$start}–{$end}", 'start' => $start, 'end' => $end];

        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['windows' => [$window('08:00', '10:00'), $window('09:30', '11:00')]]))
            ->assertSessionHasErrors('windows');
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['windows' => [$window('10:00', '08:00')]]))
            ->assertSessionHasErrors('windows');
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['windows' => [$window('08:10', '10:00')]]))
            ->assertSessionHasErrors('windows.0.start');
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['windows' => [$window('08:00', '10:00', 'am'), $window('10:00', '12:00', 'am')]]))
            ->assertSessionHasErrors('windows.0.key');
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['windows' => []]))->assertSessionHasErrors('windows');
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['recipients' => 'not-an-email', 'review_url' => 'javascript:alert(1)']))
            ->assertSessionHasErrors(['recipients.0', 'review_url']);

        $this->assertSame(Settings::DEFAULT_BOOKING_WINDOWS, Settings::bookings()['windows']);
    }

    public function test_booking_can_only_be_switched_on_once_a_team_and_a_service_are_ready(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['enabled' => true]))->assertSessionHasErrors('enabled');

        Crew::factory()->working()->create();
        // A bookable service without an hourly rate can't be booked yet.
        $service = Service::factory()->create(['is_bookable' => true, 'duration_base' => 120]);
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['enabled' => true]))->assertSessionHasErrors('enabled');

        $service->update(['hourly_rate' => 4000, 'min_minutes' => 120]);
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['enabled' => true]))->assertSessionHasNoErrors();
        $this->assertTrue(Settings::bookings()['enabled']);
    }

    public function test_the_owner_adds_edits_and_deletes_teams(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post('/admin/crews', $this->crewPayload())->assertSessionHasNoErrors();
        $crew = Crew::query()->sole();
        $this->assertSame([[1, '08:00:00', '16:00:00'], [3, '09:30:00', '15:00:00']], $crew->hours->map(fn ($hour) => [$hour->weekday, $hour->starts_at, $hour->ends_at])->all());

        // Saving replaces the week.
        $this->actingAs($owner)->put("/admin/crews/{$crew->id}", $this->crewPayload([
            'name' => 'Team Ana & Ben', 'is_active' => false, 'hours' => [['weekday' => 6, 'start' => '09:00', 'end' => '13:00']],
        ]))->assertSessionHasNoErrors();
        $crew->refresh();
        $this->assertSame('Team Ana & Ben', $crew->name);
        $this->assertFalse($crew->is_active);
        $this->assertSame([6], $crew->hours->pluck('weekday')->all());

        $this->actingAs($owner)->get('/admin/crews')->assertInertia(fn (Assert $page) => $page
            ->component('admin/crews/index')
            ->where('crews.0.hours.0', ['weekday' => 6, 'start' => '09:00', 'end' => '13:00'])
            ->where('crews.0.upcoming', 0));

        $this->actingAs($owner)->delete("/admin/crews/{$crew->id}")->assertSessionHas('success');
        $this->assertSame(0, Crew::query()->count());
    }

    public function test_team_hours_are_validated(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post('/admin/crews', $this->crewPayload(['hours' => [['weekday' => 1, 'start' => '16:00', 'end' => '08:00']]]))
            ->assertSessionHasErrors('hours.0.end');
        $this->actingAs($owner)->post('/admin/crews', $this->crewPayload(['hours' => [['weekday' => 1, 'start' => '08:00', 'end' => '12:00'], ['weekday' => 1, 'start' => '13:00', 'end' => '15:00']]]))
            ->assertSessionHasErrors('hours.0.weekday');
        $this->actingAs($owner)->post('/admin/crews', $this->crewPayload(['hours' => [['weekday' => 8, 'start' => '08:05', 'end' => '12:00']]]))
            ->assertSessionHasErrors(['hours.0.weekday', 'hours.0.start']);
        $this->actingAs($owner)->post('/admin/crews', $this->crewPayload(['color' => 'neon']))->assertSessionHasErrors('color');

        $this->assertSame(0, Crew::query()->count());
    }

    public function test_a_solo_cleaner_keeps_an_optional_phone_and_address(): void
    {
        $owner = $this->owner();
        $solo = fn (array $overrides = []) => $this->crewPayload(['name' => 'Ana Smith', 'members' => null, 'solo' => true, ...$overrides]);

        $this->actingAs($owner)->post('/admin/crews', $solo(['phone' => '0412 345 678', 'address' => '12 Smith St, Prospect SA 5082']))->assertSessionHasNoErrors();
        $crew = Crew::query()->sole();
        $this->assertSame(['0412 345 678', '12 Smith St, Prospect SA 5082'], [$crew->phone, $crew->address]);

        $this->actingAs($owner)->get('/admin/crews')->assertInertia(fn (Assert $page) => $page
            ->where('crews.0.phone', '0412 345 678')
            ->where('crews.0.address', '12 Smith St, Prospect SA 5082'));

        // Both are optional: clearing them saves nothing.
        $this->actingAs($owner)->put("/admin/crews/{$crew->id}", $solo(['phone' => '', 'address' => '']))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$crew->refresh()->phone, $crew->address]);

        $this->actingAs($owner)->put("/admin/crews/{$crew->id}", $solo(['phone' => str_repeat('1', 41), 'address' => str_repeat('a', 201)]))
            ->assertSessionHasErrors(['phone', 'address']);

        // A team has no contact details of its own.
        $this->actingAs($owner)->post('/admin/crews', $this->crewPayload(['phone' => '0412 345 678', 'address' => 'Somewhere']))->assertSessionHasNoErrors();
        $team = Crew::query()->where('solo', false)->sole();
        $this->assertSame([null, null], [$team->phone, $team->address]);
    }

    public function test_a_team_with_upcoming_bookings_cannot_be_deleted(): void
    {
        $crew = Crew::factory()->working()->create();
        Booking::factory()->at(CarbonImmutable::parse('2026-11-03 09:00'))->create(['crew_id' => $crew->id]);

        $this->actingAs($this->owner())->delete("/admin/crews/{$crew->id}")->assertSessionHas('error');

        $this->assertSame(1, Crew::query()->count());
    }

    public function test_time_off_is_saved_and_flags_the_bookings_inside_it(): void
    {
        $owner = $this->owner();
        $ana = Crew::factory()->working()->create(['name' => 'Team Ana']);
        $ben = Crew::factory()->working()->create(['name' => 'Team Ben']);
        $anasJob = Booking::factory()->at(CarbonImmutable::parse('2026-11-10 09:00'))->create(['crew_id' => $ana->id]);
        $bensJob = Booking::factory()->at(CarbonImmutable::parse('2026-11-10 09:00'))->create(['crew_id' => $ben->id]);
        $cancelled = Booking::factory()->at(CarbonImmutable::parse('2026-11-10 13:00'))->create(['crew_id' => $ana->id, 'status' => BookingStatus::Cancelled]);

        // Whole days: from midnight on the first to midnight after the last.
        $this->actingAs($owner)->post('/admin/time-off', [
            'crew_id' => $ana->id, 'all_day' => true, 'start_date' => '2026-11-10', 'end_date' => '2026-11-11', 'reason' => 'Annual leave',
        ])->assertSessionHas('success', 'Time off added. 1 booking falls inside it and is marked “Needs attention”.');

        $off = TimeOff::query()->sole();
        $this->assertSame('2026-11-10 00:00', $off->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-12 00:00', $off->ends_at->format('Y-m-d H:i'));
        $this->assertTrue($anasJob->fresh()->needs_attention);
        $this->assertSame('Team Ana is off: Annual leave.', $anasJob->fresh()->attention_reason);
        $this->assertFalse($bensJob->fresh()->needs_attention);
        $this->assertFalse($cancelled->fresh()->needs_attention);

        // Part of a day for the whole business flags every team's jobs inside it.
        $this->actingAs($owner)->post('/admin/time-off', [
            'crew_id' => null, 'all_day' => false, 'start_date' => '2026-11-10', 'end_date' => '2026-11-10', 'start_time' => '08:00', 'end_time' => '10:00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('The business is closed.', $bensJob->fresh()->attention_reason);

        $this->actingAs($owner)->post('/admin/time-off', [
            'all_day' => false, 'start_date' => '2026-11-10', 'end_date' => '2026-11-10', 'start_time' => '12:00', 'end_time' => '11:00',
        ])->assertSessionHasErrors('end_time');
        $this->actingAs($owner)->post('/admin/time-off', ['all_day' => true, 'start_date' => '2026-11-12', 'end_date' => '2026-11-10'])
            ->assertSessionHasErrors('end_date');
        // Already over (it's 8 am on 2 November): it would never be shown or used.
        $this->actingAs($owner)->post('/admin/time-off', [
            'all_day' => false, 'start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'start_time' => '06:00', 'end_time' => '07:30',
        ])->assertSessionHasErrors(['end_time' => 'That time has already passed.']);
        $this->actingAs($owner)->post('/admin/time-off', ['all_day' => true, 'start_date' => '2026-11-01', 'end_date' => '2026-11-01'])
            ->assertSessionHasErrors('end_date');
        // Today as a whole day is still useful (it ends tonight).
        $this->actingAs($owner)->post('/admin/time-off', ['all_day' => true, 'start_date' => '2026-11-02', 'end_date' => '2026-11-02'])
            ->assertSessionHasNoErrors();
        TimeOff::query()->latest('id')->first()->delete();

        $this->actingAs($owner)->delete("/admin/time-off/{$off->id}")->assertSessionHas('success');
        $this->assertSame(1, TimeOff::query()->count());
    }

    public function test_editors_cannot_change_teams_or_time_off_and_bad_payloads_are_refused(): void
    {
        $crew = Crew::factory()->working()->create();
        $off = TimeOff::query()->create(['crew_id' => $crew->id, 'starts_at' => '2026-11-10 00:00', 'ends_at' => '2026-11-11 00:00']);
        $editor = $this->editor();

        $this->actingAs($editor)->put("/admin/crews/{$crew->id}", $this->crewPayload())->assertForbidden();
        $this->actingAs($editor)->delete("/admin/time-off/{$off->id}")->assertForbidden();
        $this->assertSame('08:00:00', $crew->hours()->first()->starts_at);

        $owner = $this->owner();
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['windows' => 'morning']))->assertSessionHasErrors('windows');
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['recipients' => ['a@example.com', 5]]))->assertSessionHasErrors('recipients.1');
        $this->actingAs($owner)->post('/admin/time-off', ['crew_id' => 999, 'all_day' => true, 'start_date' => '2026-11-10', 'end_date' => '2026-11-10'])
            ->assertSessionHasErrors('crew_id');
    }

    public function test_a_renamed_window_keeps_its_key_and_flags_keep_their_first_reason(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload())->assertSessionHasNoErrors();

        // The page sends back the key it received after the first save.
        $windows = Settings::bookings()['windows'];
        $windows[1]['label'] = 'Mid-morning';
        $this->actingAs($owner)->put('/admin/bookings/settings', $this->settingsPayload(['windows' => $windows]))->assertSessionHasNoErrors();
        $this->assertSame(['morning', 'late-morning'], array_column(Settings::bookings()['windows'], 'key'));
        $this->assertSame('Mid-morning', Settings::bookings()['windows'][1]['label']);

        $crew = Crew::factory()->working()->create(['name' => 'Team Ana']);
        $job = Booking::factory()->at(CarbonImmutable::parse('2026-11-10 09:00'))->create([
            'crew_id' => $crew->id, 'needs_attention' => true, 'attention_reason' => 'Customer asked to move it.',
        ]);
        $this->actingAs($owner)->post('/admin/time-off', ['crew_id' => $crew->id, 'all_day' => true, 'start_date' => '2026-11-10', 'end_date' => '2026-11-10'])
            ->assertSessionHas('success', 'Time off added. 1 booking falls inside it and is marked “Needs attention”.');
        $this->assertSame('Customer asked to move it.', $job->fresh()->attention_reason);

        // An emptied extra-time field means no extra time.
        $this->actingAs($owner)->post('/admin/prices/extras', ['name' => 'Windows', 'is_published' => true, 'duration_minutes' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, PriceExtra::query()->sole()->duration_minutes);
    }

    public function test_services_and_extras_carry_their_booking_times(): void
    {
        $owner = $this->owner();
        $service = Service::factory()->create();
        $payload = [
            'slug' => $service->slug, 'title' => $service->title, 'short_title' => $service->short_title, 'heading' => $service->heading,
            'tag' => $service->tag, 'summary' => $service->summary, 'cta' => $service->cta, 'icon' => 'sparkles', 'asks_frequency' => false,
            'highlights' => ['Fast'], 'checklist' => [], 'faq_ids' => [], 'is_published' => true,
        ];

        // Bookable needs an hourly rate (and a rate its minimum); the suggested times are optional.
        $this->actingAs($owner)->put("/admin/services/{$service->id}", [...$payload, 'is_bookable' => true])
            ->assertSessionHasErrors('hourly_rate');
        $this->actingAs($owner)->put("/admin/services/{$service->id}", [...$payload, 'is_bookable' => true, 'hourly_rate' => '40'])
            ->assertSessionHasErrors('min_minutes');

        $this->actingAs($owner)->put("/admin/services/{$service->id}", [
            ...$payload, 'is_bookable' => true, 'hourly_rate' => '40', 'min_minutes' => 120,
            'duration_base' => 150, 'duration_per_bedroom' => 30, 'duration_per_bathroom' => 0,
        ])->assertSessionHasNoErrors();
        $service->refresh();
        $this->assertTrue($service->is_bookable);
        $this->assertSame([150, 30, 0], [$service->duration_base, $service->duration_per_bedroom, $service->duration_per_bathroom]);

        // Forms that don't send the booking fields leave them alone.
        $this->actingAs($owner)->put("/admin/services/{$service->id}", $payload)->assertSessionHasNoErrors();
        $this->assertTrue($service->fresh()->is_bookable);

        $this->actingAs($owner)->post('/admin/prices/extras', ['name' => 'Oven', 'is_published' => true, 'duration_minutes' => 30])
            ->assertSessionHasNoErrors();
        $this->assertSame(30, PriceExtra::query()->sole()->duration_minutes);
        // Up to 4 hours, in quarter hours like planned times.
        foreach ([999, 20] as $minutes) {
            $this->actingAs($owner)->post('/admin/prices/extras', ['name' => 'Fridge', 'is_published' => true, 'duration_minutes' => $minutes])
                ->assertSessionHasErrors('duration_minutes');
        }
    }
}
