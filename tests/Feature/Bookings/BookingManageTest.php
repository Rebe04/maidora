<?php

namespace Tests\Feature\Bookings;

use App\Bookings\SeriesGenerator;
use App\Enums\BookingFrequency;
use App\Enums\BookingStatus;
use App\Mail\Bookings\BookingCancelled;
use App\Mail\Bookings\BookingRescheduled;
use App\Mail\Bookings\TeamBookingMail;
use App\Models\Booking;
use App\Models\Crew;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingManageTest extends TestCase
{
    use RefreshDatabase;
    use WithTwoHourWindows;

    private Crew $crew;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 8 am. Cut-off: 48 hours.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        $this->useTwoHourWindows();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        Settings::set(['bookings.recipients' => ['bookings@example.com'], 'business.phone' => '08 8000 0000']);
        $this->crew = Crew::factory()->working('08:00', '16:00')->create();
    }

    private function booking(string $start = '2026-11-05 08:00', array $attributes = []): Booking
    {
        return Booking::factory()->at(CarbonImmutable::parse($start), 180)->create(['crew_id' => $this->crew->id, 'status' => BookingStatus::Confirmed, 'window_key' => 'morning', ...$attributes]);
    }

    private function signed(Booking $booking, string $route = 'bookings.manage'): string
    {
        return URL::temporarySignedRoute($route, $booking->manageExpiry(), ['reference' => $booking->reference]);
    }

    public function test_the_link_needs_a_valid_signature_that_expires_a_week_after_the_visit(): void
    {
        $booking = $this->booking();

        $this->get("/bookings/{$booking->reference}/manage")->assertForbidden();
        $this->get($this->signed($booking).'x')->assertForbidden();
        $this->post("/bookings/{$booking->reference}/cancel")->assertForbidden();
        $this->getJson("/bookings/{$booking->reference}/availability?month=2026-11")->assertForbidden();

        $this->get($booking->manageUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('booking-manage')
            ->where('booking.reference', $booking->reference)
            ->where('canMove', true)->where('canCancel', true)
            ->missing('booking.accessInstructions'));
        $this->assertStringContainsString('noindex', $this->get($booking->manageUrl())->getContent());

        $url = $booking->manageUrl();
        $this->travelTo(CarbonImmutable::parse('2026-11-12 11:01'));
        $this->get($url)->assertForbidden();
    }

    public function test_the_customer_moves_their_booking_and_hears_back_with_the_team(): void
    {
        $booking = $this->booking();

        // Its own time counts as free; Saturday nobody works.
        $this->getJson($this->signed($booking, 'bookings.manage.availability').'&month=2026-11')->assertOk()
            ->assertJsonPath('days.2026-11-05', ['morning', 'midday', 'afternoon'])
            ->assertJsonPath('days.2026-11-07', []);

        $this->from($booking->manageUrl())->post($this->signed($booking, 'bookings.manage.reschedule'), ['date' => '2026-11-06', 'window_key' => 'midday'])
            ->assertRedirect($booking->manageUrl())->assertSessionHasNoErrors();

        $this->assertSame('2026-11-06 10:00', $booking->fresh()->starts_at->format('Y-m-d H:i'));
        Mail::assertQueued(BookingRescheduled::class);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'rescheduled');
    }

    public function test_a_taken_time_is_refused(): void
    {
        $booking = $this->booking();
        $this->booking('2026-11-06 08:00');

        $this->post($this->signed($booking, 'bookings.manage.reschedule'), ['date' => '2026-11-06', 'window_key' => 'morning'])
            ->assertSessionHasErrors(['window_key' => 'Sorry, that time has just been taken. Please choose another.']);
        $this->assertSame('2026-11-05', $booking->fresh()->starts_at->toDateString());
    }

    public function test_cancelling_works_before_the_cut_off_and_not_after(): void
    {
        // Less than 24 hours away.
        $soon = $this->booking('2026-11-03 07:00');
        $this->get($soon->manageUrl())->assertInertia(fn (Assert $page) => $page->where('canMove', false)->where('canCancel', false));
        $this->post($this->signed($soon, 'bookings.manage.cancel'))->assertSessionHasErrors(['form' => 'This booking can’t be changed online any more. Please call us on 08 8000 0000.']);
        $this->post($this->signed($soon, 'bookings.manage.reschedule'), ['date' => '2026-11-06', 'window_key' => 'morning'])->assertSessionHasErrors('form');
        $this->assertSame(BookingStatus::Confirmed, $soon->fresh()->status);

        $later = $this->booking('2026-11-05 08:00', ['confirmed_at' => now()]);
        $this->post($this->signed($later, 'bookings.manage.cancel'), ['reason' => 'Away that week'])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::Cancelled, $later->fresh()->status);
        $this->assertSame('customer', $later->fresh()->cancelled_by);
        Mail::assertQueued(BookingCancelled::class);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'cancelled');

        // Sent again (a double tap): it's already done, and nobody is emailed twice.
        $this->post($this->signed($later, 'bookings.manage.cancel'))->assertSessionHasNoErrors()->assertSessionHas('success', 'Your booking is cancelled.');
        Mail::assertQueued(BookingCancelled::class, 1);
    }

    public function test_skipping_a_regular_visit_leaves_the_others(): void
    {
        $first = $this->booking('2026-11-04 08:00');
        $series = SeriesGenerator::make()->startFrom($first, BookingFrequency::Weekly);
        $visits = Booking::query()->where('series_id', $series->id)->orderBy('starts_at')->get();
        $this->assertGreaterThan(2, $visits->count());
        $second = $visits[1];

        $this->get($second->manageUrl())->assertInertia(fn (Assert $page) => $page->where('booking.regular', true));
        $this->post($this->signed($second, 'bookings.manage.cancel'))->assertSessionHasNoErrors()->assertSessionHas('success', 'This visit is skipped. Your next visits stay as they are.');

        $this->assertSame(BookingStatus::Cancelled, $second->fresh()->status);
        $this->assertSame('Skipped this visit', $second->fresh()->cancel_reason);
        $this->assertSame($visits->count() - 1, Booking::query()->where('series_id', $series->id)->holdingSlot()->count());

        // The planner never brings a skipped date back.
        SeriesGenerator::make()->generate($series->fresh());
        $this->assertSame(BookingStatus::Cancelled, $second->fresh()->status);
        $this->assertSame(1, Booking::query()->where('series_id', $series->id)->whereDate('starts_at', $second->starts_at->toDateString())->count());
    }

    public function test_the_links_work_even_with_online_booking_switched_off(): void
    {
        Settings::set(['bookings.enabled' => false]);
        $booking = $this->booking();

        $this->get($booking->manageUrl())->assertOk();
    }
}
