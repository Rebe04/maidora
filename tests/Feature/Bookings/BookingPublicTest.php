<?php

namespace Tests\Feature\Bookings;

use App\Bookings\BookingPlacer;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Mail\Bookings\BookingRequested;
use App\Mail\Bookings\TeamBookingMail;
use App\Models\Address;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\Customer;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Support\ContentCache;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The website's booking requests (2026-12-21): the days that suit the customer, an arrival
 * window and when to start. Nothing is checked against the teams; the office arranges each one.
 */
class BookingPublicTest extends TestCase
{
    use RefreshDatabase;
    use WithTwoHourWindows;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 8 am: with 24 hours' notice, Tuesday 3 November is the first day to ask for.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        $this->useTwoHourWindows();
        Mail::fake();
        // The per-minute route limits are Laravel's; these tests send more than five in a row.
        $this->withoutMiddleware(ThrottleRequests::class);
        Crew::factory()->working('08:00', '16:00')->create(['name' => 'Team Ana']);
        ServiceArea::factory()->create(['suburb' => 'Norwood', 'postcode' => '5067']);
        $this->service = Service::factory()->create([
            'title' => 'Regular Domestic Cleaning', 'is_bookable' => true, 'is_published' => true, 'asks_frequency' => true,
            'hourly_rate' => 4000, 'min_minutes' => 120, 'booking_fee' => 2500,
            'duration_base' => 120, 'duration_per_bedroom' => 30, 'duration_per_bathroom' => 30,
        ]);
        Settings::set(['bookings.enabled' => true, 'bookings.recipients' => ['bookings@example.com']]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'suburb' => 'norwood', 'service_id' => $this->service->id, 'frequency' => 'once', 'bedrooms' => '3', 'bathrooms' => '2', 'extras' => [],
            'days' => ['any'], 'window_key' => 'morning', 'start' => 'asap',
            'name' => 'Ana Smith', 'email' => 'Ana@Example.com', 'phone' => '0412 345 678',
            'line1' => '12 Rose St', 'postcode' => '5067', 'access_instructions' => 'Key safe 4821',
            'accept_terms' => true,
        ], $overrides);
    }

    public function test_switched_off_the_pages_dont_exist_and_no_link_shows(): void
    {
        Settings::set(['bookings.enabled' => false]);

        $this->get('/book')->assertNotFound();
        $this->post('/book', $this->payload())->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('onlineBooking', false));
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_the_page_offers_bookable_services_and_hides_prices_while_they_are_off(): void
    {
        Service::factory()->create(['title' => 'End of Lease', 'is_bookable' => false, 'is_published' => true]);
        PriceExtra::query()->create(['name' => 'Oven', 'duration_minutes' => 30, 'is_published' => true]);

        $this->get('/book')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('book')
            ->where('onlineBooking', true)
            ->count('wizard.services', 1)
            ->where('wizard.services.0.title', 'Regular Domestic Cleaning')
            // From the 2-hour minimum to 10 hours, every half hour; the hours suggested for each home.
            ->where('wizard.services.0.hours', range(120, 600, 30))
            ->where('wizard.services.0.suggested.3|2', 210)
            ->where('wizard.services.0.suggested.1|1', 120)
            ->where('wizard.services.0.prices', [])
            ->where('wizard.services.0.fee', null)
            ->where('wizard.extras.0.minutes', 30)
            // Monday to Saturday, from the first day with enough notice to 30 days ahead.
            ->where('wizard.days', [1, 2, 3, 4, 5, 6])
            ->where('wizard.firstDay', '2026-11-03')
            ->where('wizard.lastDay', '2026-12-02')
            ->missing('wizard.autoConfirm')
            ->where('wizard.terms', Settings::DEFAULT_BOOKING_TERMS)
            ->has('areas', 1));

        // Shown, the prices are a table to look up: booked time plus extras, by frequency, without the fee.
        Settings::set(['prices.public' => true, 'prices.weekly_discount' => 10]);
        ContentCache::flush();
        $this->get('/book')->assertInertia(fn (Assert $page) => $page
            ->where('wizard.services.0.fee', 2500)
            ->where('wizard.services.0.prices.120|once', 8000)
            ->where('wizard.services.0.prices.135|once', 9000)
            ->where('wizard.services.0.prices.240|weekly', 14400)
            // The longest clean plus every extra still has a price.
            ->where('wizard.services.0.prices.630|monthly', 42000));
    }

    public function test_the_availability_endpoint_is_gone(): void
    {
        $this->getJson('/book/availability?service_id='.$this->service->id.'&bedrooms=3&bathrooms=2&frequency=once')->assertNotFound();
    }

    public function test_a_visitor_sends_a_request_the_office_arranges(): void
    {
        $this->post('/book', $this->payload(['days' => [2, 4], 'start' => 'date', 'start_date' => '2026-11-10']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_ends_with($message, 'requested.'));

        $booking = Booking::query()->sole();
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertSame(BookingSource::Online, $booking->source);
        // What they asked for, kept apart from where it waits.
        $this->assertSame([2, 4], $booking->preferred_days);
        $this->assertSame('morning', $booking->preferred_window);
        $this->assertSame('2026-11-10', $booking->preferred_date->toDateString());
        $this->assertSame(1, $booking->visits_per_week);
        // It waits on the first preferred day from the start asked for, unassigned and flagged.
        $this->assertSame('2026-11-10 08:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('8–10 am', $booking->window_label);
        $this->assertNull($booking->crew_id);
        $this->assertTrue($booking->needs_attention);
        $this->assertSame(BookingPlacer::REQUEST_REASON, $booking->attention_reason);
        $this->assertTrue($booking->hasPlaceholderTime());
        $this->assertTrue($booking->isRequest());
        $this->assertSame('ana@example.com', $booking->customer->email);
        $this->assertSame('Norwood', $booking->address->suburb);
        $this->assertSame('Key safe 4821', $booking->address->access_instructions);
        Mail::assertQueued(BookingRequested::class);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'requested');
    }

    public function test_where_a_request_waits_follows_the_days_window_and_start(): void
    {
        $placed = function (array $overrides): string {
            // More than one connection's five a day.
            RateLimiter::clear('booking-ip:'.sha1('127.0.0.1'));
            $this->post('/book', $this->payload(['email' => uniqid().'@example.com', ...$overrides]))->assertSessionHasNoErrors();

            return Booking::query()->latest('id')->first()->starts_at->format('D Y-m-d H:i');
        };

        // As soon as possible, any day: the first day with enough notice.
        $this->assertSame('Tue 2026-11-03 08:00', $placed([]));
        // Nothing is held: the same time can be asked for again.
        $this->assertSame('Tue 2026-11-03 08:00', $placed([]));
        // Fridays, in the afternoon.
        $this->assertSame('Fri 2026-11-06 12:00', $placed(['days' => [5], 'window_key' => 'afternoon']));
        // Saturdays are offered even though no team works them: the office decides.
        $this->assertSame('Sat 2026-11-07 08:00', $placed(['days' => [6]]));
        // "Any day" with other days is any day.
        $this->assertSame('Tue 2026-11-03 10:00', $placed(['days' => ['any', 5], 'window_key' => 'midday']));
        // From a Wednesday, on Mondays.
        $this->assertSame('Mon 2026-11-16 08:00', $placed(['days' => [1], 'start' => 'date', 'start_date' => '2026-11-11']));

        $this->assertSame(['any'], Booking::query()->latest('id')->skip(1)->first()->preferred_days);
        $this->assertNull(Booking::query()->first()->preferred_date);
        $this->assertSame(0, Booking::query()->whereNotNull('crew_id')->count());
    }

    public function test_any_day_waits_on_the_days_offered(): void
    {
        Settings::set(['bookings.days' => [3]]);

        $this->post('/book', $this->payload())->assertSessionHasNoErrors();

        $this->assertSame('2026-11-04', Booking::query()->sole()->starts_at->toDateString());
    }

    public function test_a_regular_request_becomes_a_series_when_the_team_confirms_it(): void
    {
        $this->post('/book', $this->payload(['frequency' => 'fortnightly', 'days' => [2]]))->assertSessionHasNoErrors();
        $booking = Booking::query()->sole();
        $this->assertNull($booking->series_id);

        $this->actingAs($this->editor())->patch("/admin/bookings/{$booking->id}/status", ['status' => 'confirmed', 'notify' => true])->assertSessionHasNoErrors();

        $this->assertNotNull($booking->fresh()->series_id);
        $this->assertGreaterThan(1, Booking::query()->where('series_id', $booking->fresh()->series_id)->count());
        $this->assertFalse($booking->fresh()->isRequest());
    }

    public function test_the_booking_fee_is_paid_once_when_a_weekly_request_is_confirmed(): void
    {
        Settings::set(['prices.public' => true]);
        $this->post('/book', $this->payload(['frequency' => 'weekly']))->assertSessionHasNoErrors();
        $first = Booking::query()->sole();
        $this->assertSame(BookingStatus::Pending, $first->status);

        $this->actingAs($this->editor())->patch("/admin/bookings/{$first->id}/status", ['status' => 'confirmed', 'notify' => true])->assertSessionHasNoErrors();

        $first->refresh();
        // The first visit has the fee; the regular clean and its next visits don't.
        $this->assertSame([16500, 2500], [$first->price_estimate, $first->booking_fee]);
        $this->assertSame(14000, $first->series->price);
        $next = Booking::query()->where('series_id', $first->series_id)->whereKeyNot($first->id)->get();
        $this->assertNotEmpty($next);
        $this->assertSame([14000], $next->pluck('price_estimate')->unique()->values()->all());
        $this->assertSame([0], $next->pluck('booking_fee')->unique()->values()->all());
    }

    public function test_validation_suburbs_services_terms_and_the_honeypot(): void
    {
        $this->post('/book', $this->payload(['suburb' => 'Glenelg']))->assertSessionHasErrors('suburb');
        $this->post('/book', $this->payload(['service_id' => Service::factory()->create(['is_bookable' => false])->id]))->assertSessionHasErrors('service_id');
        $this->post('/book', $this->payload(['accept_terms' => false]))->assertSessionHasErrors('accept_terms');
        $this->post('/book', $this->payload(['postcode' => '50']))->assertSessionHasErrors('postcode');
        $this->post('/book', $this->payload(['extras' => [PriceExtra::query()->create(['name' => 'Hidden', 'is_published' => false])->id]]))->assertSessionHasErrors('extras.0');
        $this->post('/book', $this->payload(['website' => 'http://spam.example']))->assertSessionHasErrors('website');
        $this->post('/book', $this->payload(['minutes' => 90]))->assertSessionHasErrors(['minutes' => 'Book at least 2 hours for this clean.']);
        $this->post('/book', $this->payload(['minutes' => 135]))->assertSessionHasErrors('minutes');

        $this->assertSame(0, Booking::query()->count());
    }

    public function test_validation_of_the_days_window_and_start(): void
    {
        $this->post('/book', $this->payload(['days' => []]))->assertSessionHasErrors(['days' => 'Choose the days that suit you, or “Any day”.']);
        // Sunday isn't offered (by default), nor is a day that doesn't exist.
        $this->post('/book', $this->payload(['days' => [7]]))->assertSessionHasErrors(['days.0' => 'Choose from the days shown.']);
        $this->post('/book', $this->payload(['days' => ['weekends']]))->assertSessionHasErrors('days.0');
        $this->post('/book', $this->payload(['days' => [2, 2]]))->assertSessionHasErrors('days.0');
        $this->post('/book', $this->payload(['window_key' => 'evening']))->assertSessionHasErrors(['window_key' => 'Choose an arrival time.']);
        $this->post('/book', $this->payload(['window_key' => '']))->assertSessionHasErrors('window_key');
        $this->post('/book', $this->payload(['start' => 'tomorrow']))->assertSessionHasErrors('start');
        $this->post('/book', $this->payload(['start' => 'date']))->assertSessionHasErrors(['start_date' => 'Choose the day you’d like to start.']);
        // Inside the notice period, or past how far ahead requests are taken.
        $this->post('/book', $this->payload(['start' => 'date', 'start_date' => '2026-11-02']))->assertSessionHasErrors(['start_date' => 'Choose a later day: we need a little notice.']);
        $this->post('/book', $this->payload(['start' => 'date', 'start_date' => '2026-12-03']))->assertSessionHasErrors('start_date');
        $this->post('/book', $this->payload(['start' => 'date', 'start_date' => '3/11/2026']))->assertSessionHasErrors('start_date');

        $this->assertSame(0, Booking::query()->count());

        // A start date sent with "as soon as possible" is ignored.
        $this->post('/book', $this->payload(['start' => 'asap', 'start_date' => '1999-01-01']))->assertSessionHasNoErrors();
        $this->assertNull(Booking::query()->sole()->preferred_date);
    }

    public function test_a_weekly_request_can_ask_for_several_cleans_a_week(): void
    {
        $this->post('/book', $this->payload(['frequency' => 'weekly', 'visits_per_week' => 3, 'days' => [1, 3, 5]]))->assertSessionHasNoErrors();
        $this->assertSame(3, Booking::query()->sole()->visits_per_week);
        $this->assertSame([1, 3, 5], Booking::query()->sole()->preferred_days);

        // "Any day" leaves the days to the office.
        $this->post('/book', $this->payload(['email' => 'two@example.com', 'frequency' => 'weekly', 'visits_per_week' => 2]))->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::query()->latest('id')->first()->visits_per_week);
    }

    public function test_cleans_a_week_need_as_many_days_and_only_count_for_weekly_cleans(): void
    {
        $this->post('/book', $this->payload(['frequency' => 'weekly', 'visits_per_week' => 3, 'days' => [1, 3]]))
            ->assertSessionHasErrors(['days' => 'Choose at least 3 days, or “Any day”.']);
        foreach ([0, 6, 'two'] as $visits) {
            $this->post('/book', $this->payload(['frequency' => 'weekly', 'visits_per_week' => $visits]))->assertSessionHasErrors('visits_per_week');
        }
        $this->assertSame(0, Booking::query()->count());

        // Fortnightly, or a service that doesn't ask how often: once a week at most, whatever was sent.
        $this->post('/book', $this->payload(['frequency' => 'fortnightly', 'visits_per_week' => 3, 'days' => [2]]))->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::query()->sole()->visits_per_week);

        $this->service->update(['asks_frequency' => false]);
        $this->post('/book', $this->payload(['email' => 'once@example.com', 'frequency' => 'weekly', 'visits_per_week' => 4, 'days' => [2]]))->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::query()->latest('id')->first()->visits_per_week);
    }

    public function test_an_existing_customer_is_never_changed_and_their_address_is_reused_only_when_nothing_differs(): void
    {
        $customer = Customer::factory()->create(['name' => 'Ana Smith', 'email' => 'ana@example.com', 'phone' => '0400 000 000']);
        $address = Address::factory()->create(['customer_id' => $customer->id, 'line1' => '12 Rose St', 'line2' => null, 'suburb' => 'Norwood', 'postcode' => '5067', 'access_instructions' => 'Key safe 4821']);

        $this->post('/book', $this->payload(['name' => 'Someone Else', 'phone' => '0499 999 999']))->assertSessionHasNoErrors();
        $this->assertSame('Ana Smith', $customer->fresh()->name);
        $this->assertSame('0400 000 000', $customer->fresh()->phone);
        $this->assertTrue(Booking::query()->sole()->address->is($address));

        // Different access details: a new address, the known one untouched.
        $this->post('/book', $this->payload(['window_key' => 'afternoon', 'access_instructions' => 'Code 0000']))->assertSessionHasNoErrors();
        $this->assertSame('Key safe 4821', $address->fresh()->access_instructions);
        $this->assertSame(2, $customer->addresses()->count());
    }

    public function test_pending_requests_are_capped_per_email_and_per_connection(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->post('/book', $this->payload())->assertSessionHasNoErrors();
        }
        $this->post('/book', $this->payload())
            ->assertSessionHasErrors(['form' => 'We can’t take this booking online right now. Please call or email us and we’ll book it for you.']);
        $this->assertSame(3, Booking::query()->count());

        RateLimiter::clear('booking-ip:'.sha1('127.0.0.1'));
        foreach (range(1, 5) as $index) {
            RateLimiter::hit('booking-ip:'.sha1('127.0.0.1'), 86_400);
        }
        $this->post('/book', $this->payload(['email' => 'new@example.com']))->assertSessionHasErrors('form');
    }

    public function test_a_service_that_does_not_ask_how_often_is_booked_once(): void
    {
        $this->service->update(['asks_frequency' => false]);

        $this->post('/book', $this->payload(['frequency' => 'weekly']))->assertSessionHasNoErrors();

        $this->assertSame('once', Booking::query()->sole()->frequency->value);
        $this->assertNull(Booking::query()->sole()->series_id);
    }

    public function test_limits_count_only_real_requests(): void
    {
        // Requests that don't get through don't use up the connection's requests.
        foreach (range(1, 6) as $ignored) {
            $this->post('/book', $this->payload(['days' => []]))->assertSessionHasErrors('days');
        }
        $this->post('/book', $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_the_visitors_own_address_counts_behind_a_proxy_and_long_referrers_are_cut(): void
    {
        foreach (range(1, 5) as $index) {
            RateLimiter::hit('booking-ip:'.sha1('203.0.113.9'), 86_400);
        }

        // Another visitor behind the same proxy isn't blocked by the first one's limit.
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.7', 'Referer' => 'https://maidora.test/book?fbclid='.str_repeat('x', 900)])
            ->post('/book', $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(500, mb_strlen(Booking::query()->sole()->source_url));

        $this->withHeaders(['X-Forwarded-For' => '203.0.113.9'])->post('/book', $this->payload(['email' => 'other@example.com', 'window_key' => 'afternoon']))->assertSessionHasErrors('form');
    }

    public function test_book_online_links_follow_the_switch_and_each_service(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('onlineBooking', true)
            ->where('services.0.bookable', true));
    }
}
