<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Mail\Bookings\BookingConfirmed;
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

class BookingPublicTest extends TestCase
{
    use RefreshDatabase;
    use WithTwoHourWindows;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 8 am: Tuesday 8 am is the first bookable time (24 hours' notice).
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
            'date' => '2026-11-03', 'window_key' => 'morning',
            'name' => 'Ana Smith', 'email' => 'Ana@Example.com', 'phone' => '0412 345 678',
            'line1' => '12 Rose St', 'postcode' => '5067', 'access_instructions' => 'Key safe 4821',
            'accept_terms' => true,
        ], $overrides);
    }

    public function test_switched_off_the_pages_dont_exist_and_no_link_shows(): void
    {
        Settings::set(['bookings.enabled' => false]);

        $this->get('/book')->assertNotFound();
        $this->getJson('/book/availability?service_id='.$this->service->id.'&bedrooms=3&bathrooms=2&frequency=once')->assertNotFound();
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
            ->where('wizard.autoConfirm', false)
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

    public function test_availability_gives_free_windows_without_teams_or_prices(): void
    {
        Settings::set(['prices.public' => true]);
        $query = '/book/availability?service_id='.$this->service->id.'&bedrooms=3&bathrooms=2&frequency=once&month=2026-11';

        $response = $this->getJson($query)->assertOk()
            // Prices come with the page; this only says when the job fits.
            ->assertJsonMissingPath('price')
            ->assertJsonPath('first', '2026-11-03')
            ->assertJsonPath('days.2026-11-03', ['morning', 'midday', 'afternoon'])
            // Saturdays: the team doesn't work.
            ->assertJsonPath('days.2026-11-07', []);
        $this->assertSame(['first', 'last', 'days'], array_keys($response->json()));
        $this->assertArrayNotHasKey('2026-11-02', $response->json('days'));
        $this->assertStringNotContainsString('Team Ana', $response->getContent());

        // The hours chosen: whole half hours, from the minimum to 10 hours.
        $this->getJson($query.'&minutes=150')->assertOk();
        foreach ([90, 135, 630] as $minutes) {
            $this->getJson("{$query}&minutes={$minutes}")->assertUnprocessable()->assertJsonValidationErrors('minutes');
        }

        // A service that isn't bookable online isn't priced or scheduled here either.
        $other = Service::factory()->create(['is_bookable' => false]);
        $this->getJson('/book/availability?service_id='.$other->id.'&bedrooms=3&bathrooms=2&frequency=once')->assertUnprocessable();
    }

    public function test_a_visitor_books_a_pending_request_that_holds_its_time(): void
    {
        $this->post('/book', $this->payload())->assertSessionHasNoErrors()->assertSessionHas('success');

        $booking = Booking::query()->sole();
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertSame(BookingSource::Online, $booking->source);
        $this->assertSame('2026-11-03 08:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('ana@example.com', $booking->customer->email);
        $this->assertSame('Norwood', $booking->address->suburb);
        $this->assertSame('Key safe 4821', $booking->address->access_instructions);
        Mail::assertQueued(BookingRequested::class);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'requested');

        // The morning is taken now: 8–11:30 am plus travel time, so the next job starts at noon at the earliest.
        $this->getJson('/book/availability?service_id='.$this->service->id.'&bedrooms=3&bathrooms=2&frequency=once&month=2026-11')
            ->assertJsonPath('days.2026-11-03', ['midday', 'afternoon']);
    }

    public function test_auto_confirm_books_straight_away_and_a_regular_clean_plans_its_visits(): void
    {
        Settings::set(['bookings.auto_confirm' => true]);

        $this->post('/book', $this->payload(['frequency' => 'weekly']))->assertSessionHasNoErrors();

        $first = Booking::query()->orderBy('starts_at')->first();
        $this->assertSame(BookingStatus::Confirmed, $first->status);
        $this->assertNotNull($first->series_id);
        $this->assertGreaterThan(1, Booking::query()->where('series_id', $first->series_id)->count());
        // The booking fee is paid once: the first visit has it, the regular clean and its next visits don't.
        $this->assertSame([16500, 2500], [$first->price_estimate, $first->booking_fee]);
        $this->assertSame(14000, $first->series->price);
        $next = Booking::query()->where('series_id', $first->series_id)->whereKeyNot($first->id)->get();
        $this->assertSame([14000], $next->pluck('price_estimate')->unique()->values()->all());
        $this->assertSame([0], $next->pluck('booking_fee')->unique()->values()->all());
        Mail::assertQueued(BookingConfirmed::class, 1);
        Mail::assertQueued(TeamBookingMail::class, fn (TeamBookingMail $mail) => $mail->kind === 'booked');
    }

    public function test_a_regular_request_becomes_a_series_when_the_team_confirms_it(): void
    {
        $this->post('/book', $this->payload(['frequency' => 'fortnightly']))->assertSessionHasNoErrors();
        $booking = Booking::query()->sole();
        $this->assertNull($booking->series_id);

        $this->actingAs($this->editor())->patch("/admin/bookings/{$booking->id}/status", ['status' => 'confirmed', 'notify' => true])->assertSessionHasNoErrors();

        $this->assertNotNull($booking->fresh()->series_id);
        $this->assertGreaterThan(1, Booking::query()->where('series_id', $booking->fresh()->series_id)->count());
    }

    public function test_validation_suburbs_services_terms_and_the_honeypot(): void
    {
        $this->post('/book', $this->payload(['suburb' => 'Glenelg']))->assertSessionHasErrors('suburb');
        $this->post('/book', $this->payload(['service_id' => Service::factory()->create(['is_bookable' => false])->id]))->assertSessionHasErrors('service_id');
        $this->post('/book', $this->payload(['accept_terms' => false]))->assertSessionHasErrors('accept_terms');
        $this->post('/book', $this->payload(['window_key' => 'evening']))->assertSessionHasErrors('window_key');
        $this->post('/book', $this->payload(['postcode' => '50']))->assertSessionHasErrors('postcode');
        $this->post('/book', $this->payload(['extras' => [PriceExtra::query()->create(['name' => 'Hidden', 'is_published' => false])->id]]))->assertSessionHasErrors('extras.0');
        $this->post('/book', $this->payload(['website' => 'http://spam.example']))->assertSessionHasErrors('website');
        $this->post('/book', $this->payload(['minutes' => 90]))->assertSessionHasErrors(['minutes' => 'Book at least 2 hours for this clean.']);
        $this->post('/book', $this->payload(['minutes' => 135]))->assertSessionHasErrors('minutes');

        $this->assertSame(0, Booking::query()->count());
    }

    public function test_a_taken_or_out_of_range_time_is_refused_with_a_message(): void
    {
        // Today is inside the notice period; Saturday nobody works.
        foreach (['2026-11-02', '2026-11-07'] as $date) {
            $this->post('/book', $this->payload(['date' => $date]))->assertSessionHasErrors(['window_key' => 'Sorry, that time has just been taken. Please choose another.']);
        }

        $this->post('/book', $this->payload(['email' => 'first@example.com']))->assertSessionHasNoErrors();
        // One team: the morning is gone.
        $this->post('/book', $this->payload(['email' => 'second@example.com']))->assertSessionHasErrors('window_key');
        $this->assertSame(1, Booking::query()->count());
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
        foreach (['2026-11-03', '2026-11-04', '2026-11-05'] as $date) {
            $this->post('/book', $this->payload(['date' => $date]))->assertSessionHasNoErrors();
        }
        $this->post('/book', $this->payload(['date' => '2026-11-06']))->assertSessionHasErrors('form');
        $this->assertSame(3, Booking::query()->count());

        RateLimiter::clear('booking-ip:'.sha1('127.0.0.1'));
        foreach (range(1, 5) as $index) {
            RateLimiter::hit('booking-ip:'.sha1('127.0.0.1'), 86_400);
        }
        $this->post('/book', $this->payload(['email' => 'new@example.com', 'date' => '2026-11-06']))->assertSessionHasErrors('form');
    }

    public function test_a_service_that_does_not_ask_how_often_is_booked_once(): void
    {
        $this->service->update(['asks_frequency' => false]);
        Settings::set(['bookings.auto_confirm' => true]);

        $this->post('/book', $this->payload(['frequency' => 'weekly']))->assertSessionHasNoErrors();

        $this->assertSame('once', Booking::query()->sole()->frequency->value);
        $this->assertNull(Booking::query()->sole()->series_id);
    }

    public function test_limits_count_only_real_bookings_cover_auto_confirm_and_say_nothing_specific(): void
    {
        // A time someone else took doesn't use up the connection's bookings.
        foreach (range(1, 6) as $ignored) {
            $this->post('/book', $this->payload(['date' => '2026-11-07']))->assertSessionHasErrors('window_key');
        }
        $this->post('/book', $this->payload())->assertSessionHasNoErrors();

        // With auto-confirm nothing stays pending, but one address still gets three a day.
        Settings::set(['bookings.auto_confirm' => true]);
        $this->post('/book', $this->payload(['date' => '2026-11-04']))->assertSessionHasNoErrors();
        $this->post('/book', $this->payload(['date' => '2026-11-05']))->assertSessionHasNoErrors();
        $this->post('/book', $this->payload(['date' => '2026-11-06']))
            ->assertSessionHasErrors(['form' => 'We can’t take this booking online right now. Please call or email us and we’ll book it for you.']);
        $this->assertSame(3, Booking::query()->whereNull('series_id')->count());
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
