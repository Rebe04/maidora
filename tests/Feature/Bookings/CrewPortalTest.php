<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Mail\Bookings\CrewNoteMail;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\User;
use App\Notifications\CleanerInvitation;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CrewPortalTest extends TestCase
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
        return Booking::factory()->at(CarbonImmutable::parse($start))->create(['crew_id' => $this->crew->id, 'status' => BookingStatus::Confirmed, 'price_estimate' => 19900, ...$attributes]);
    }

    public function test_a_cleaner_sees_only_their_teams_jobs_what_to_collect_and_access_codes_only_on_the_day(): void
    {
        $service = Service::factory()->create(['highlights' => ['Weekly visits'], 'checklist' => ['Kitchen benches', 'Bathrooms']]);
        $today = $this->job('2026-11-02 09:00', ['service_id' => $service->id]);
        $today->address->update(['access_instructions' => 'Key safe 4821']);
        $today->customer->update(['phone' => '0412 345 678']);
        // The final price, once the office has set it, is what's collected.
        $later = $this->job('2026-11-04 09:00', ['price_final' => 21050]);
        $later->address->update(['access_instructions' => 'Gate 1111']);
        $this->job('2026-11-03 09:00', ['status' => BookingStatus::Cancelled]);
        $this->job('2026-11-25 09:00'); // Beyond two weeks.
        Booking::factory()->at(CarbonImmutable::parse('2026-11-02 10:00'))->create(['crew_id' => Crew::factory()->create()->id, 'status' => BookingStatus::Confirmed]);

        $response = $this->actingAs($this->cleaner)->get('/crew')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('crew/index')
            ->count('jobs', 2)
            ->where('jobs.0.id', $today->id)
            ->where('jobs.0.access', 'Key safe 4821')
            ->where('jobs.0.phone', '0412 345 678')
            ->where('jobs.0.checklist', ['Kitchen benches', 'Bathrooms'])
            ->where('jobs.1.id', $later->id)
            ->where('jobs.1.access', null)
            ->where('jobs.1.phone', null)
            ->where('jobs.0.toCollect', 19900)
            ->where('jobs.1.toCollect', 21050));
        $this->assertStringNotContainsString('Gate 1111', $response->getContent());
    }

    public function test_the_office_and_the_cleaner_share_notes_on_a_job_but_internal_notes_stay_in_the_office(): void
    {
        $job = $this->job('2026-11-04 09:00');
        $owner = $this->owner();

        $this->actingAs($owner)->post("/admin/bookings/{$job->id}/notes", ['body' => 'Bring the ladder', 'for_crew' => true])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post("/admin/bookings/{$job->id}/notes", ['body' => 'Paid late last time', 'for_crew' => false]);
        // Only a booking's notes can go to a cleaner.
        $quote = QuoteRequest::factory()->create();
        $this->actingAs($owner)->post("/admin/quotes/{$quote->id}/notes", ['body' => 'Call back', 'for_crew' => true]);
        $this->assertFalse($quote->notes()->sole()->for_crew);

        $this->actingAs($this->cleaner)->post("/crew/jobs/{$job->id}/note", ['body' => 'Will do'])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->cleaner)->get('/crew')->assertInertia(fn (Assert $page) => $page
            ->count('jobs.0.messages', 2)
            ->where('jobs.0.messages.0.body', 'Bring the ladder')
            ->where('jobs.0.messages.0.from', $owner->name)
            ->where('jobs.0.messages.1.body', 'Will do')
            ->where('jobs.0.messages.1.from', 'You'));
        $this->assertStringNotContainsString('Paid late last time', $response->getContent());

        // The office sees all three, marked.
        $this->actingAs($owner)->get("/admin/bookings/{$job->id}")->assertInertia(fn (Assert $page) => $page
            ->count('notes', 3)
            ->where('notes', fn ($notes) => collect($notes)->firstWhere('body', 'Paid late last time')['forCrew'] === false));
    }

    public function test_cleaners_stay_out_of_the_admin_and_staff_out_of_the_jobs_app(): void
    {
        $this->actingAs($this->cleaner)->get('/admin')->assertForbidden();
        $this->actingAs($this->cleaner)->get('/admin/bookings')->assertForbidden();
        $this->actingAs($this->editor())->get('/crew')->assertForbidden();

        // Not offered as someone to assign a quote to.
        $this->actingAs($this->owner())->get('/admin/quotes')->assertInertia(fn (Assert $page) => $page->where('team', fn ($team) => collect($team)->pluck('name')->doesntContain('Ana Cleaner')));
    }

    public function test_signing_in_takes_a_cleaner_to_their_jobs(): void
    {
        $this->cleaner->update(['password' => 'secret-password-1']);

        // Even after following an admin link first.
        $this->get('/admin/bookings')->assertRedirect('/login');
        $this->post('/login', ['email' => $this->cleaner->email, 'password' => 'secret-password-1'])->assertRedirect('/crew');

        $this->actingAs($this->cleaner)->get('/dashboard')->assertRedirect('/crew');
        $this->actingAs($this->editor())->get('/dashboard')->assertRedirect('/admin');
        // The admin's account pages aren't theirs.
        $this->actingAs($this->cleaner)->get('/settings/profile')->assertForbidden();
        $this->actingAs($this->editor())->get('/settings/profile')->assertOk();
    }

    public function test_notes_show_on_the_day_and_deleting_a_team_closes_accounts_left_without_one(): void
    {
        $this->job('2026-11-02 09:00', ['customer_notes' => 'Door code 2580']);
        $this->job('2026-11-04 09:00', ['customer_notes' => 'Gate code 1111']);

        $this->actingAs($this->cleaner)->get('/crew')->assertInertia(fn (Assert $page) => $page->where('jobs.0.notes', 'Door code 2580')->where('jobs.1.notes', null));

        Booking::query()->delete();
        $other = Crew::factory()->create();
        $both = User::factory()->create(['role' => UserRole::Cleaner]);
        $this->crew->cleaners()->attach($both);
        $other->cleaners()->attach($both);

        $this->actingAs($this->owner())->delete("/admin/crews/{$this->crew->id}")->assertSessionHasNoErrors();
        $this->assertNull(User::query()->find($this->cleaner->id));
        $this->assertNotNull(User::query()->find($both->id));
    }

    public function test_start_finish_and_notes_are_recorded_for_their_jobs_only(): void
    {
        $today = $this->job('2026-11-02 09:00');
        $future = $this->job('2026-11-04 09:00');
        $other = Booking::factory()->at(CarbonImmutable::parse('2026-11-02 10:00'))->create(['crew_id' => Crew::factory()->create()->id, 'status' => BookingStatus::Confirmed]);

        $this->actingAs($this->cleaner)->post("/crew/jobs/{$today->id}/start")->assertSessionHas('success');
        $this->actingAs($this->cleaner)->post("/crew/jobs/{$today->id}/start");
        $this->actingAs($this->cleaner)->post("/crew/jobs/{$today->id}/finish");
        $this->assertSame(1, $today->events()->where('type', 'started')->count());
        $this->assertSame('Clean finished by Ana Cleaner', $today->events()->where('type', 'finished')->sole()->describe());

        $this->actingAs($this->cleaner)->post("/crew/jobs/{$future->id}/start")->assertForbidden();
        $this->actingAs($this->cleaner)->post("/crew/jobs/{$other->id}/start")->assertNotFound();
        $this->actingAs($this->cleaner)->post("/crew/jobs/{$other->id}/note", ['body' => 'Hi'])->assertNotFound();

        $this->actingAs($this->cleaner)->post("/crew/jobs/{$future->id}/note", ['body' => 'Will need a ladder'])->assertSessionHasNoErrors();
        $this->assertSame('Will need a ladder', $future->notes()->sole()->body);
    }

    public function test_a_cleaners_note_is_emailed_to_the_people_who_look_after_bookings(): void
    {
        Mail::fake();
        Settings::set(['bookings.recipients' => ['bookings@example.com']]);
        $job = $this->job('2026-11-04 09:00');

        $this->actingAs($this->cleaner)->post("/crew/jobs/{$job->id}/note", ['body' => 'The side gate is locked'])->assertSessionHasNoErrors();

        Mail::assertQueued(CrewNoteMail::class, function (CrewNoteMail $mail) use ($job) {
            $html = $mail->render();

            return $mail->hasTo('bookings@example.com')
                && $mail->booking->is($job)
                && str_contains($mail->envelope()->subject, 'Ana Cleaner')
                && str_contains($mail->envelope()->subject, $job->reference)
                && str_contains($html, 'The side gate is locked')
                && str_contains($html, route('admin.bookings.show', $job));
        });
    }

    public function test_the_owner_adds_invites_and_removes_cleaners(): void
    {
        Notification::fake();
        $owner = $this->owner();

        $this->actingAs($owner)->post("/admin/crews/{$this->crew->id}/cleaners", ['name' => 'Ben Cleaner', 'email' => 'Ben@Example.com'])->assertSessionHasNoErrors();
        $ben = User::query()->where('email', 'ben@example.com')->sole();
        $this->assertSame(UserRole::Cleaner, $ben->role);
        $this->assertTrue($this->crew->cleaners()->whereKey($ben->id)->exists());
        Notification::assertSentTo($ben, CleanerInvitation::class);

        // A staff member's email can't become a cleaner.
        $this->actingAs($owner)->post("/admin/crews/{$this->crew->id}/cleaners", ['name' => 'Editor', 'email' => $this->editor()->email])->assertSessionHasErrors('email');
        // Only the owner manages teams.
        $this->actingAs($this->editor())->post("/admin/crews/{$this->crew->id}/cleaners", ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();

        $this->actingAs($owner)->get('/admin/crews')->assertInertia(fn (Assert $page) => $page->has('crews.0.cleaners', 2));

        $this->actingAs($owner)->delete("/admin/crews/{$this->crew->id}/cleaners/{$ben->id}")->assertSessionHasNoErrors();
        $this->assertNull(User::query()->find($ben->id));
    }
}
