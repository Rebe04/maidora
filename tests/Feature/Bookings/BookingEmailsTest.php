<?php

namespace Tests\Feature\Bookings;

use App\Bookings\BookingTransitions;
use App\Bookings\Ics;
use App\Enums\BookingStatus;
use App\Events\Bookings\BookingCreated;
use App\Events\Bookings\BookingRescheduled;
use App\Mail\Bookings\BookingCancelled;
use App\Mail\Bookings\BookingConfirmed;
use App\Mail\Bookings\BookingDeclined;
use App\Mail\Bookings\BookingRequested;
use App\Mail\Bookings\BookingRescheduled as BookingRescheduledMail;
use App\Mail\Bookings\BookingThanks;
use App\Mail\Bookings\TeamBookingMail;
use App\Models\Booking;
use App\Models\BookingSeries;
use App\Models\Customer;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 8 am (Adelaide is on daylight time, UTC+10:30).
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        Settings::set(['bookings.recipients' => ['bookings@example.com'], 'business.email' => 'hello@maidora.test']);
        Mail::fake();
    }

    private function booking(array $attributes = []): Booking
    {
        return Booking::factory()->at(CarbonImmutable::parse('2026-11-03 09:00'), 180)->create([
            'customer_id' => Customer::findByEmail('ana@example.com') ?? Customer::factory()->create(['name' => 'Ana Smith', 'email' => 'ana@example.com']),
            'price_estimate' => 19900,
            ...$attributes,
        ]);
    }

    public function test_a_new_booking_emails_the_customer_and_the_website_ones_the_team(): void
    {
        $confirmed = $this->booking(['status' => BookingStatus::Confirmed]);
        BookingCreated::dispatch($confirmed, 'team', true);
        Mail::assertQueued(BookingConfirmed::class, fn (BookingConfirmed $mail) => $mail->hasTo('ana@example.com') && $mail->booking->is($confirmed));
        Mail::assertNotQueued(TeamBookingMail::class);

        $pending = $this->booking();
        BookingCreated::dispatch($pending, 'customer', true);
        Mail::assertQueued(BookingRequested::class, fn (BookingRequested $mail) => $mail->booking->is($pending));
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'requested' && $mail->hasTo('bookings@example.com'));

        // The team chose not to tell the customer.
        Mail::fake();
        BookingCreated::dispatch($this->booking(['status' => BookingStatus::Confirmed]), 'team', false);
        Mail::assertNothingQueued();
    }

    public function test_status_changes_send_the_matching_email(): void
    {
        $booking = $this->booking();
        BookingTransitions::apply($booking, BookingStatus::Confirmed);
        Mail::assertQueued(BookingConfirmed::class);

        $declined = $this->booking();
        BookingTransitions::apply($declined, BookingStatus::Declined, 'We’re fully booked <b>that</b> week.');
        Mail::assertQueued(BookingDeclined::class, function (BookingDeclined $mail) {
            $html = $mail->render();

            return str_contains($html, 'fully booked &lt;b&gt;that&lt;/b&gt; week') && ! str_contains($html, '<b>that</b>');
        });

        BookingTransitions::apply($booking->fresh(), BookingStatus::Cancelled, 'Internal note', 'team', null, false);
        Mail::assertNotQueued(BookingCancelled::class);

        // The customer cancelling: they hear back, and so does the team.
        $mine = $this->booking(['status' => BookingStatus::Confirmed, 'confirmed_at' => now()]);
        BookingTransitions::apply($mine, BookingStatus::Cancelled, 'Away that week', 'customer', null, false);
        Mail::assertQueued(BookingCancelled::class, fn (BookingCancelled $mail) => $mail->booking->is($mine) && count($mail->attachments()) === 1);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'cancelled' && str_contains($mail->render(), 'Away that week'));
    }

    public function test_thanks_go_after_a_one_off_clean_or_the_first_regular_visit(): void
    {
        Settings::set(['bookings.review_url' => 'https://g.page/r/maidora/review']);
        $done = $this->booking(['status' => BookingStatus::Confirmed, 'starts_at' => CarbonImmutable::parse('2026-11-01 09:00'), 'ends_at' => CarbonImmutable::parse('2026-11-01 12:00')]);
        BookingTransitions::apply($done, BookingStatus::Completed);
        Mail::assertQueued(BookingThanks::class, fn (BookingThanks $mail) => str_contains($mail->render(), 'https://g.page/r/maidora/review'));

        $series = BookingSeries::query()->create([
            'customer_id' => $done->customer_id, 'address_id' => $done->address_id, 'service_id' => null, 'service_title' => 'Regular Domestic Cleaning',
            'bedrooms' => '3', 'bathrooms' => '2', 'frequency' => 'weekly', 'weekday' => 7, 'window_key' => 'morning', 'start_time' => '09:00:00',
            'duration_minutes' => 180, 'starts_on' => '2026-10-25', 'status' => 'active',
        ]);
        Booking::factory()->at(CarbonImmutable::parse('2026-10-25 09:00'))->create(['customer_id' => $done->customer_id, 'series_id' => $series->id, 'status' => BookingStatus::Completed]);
        $second = $this->booking(['series_id' => $series->id, 'status' => BookingStatus::Confirmed, 'starts_at' => CarbonImmutable::parse('2026-11-01 13:00'), 'ends_at' => CarbonImmutable::parse('2026-11-01 16:00')]);
        Mail::fake();
        BookingTransitions::apply($second, BookingStatus::Completed);
        Mail::assertNotQueued(BookingThanks::class);
    }

    public function test_a_move_sends_the_new_time_and_the_customers_own_moves_reach_the_team(): void
    {
        $booking = $this->booking(['status' => BookingStatus::Confirmed]);
        $from = $booking->starts_at;
        $booking->update(['starts_at' => $from->addDay(), 'ends_at' => $from->addDay()->addMinutes(180)]);

        BookingRescheduled::dispatch($booking, $from, 'team', true);
        Mail::assertQueued(BookingRescheduledMail::class, fn (BookingRescheduledMail $mail) => str_contains($mail->render(), 'It was on Tuesday 3 November') && count($mail->attachments()) === 1);
        Mail::assertNotQueued(TeamBookingMail::class);

        BookingRescheduled::dispatch($booking, $from, 'customer', false);
        Mail::assertQueued(BookingRescheduledMail::class, 2);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'rescheduled');
    }

    public function test_anonymised_customers_get_nothing_and_the_website_is_capped_per_address(): void
    {
        $gone = $this->booking(['status' => BookingStatus::Confirmed]);
        $gone->customer->forceFill(['email' => "removed-{$gone->customer_id}@anonymised.invalid"])->save();
        BookingCreated::dispatch($gone->fresh(), 'team', true);
        Mail::assertNothingQueued();

        foreach (range(1, 4) as $ignored) {
            BookingCreated::dispatch($this->booking(), 'customer', true);
        }
        Mail::assertQueued(BookingRequested::class, 3);
        // The team still hears about every request.
        Mail::assertQueued(TeamBookingMail::class, 4);
    }

    public function test_the_calendar_file(): void
    {
        $booking = $this->booking(['status' => BookingStatus::Confirmed, 'reference' => 'MD-ABCDE', 'service_title' => 'Deep clean; kitchen, oven']);
        $ics = Ics::for($booking);

        $this->assertStringContainsString("METHOD:REQUEST\r\n", $ics);
        $this->assertStringContainsString('UID:MD-ABCDE@', $ics);
        $this->assertStringContainsString("SEQUENCE:0\r\n", $ics);
        // From the start of its 8–10 am window: 8:00 am in Adelaide on 3 November (UTC+10:30) is 9:30 pm UTC the day before.
        $this->assertStringContainsString("DTSTART:20261102T213000Z\r\n", $ics);
        $this->assertStringContainsString('ATTENDEE;CN="Ana Smith"', $ics);
        $this->assertStringContainsString("DTEND:20261103T013000Z\r\n", $ics);
        $this->assertStringContainsString('Deep clean\; kitchen\, oven', $ics);
        $this->assertStringNotContainsString("\n\n", $ics);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }

        $booking->record('rescheduled', ['by' => 'team']);
        $this->assertStringContainsString("SEQUENCE:1\r\n", Ics::for($booking));

        $booking->update(['status' => BookingStatus::Cancelled]);
        $cancelled = Ics::for($booking);
        $this->assertStringContainsString("METHOD:CANCEL\r\n", $cancelled);
        $this->assertStringContainsString("STATUS:CANCELLED\r\n", $cancelled);
        $this->assertStringContainsString("SEQUENCE:2\r\n", $cancelled);
    }

    public function test_a_deleted_booking_drops_the_queued_email(): void
    {
        $mail = new BookingConfirmed($this->booking(['status' => BookingStatus::Confirmed]));

        $this->assertTrue($mail->deleteWhenMissingModels);
        $this->assertTrue((new TeamBookingMail($mail->booking, 'requested'))->deleteWhenMissingModels);
    }

    public function test_access_details_never_reach_an_email(): void
    {
        $booking = $this->booking(['status' => BookingStatus::Confirmed, 'customer_notes' => 'Ring twice']);
        $booking->address->update(['access_instructions' => 'Key safe 4821']);

        foreach ([new BookingConfirmed($booking->fresh()), new TeamBookingMail($booking->fresh(), 'booked')] as $mail) {
            $this->assertStringNotContainsString('4821', $mail->render());
        }
        $this->assertStringNotContainsString('4821', Ics::for($booking->fresh()));
    }
}
