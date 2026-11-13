<?php

namespace Tests\Feature\Bookings;

use App\Bookings\BookingPlacer;
use App\Enums\BookingStatus;
use App\Mail\Bookings\BookingReminder;
use App\Mail\Bookings\DailyJobsDigest;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\Customer;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Crew $crew;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 9 am in Adelaide. Reminders go 48 hours before.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 09:00'));
        Mail::fake();
        Settings::set(['bookings.recipients' => ['bookings@example.com']]);
        $this->crew = Crew::factory()->working('08:00', '16:00')->create(['name' => 'Team Ana']);
    }

    private function booking(string $start, array $attributes = []): Booking
    {
        return Booking::factory()->at(CarbonImmutable::parse($start), 180)->create(['crew_id' => $this->crew->id, 'status' => BookingStatus::Confirmed, ...$attributes]);
    }

    public function test_a_reminder_goes_once_inside_the_window_and_only_for_confirmed_bookings(): void
    {
        $due = $this->booking('2026-11-04 08:30');
        $this->booking('2026-11-04 09:30'); // 48 h 30 min away: next hour.
        $this->booking('2026-11-03 09:00', ['status' => BookingStatus::Cancelled]);
        $this->booking('2026-11-03 10:00', ['status' => BookingStatus::Pending]);

        $this->artisan('bookings:send-reminders')->expectsOutput('Sent 1 reminder.')->assertSuccessful();
        Mail::assertQueued(BookingReminder::class, fn (BookingReminder $mail) => $mail->booking->is($due) && str_contains($mail->render(), 'arrive between 8–10 am on Wednesday 4 November'));
        $this->assertNotNull($due->fresh()->reminder_sent_at);

        $this->artisan('bookings:send-reminders')->expectsOutput('Sent 0 reminders.');
        Mail::assertQueued(BookingReminder::class, 1);

        // An hour later the next one is due.
        $this->travel(1)->hours();
        $this->artisan('bookings:send-reminders')->expectsOutput('Sent 1 reminder.');
    }

    public function test_a_move_brings_a_new_reminder_and_switched_off_reminders_send_nothing(): void
    {
        $booking = $this->booking('2026-11-03 09:00', ['window_key' => 'morning']);
        $this->artisan('bookings:send-reminders');
        $this->assertNotNull($booking->fresh()->reminder_sent_at);

        BookingPlacer::forTeam()->moveTo($booking->fresh(), $this->crew->id, CarbonImmutable::parse('2026-11-03 13:00'), false);
        $this->assertNull($booking->fresh()->reminder_sent_at);

        Settings::set(['bookings.reminder_hours' => 0]);
        $this->artisan('bookings:send-reminders')->expectsOutput('Reminders are switched off.');
        Mail::assertQueued(BookingReminder::class, 1);
    }

    public function test_reminders_count_real_hours_across_daylight_saving(): void
    {
        // Saturday 3 October 2026, 9 am (UTC+9:30); clocks go forward an hour on Sunday 4 October.
        $this->travelTo(CarbonImmutable::parse('2026-10-03 09:00'));
        $inside = $this->booking('2026-10-05 08:00'); // 47 hours on the clock, 46 real ones.
        $outside = $this->booking('2026-10-05 10:30'); // 49.5 hours on the clock, 48.5 real ones.

        $this->artisan('bookings:send-reminders');

        $this->assertNotNull($inside->fresh()->reminder_sent_at);
        $this->assertNull($outside->fresh()->reminder_sent_at);
    }

    public function test_a_queued_reminder_is_dropped_if_the_booking_was_cancelled_meanwhile(): void
    {
        $booking = $this->booking('2026-11-03 09:00', ['reminder_sent_at' => now()]);
        $mail = new BookingReminder($booking);
        $booking->update(['status' => BookingStatus::Cancelled]);

        // What the queue worker does with it (a real mailer, the test array transport).
        $mailer = new MailManager(app());
        $this->assertNull($mail->send($mailer));

        $booking->update(['status' => BookingStatus::Confirmed]);
        $this->assertNotNull((new BookingReminder($booking->fresh()))->to('ana@example.com')->send($mailer));
    }

    public function test_anonymised_customers_get_no_reminder(): void
    {
        $customer = Customer::factory()->create(['email' => 'removed-9@anonymised.invalid']);
        $this->booking('2026-11-03 09:00', ['customer_id' => $customer->id]);

        $this->artisan('bookings:send-reminders')->expectsOutput('Sent 0 reminders.');
        Mail::assertNothingQueued();
    }

    public function test_the_morning_digest_lists_todays_cleans_without_access_details(): void
    {
        $today = $this->booking('2026-11-02 13:00', ['customer_notes' => 'Ring twice']);
        $today->address->update(['access_instructions' => 'Key safe 4821', 'suburb' => 'Norwood']);
        $this->booking('2026-11-02 08:00', ['status' => BookingStatus::Pending, 'crew_id' => null]);
        $this->booking('2026-11-03 09:00');
        $this->booking('2026-11-02 10:00', ['status' => BookingStatus::Cancelled]);

        $this->artisan('bookings:daily-digest')->assertSuccessful();

        Mail::assertQueued(DailyJobsDigest::class, function (DailyJobsDigest $mail) {
            $html = $mail->render();

            return $mail->hasTo('bookings@example.com')
                && count($mail->jobs) === 2
                && $mail->jobs[0]['time'] === '8:00 am' && $mail->jobs[0]['pending'] && $mail->jobs[0]['team'] === 'Not assigned yet'
                && $mail->jobs[1]['suburb'] === 'Norwood'
                && $mail->pending === 1
                && str_contains($html, 'Monday 2 November')
                && ! str_contains($html, '4821');
        });
    }

    public function test_a_quiet_day_sends_no_digest(): void
    {
        $this->booking('2026-11-03 09:00');

        $this->artisan('bookings:daily-digest')->expectsOutput('Nothing today.');
        Mail::assertNothingQueued();
    }
}
