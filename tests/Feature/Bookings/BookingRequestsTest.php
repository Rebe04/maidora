<?php

namespace Tests\Feature\Bookings;

use App\Bookings\BookingPlacer;
use App\Enums\BookingStatus;
use App\Mail\Bookings\BookingCancelled;
use App\Mail\Bookings\BookingRequested;
use App\Mail\Bookings\BookingRescheduled;
use App\Mail\Bookings\TeamBookingMail;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\Page;
use App\Models\Service;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * A website booking is a request (2026-12-21): until the office agrees a time with the
 * customer, nobody is shown its placeholder day, only what the customer asked for.
 */
class BookingRequestsTest extends TestCase
{
    use RefreshDatabase;

    private Service $service;

    private Crew $crew;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 8 am.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        Settings::set(['bookings.recipients' => ['bookings@example.com'], 'business.phone' => '08 8000 0000']);
        $this->service = Service::factory()->create(['title' => 'Regular Domestic Cleaning', 'is_bookable' => true, 'hourly_rate' => 4000, 'booking_fee' => 2500]);
        $this->crew = Crew::factory()->working('08:00', '16:00')->create();
    }

    /** A weekly clean asked for twice a week, on Wednesdays or Fridays, mornings, as soon as possible; waiting on Wednesday. */
    private function request(array $attributes = []): Booking
    {
        return Booking::factory()->at(CarbonImmutable::parse('2026-11-04 08:00'))->create([
            'service_id' => $this->service->id,
            'service_title' => 'Regular Domestic Cleaning',
            'frequency' => 'weekly',
            'window_key' => 'morning',
            'window_label' => '8–11 am',
            'crew_id' => null,
            'needs_attention' => true,
            'attention_reason' => BookingPlacer::REQUEST_REASON,
            'placeholder_time' => true,
            'preferred_days' => [3, 5],
            'preferred_window' => 'morning',
            'preferred_date' => null,
            'visits_per_week' => 2,
            'price_estimate' => 16500,
            'booking_fee' => 2500,
            ...$attributes,
        ]);
    }

    private function signed(Booking $booking, string $route): string
    {
        return URL::temporarySignedRoute($route, $booking->manageExpiry(), ['reference' => $booking->reference]);
    }

    public function test_the_emails_about_a_request_show_the_customers_preferences_not_a_day(): void
    {
        $booking = $this->request();

        $mail = new BookingRequested($booking);
        $html = $mail->render();
        foreach (['Days that suit', 'Wed, Fri', '8–11 am', 'As soon as possible', 'Cleans a week', 'call you soon to agree the day'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Wednesday 4 November', $html);
        $this->assertSame([], $mail->attachments());

        $team = new TeamBookingMail($booking, 'requested');
        $this->assertSame("New booking request: Regular Domestic Cleaning in {$booking->address->suburb}, Wed, Fri, 8–11 am", $team->envelope()->subject);
        $teamHtml = $team->render();
        $this->assertStringContainsString('Call the customer to agree the day, the time and the cleaner', $teamHtml);
        $this->assertStringContainsString('Wed, Fri', $teamHtml);
        $this->assertStringNotContainsString('Wednesday 4 November', $teamHtml);

        // A start day asked for, and any day.
        $later = $this->request(['preferred_days' => ['any'], 'preferred_date' => '2026-11-12', 'visits_per_week' => 1, 'frequency' => 'once']);
        $html = (new BookingRequested($later))->render();
        $this->assertStringContainsString('Any day', $html);
        $this->assertStringContainsString('From Thursday 12 November', $html);
        $this->assertStringNotContainsString('Cleans a week', $html);
    }

    public function test_once_the_office_places_or_confirms_it_its_time_is_the_agreed_one(): void
    {
        $editor = $this->editor();

        $moved = $this->request();
        $this->actingAs($editor)->post("/admin/bookings/{$moved->id}/move", ['date' => '2026-11-06', 'mode' => 'exact', 'start_time' => '09:00', 'crew_id' => $this->crew->id, 'notify' => true])
            ->assertSessionHasNoErrors();
        $moved->refresh();
        $this->assertFalse($moved->hasPlaceholderTime());
        $this->assertTrue($moved->isRequest());
        Mail::assertQueued(BookingRescheduled::class, function (BookingRescheduled $mail) {
            $html = $mail->render();

            return $mail->envelope()->subject === 'Your clean is set for Fri 6 Nov, 8–11 am'
                && str_contains($html, 'Friday 6 November')
                && ! str_contains($html, 'It was on');
        });

        $confirmed = $this->request();
        $this->actingAs($editor)->patch("/admin/bookings/{$confirmed->id}/status", ['status' => 'confirmed', 'notify' => false])->assertSessionHasNoErrors();
        $this->assertFalse($confirmed->fresh()->hasPlaceholderTime());

        $sorted = $this->request();
        $this->actingAs($editor)->patch("/admin/bookings/{$sorted->id}", ['dismiss_attention' => true])->assertSessionHasNoErrors();
        $this->assertFalse($sorted->fresh()->hasPlaceholderTime());

        // Declined or cancelled, it still never got a day: the email shows what was asked for.
        $cancelled = $this->request();
        $this->actingAs($editor)->patch("/admin/bookings/{$cancelled->id}/status", ['status' => 'cancelled', 'notify' => true])->assertSessionHasNoErrors();
        Mail::assertQueued(BookingCancelled::class, fn (BookingCancelled $mail) => $mail->booking->is($cancelled)
            && str_contains($mail->render(), 'Wed, Fri')
            && ! str_contains($mail->render(), 'Wednesday 4 November')
            && $mail->attachments() === []);
    }

    public function test_the_customer_link_shows_the_preferences_and_only_cancels_a_request(): void
    {
        // Within the 24-hour cut-off: a request nobody agreed can still be withdrawn.
        $booking = $this->request(['starts_at' => '2026-11-02 14:00', 'ends_at' => '2026-11-02 17:00']);

        $this->get($booking->manageUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('booking-manage')
            ->where('booking.request', true)
            ->where('booking.preferences.0', ['label' => 'Days that suit', 'value' => 'Wed, Fri'])
            ->where('booking.preferences.2', ['label' => 'Start', 'value' => 'As soon as possible'])
            ->where('canMove', false)
            ->where('canCancel', true));

        $this->post($this->signed($booking, 'bookings.manage.reschedule'), ['date' => '2026-11-06', 'window_key' => 'morning'])
            ->assertSessionHasErrors(['form' => 'We’ll call you to agree the day and time. If something has changed, please call us on 08 8000 0000.']);
        $this->assertTrue($booking->fresh()->starts_at->eq(CarbonImmutable::parse('2026-11-02 14:00')));

        $this->post($this->signed($booking, 'bookings.manage.cancel'), ['reason' => 'Found someone else'])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'cancelled' && str_contains($mail->render(), 'Wed, Fri'));

        // Placed by the office but not confirmed yet: its day shows, and the office still arranges any change.
        $placed = $this->request(['placeholder_time' => false]);
        $this->get($placed->manageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('booking.preferences', null)
            ->where('booking.date', '2026-11-04')
            ->where('canMove', false)
            ->where('canCancel', true));
    }

    public function test_the_admin_marks_requests_and_shows_what_the_customer_asked_for(): void
    {
        $editor = $this->editor();
        $booking = $this->request();
        $office = Booking::factory()->at(CarbonImmutable::parse('2026-11-05 09:00'))->create(['crew_id' => $this->crew->id, 'source' => 'admin']);

        $this->actingAs($editor)->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page
            ->where('booking.isRequest', true)
            ->where('booking.preferences.0.value', 'Wed, Fri')
            ->where('booking.preferences.3', ['label' => 'Cleans a week', 'value' => '2'])
            ->where('booking.visitsPerWeek', 2)
            ->where('booking.canAddDay', true)
            ->where('booking.addedDays', []));
        $this->actingAs($editor)->get("/admin/bookings/{$office->id}")->assertInertia(fn (Assert $page) => $page
            ->where('booking.isRequest', false)
            ->where('booking.preferences', null)
            ->where('booking.canAddDay', false));

        $this->actingAs($editor)->get('/admin/bookings?tab=pending')->assertInertia(fn (Assert $page) => $page
            ->where('bookings.data.0.reference', $booking->reference)
            ->where('bookings.data.0.isRequest', true)
            ->where('bookings.data.1.isRequest', false));
        $this->actingAs($editor)->get('/admin/bookings/calendar?view=week&date=2026-11-04')->assertInertia(fn (Assert $page) => $page
            ->where('bookings.0.isRequest', true)
            ->where('bookings.1.isRequest', false));
    }

    public function test_another_weekly_day_is_the_same_clean_as_a_booking_of_its_own(): void
    {
        $editor = $this->editor();
        $booking = $this->request();

        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/another-day", ['date' => '2026-11-06', 'mode' => 'exact', 'start_time' => '09:00', 'crew_id' => $this->crew->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $copy = Booking::query()->whereKeyNot($booking->id)->sole();
        $this->assertSame(BookingStatus::Pending, $copy->status);
        $this->assertTrue($copy->starts_at->eq(CarbonImmutable::parse('2026-11-06 09:00')));
        $this->assertSame($this->crew->id, $copy->crew_id);
        $this->assertSame([$booking->customer_id, $booking->address_id, $booking->service_id, 'weekly'], [$copy->customer_id, $copy->address_id, $copy->service_id, $copy->frequency->value]);
        // The booking fee is paid once, with the first day.
        $this->assertSame([14000, 0, 180], [$copy->price_estimate, $copy->booking_fee, $copy->duration_minutes]);
        $this->assertNull($copy->preferred_days);
        $this->assertFalse($copy->needs_attention);
        // Nothing to tell the customer until it's confirmed.
        Mail::assertNotQueued(BookingRequested::class);

        $this->actingAs($editor)->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page
            ->where('booking.addedDays', [['id' => $copy->id, 'reference' => $copy->reference]]));
        $this->assertContains("Another day of the week for {$booking->reference} by {$editor->name}", $copy->events()->with('user')->get()->map->describe()->all());

        // Confirmed, it plans its own weekly visits.
        $this->actingAs($editor)->patch("/admin/bookings/{$copy->id}/status", ['status' => 'confirmed', 'notify' => false])->assertSessionHasNoErrors();
        $this->assertNotNull($copy->fresh()->series_id);
    }

    public function test_only_a_weekly_clean_wanted_more_than_once_a_week_gets_another_day(): void
    {
        $editor = $this->editor();
        $payload = ['date' => '2026-11-06', 'mode' => 'exact', 'start_time' => '09:00', 'crew_id' => $this->crew->id];

        foreach ([$this->request(['frequency' => 'fortnightly', 'visits_per_week' => 1]), $this->request(['visits_per_week' => 1]), $this->request(['status' => BookingStatus::Cancelled])] as $booking) {
            $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/another-day", $payload)->assertSessionHas('error');
        }
        $this->assertSame(3, Booking::query()->count());

        // A clash with the crew's other job needs "Add anyway".
        $booking = $this->request();
        Booking::factory()->at(CarbonImmutable::parse('2026-11-06 09:00'))->create(['crew_id' => $this->crew->id, 'status' => BookingStatus::Confirmed]);
        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/another-day", $payload)->assertSessionHasErrors('conflicts');
        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/another-day", [...$payload, 'override' => true])->assertSessionHasNoErrors();
        $this->assertSame(6, Booking::query()->count());
    }

    public function test_the_book_pages_old_default_texts_are_updated_but_not_the_owners_own(): void
    {
        $page = Page::forKey('book');
        $page->update(['content' => array_replace_recursive($page->content, [
            'success' => ['pending_body' => 'We’ll check our teams’ schedule and confirm your booking by email, usually within one business day. The time you chose is held for you meanwhile.'],
            'guide' => ['when_note' => 'Choose whatever suits you best.'],
        ])]);

        $migration = require database_path('migrations/2026_12_21_000003_update_book_page_texts_for_requests.php');
        $migration->up();

        $content = $page->refresh()->content;
        $this->assertStringStartsWith('We’ll call you, usually within one business day', $content['success']['pending_body']);
        $this->assertSame('Choose whatever suits you best.', $content['guide']['when_note']);
    }
}
