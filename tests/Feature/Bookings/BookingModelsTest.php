<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingFrequency;
use App\Enums\BookingStatus;
use App\Models\Address;
use App\Models\Booking;
use App\Models\BookingSeries;
use App\Models\Crew;
use App\Models\Customer;
use App\Models\Note;
use App\Models\QuoteRequest;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_instructions_are_encrypted_at_rest(): void
    {
        $address = Address::factory()->create(['access_instructions' => 'Key safe 4821, alarm 1234']);

        $stored = DB::table('addresses')->where('id', $address->id)->value('access_instructions');
        $this->assertNotSame('Key safe 4821, alarm 1234', $stored);
        $this->assertStringNotContainsString('4821', $stored);
        $this->assertSame('Key safe 4821, alarm 1234', $address->fresh()->access_instructions);
    }

    public function test_customers_are_one_per_email_whatever_its_case(): void
    {
        $customer = Customer::factory()->create(['email' => '  Ana.Smith@Example.com ']);

        $this->assertSame('ana.smith@example.com', $customer->email);
        $this->assertTrue($customer->is(Customer::findByEmail('ANA.SMITH@example.com')));

        $this->expectException(QueryException::class);
        Customer::factory()->create(['email' => 'ana.smith@EXAMPLE.com']);
    }

    public function test_an_address_recognises_the_same_place_typed_differently(): void
    {
        $address = Address::factory()->make(['line1' => '12 Rose St.', 'line2' => null, 'suburb' => 'Norwood', 'postcode' => '5067']);

        $this->assertTrue($address->isSamePlace(['line1' => '12  rose st', 'suburb' => 'NORWOOD', 'postcode' => '5067']));
        $this->assertFalse($address->isSamePlace(['line1' => '14 Rose St', 'suburb' => 'Norwood', 'postcode' => '5067']));
        $this->assertFalse($address->isSamePlace(['line1' => '12 Rose St', 'line2' => 'Unit 3', 'suburb' => 'Norwood', 'postcode' => '5067']));
        $this->assertSame('12 Rose St., Norwood SA 5067', $address->oneLine());
    }

    public function test_bookings_get_a_short_unique_reference(): void
    {
        $references = Booking::factory()->count(20)->create()->pluck('reference');

        $this->assertCount(20, $references->unique());
        $references->each(fn (string $reference) => $this->assertMatchesRegularExpression('/^MD-[2-9A-HJKMNP-Z]{5}$/', $reference));
        // A reference given explicitly is kept.
        $this->assertSame('MD-ABCDE', Booking::factory()->create(['reference' => 'MD-ABCDE'])->reference);
    }

    public function test_status_transitions_and_which_statuses_hold_the_slot(): void
    {
        $this->assertTrue(BookingStatus::Pending->canTransitionTo(BookingStatus::Confirmed));
        $this->assertTrue(BookingStatus::Pending->canTransitionTo(BookingStatus::Declined));
        $this->assertFalse(BookingStatus::Pending->canTransitionTo(BookingStatus::Completed));
        $this->assertTrue(BookingStatus::Confirmed->canTransitionTo(BookingStatus::Completed));
        $this->assertTrue(BookingStatus::Completed->canTransitionTo(BookingStatus::NoShow));
        $this->assertSame([], BookingStatus::Cancelled->next());
        $this->assertSame([], BookingStatus::Declined->next());

        $this->assertTrue(BookingStatus::Pending->holdsSlot());
        $this->assertTrue(BookingStatus::Confirmed->holdsSlot());
        $this->assertFalse(BookingStatus::Cancelled->holdsSlot());
        $this->assertFalse(BookingStatus::Completed->holdsSlot());

        $this->assertNull(BookingFrequency::Once->intervalWeeks());
        $this->assertSame(2, BookingFrequency::Fortnightly->intervalWeeks());
        $this->assertSame(4, BookingFrequency::Monthly->intervalWeeks());
    }

    public function test_casts_and_history(): void
    {
        $booking = Booking::factory()->create(['extras' => [['id' => 1, 'name' => 'Oven', 'minutes' => 30]]]);
        $booking->record('created', ['source' => 'online']);
        $booking->record('confirmed');

        $booking = $booking->fresh();
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertSame(BookingFrequency::Once, $booking->frequency);
        $this->assertSame('Oven', $booking->extras[0]['name']);
        $this->assertSame(['created', 'confirmed'], $booking->events->pluck('type')->all());
        $this->assertSame(['source' => 'online'], $booking->events->first()->data);
        $this->assertNull($booking->events->last()->data);
    }

    public function test_deleting_a_booking_removes_its_notes_and_history_but_not_the_quote(): void
    {
        $booking = Booking::factory()->create();
        $booking->notes()->create(['body' => 'Gate code in the notes']);
        $booking->record('created');
        $quote = QuoteRequest::factory()->create(['booking_id' => $booking->id]);

        $this->assertSame('booking', Note::query()->value('notable_type'));
        $this->assertTrue($quote->booking->is($booking));

        $booking->delete();

        $this->assertSame(0, Note::query()->count());
        $this->assertSame(0, DB::table('booking_events')->count());
        $this->assertNull($quote->fresh()->booking_id);
    }

    public function test_deleting_a_customer_removes_their_addresses_bookings_and_every_note(): void
    {
        $booking = Booking::factory()->create();
        $booking->notes()->create(['body' => 'Dog in the backyard']);
        $customer = $booking->customer;
        $customer->notes()->create(['body' => 'Prefers Tuesdays']);

        $customer->delete();

        $this->assertSame(0, Address::query()->count());
        $this->assertSame(0, Booking::query()->count());
        // Including the booking's notes, which a database cascade alone would leave behind.
        $this->assertSame(0, Note::query()->count());
    }

    public function test_an_address_with_bookings_cannot_be_deleted_on_its_own(): void
    {
        $booking = Booking::factory()->create();

        $this->expectException(QueryException::class);
        $booking->address->delete();
    }

    public function test_bookings_keep_their_history_when_the_crew_service_or_series_goes(): void
    {
        $crew = Crew::factory()->working()->create();
        $service = Service::factory()->create(['title' => 'Regular Domestic Cleaning']);
        $booking = Booking::factory()->create(['crew_id' => $crew->id, 'service_id' => $service->id, 'service_title' => $service->title]);
        $series = BookingSeries::query()->create([
            'customer_id' => $booking->customer_id, 'address_id' => $booking->address_id, 'service_title' => 'Regular Domestic Cleaning',
            'frequency' => 'weekly', 'weekday' => 2, 'window_key' => 'morning', 'start_time' => '09:00:00', 'bedrooms' => '3', 'bathrooms' => '2',
            'duration_minutes' => 180, 'starts_on' => '2026-11-03',
        ]);
        $booking->update(['series_id' => $series->id]);
        $crew->timeOff()->create(['starts_at' => '2026-11-10 00:00', 'ends_at' => '2026-11-11 00:00']);

        $crew->delete();
        $service->delete();
        $series->delete();

        $booking = $booking->fresh();
        $this->assertNull($booking->crew_id);
        $this->assertNull($booking->service_id);
        $this->assertNull($booking->series_id);
        $this->assertSame('Regular Domestic Cleaning', $booking->service_title);
        // The crew's hours and time off go with it.
        $this->assertSame(0, DB::table('crew_hours')->count());
        $this->assertSame(0, DB::table('time_off')->count());
    }

    public function test_the_overlap_and_holding_scopes(): void
    {
        $nine = CarbonImmutable::parse('2026-11-03 09:00');
        $pending = Booking::factory()->at($nine, 120)->create();
        $confirmed = Booking::factory()->at($nine->addHours(3), 60)->create(['status' => BookingStatus::Confirmed]);
        Booking::factory()->at($nine, 120)->create(['status' => BookingStatus::Cancelled]);

        $holding = Booking::query()->holdingSlot()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$pending->id, $confirmed->id], $holding);

        // [10:00, 12:00) overlaps the 9–11 booking, not the one starting at 12:00 (touching isn't overlapping).
        $overlapping = Booking::query()->holdingSlot()->overlapping($nine->addHour(), $nine->addHours(3))->pluck('id')->all();
        $this->assertSame([$pending->id], $overlapping);
    }

    public function test_crews_have_weekly_hours_and_the_address_hides_access_codes(): void
    {
        $crew = Crew::factory()->working('07:30', '15:00', [1, 3])->create();

        $this->assertSame([1, 3], $crew->hours->pluck('weekday')->all());
        $this->assertSame('07:30:00', $crew->hours->first()->starts_at);

        $address = Address::factory()->create(['access_instructions' => 'Key safe 4821']);
        $this->assertArrayNotHasKey('access_instructions', $address->toArray());
    }
}
