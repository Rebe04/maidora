<?php

namespace Tests\Feature\Bookings;

use App\Bookings\Ics;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Events\Bookings\BookingCreated;
use App\Events\Bookings\BookingRescheduled;
use App\Events\Bookings\BookingStatusChanged;
use App\Mail\Bookings\BookingConfirmed;
use App\Mail\Bookings\CustomerBookingMail;
use App\Models\Address;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\Customer;
use App\Models\Note;
use App\Models\PriceExtra;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingAdminTest extends TestCase
{
    use RefreshDatabase;
    use WithTwoHourWindows;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 2 November 2026, 8 am.
        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        $this->useTwoHourWindows();
        $this->service = Service::factory()->create([
            'title' => 'Regular Domestic Cleaning', 'is_bookable' => true,
            'hourly_rate' => 4000, 'min_minutes' => 120, 'booking_fee' => 2500,
            'duration_base' => 120, 'duration_per_bedroom' => 30, 'duration_per_bathroom' => 30,
        ]);
    }

    /** A new customer, new address, 3 bed / 2 bath (3 h 30), Tuesday morning window. */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Smith', 'email' => 'ana@example.com', 'phone' => '0412 345 678',
            'line1' => '12 Rose St', 'suburb' => 'Norwood', 'postcode' => '5067', 'access_instructions' => 'Key safe 4821',
            'service_id' => $this->service->id, 'bedrooms' => '3', 'bathrooms' => '2', 'frequency' => 'once', 'extras' => [],
            'date' => '2026-11-03', 'mode' => 'window', 'window_key' => 'morning',
            'status' => 'confirmed', 'notify' => true,
        ], $overrides);
    }

    public function test_the_team_sees_bookings_and_only_the_owner_deletes_them(): void
    {
        $booking = Booking::factory()->create();

        $this->get('/admin/bookings')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => null]))->get('/admin/bookings')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => null]))->get('/admin/customers')->assertForbidden();
        $editor = $this->editor();
        $this->actingAs($editor)->get('/admin/bookings')->assertOk();
        $this->actingAs($editor)->get("/admin/bookings/{$booking->id}")->assertOk();
        $this->actingAs($editor)->delete("/admin/bookings/{$booking->id}")->assertForbidden();
        $this->actingAs($editor)->delete("/admin/customers/{$booking->customer_id}")->assertForbidden();
        $this->actingAs($editor)->post("/admin/customers/{$booking->customer_id}/anonymize")->assertForbidden();

        $this->actingAs($this->owner())->delete("/admin/bookings/{$booking->id}")->assertRedirect('/admin/bookings');
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_the_list_has_tabs_counts_filters_and_search(): void
    {
        $ana = Crew::factory()->create(['name' => 'Team Ana']);
        $pending = Booking::factory()->at(CarbonImmutable::parse('2026-11-04 09:00'))->create(['customer_id' => Customer::factory()->create(['name' => 'Pat Pending'])->id]);
        Booking::factory()->at(CarbonImmutable::parse('2026-11-05 09:00'))->create(['status' => BookingStatus::Confirmed, 'crew_id' => $ana->id, 'customer_id' => Customer::factory()->create(['name' => 'Cora Confirmed'])->id]);
        Booking::factory()->at(CarbonImmutable::parse('2026-10-20 09:00'))->create(['status' => BookingStatus::Completed, 'customer_id' => Customer::factory()->create(['name' => 'Polly Past'])->id]);
        Booking::factory()->create(['status' => BookingStatus::Cancelled, 'cancelled_at' => now(), 'customer_id' => Customer::factory()->create(['name' => '100% Cancelled'])->id]);
        Booking::factory()->at(CarbonImmutable::parse('2026-11-06 09:00'))->create(['needs_attention' => true, 'attention_reason' => 'Team off']);
        $editor = $this->editor();
        $names = fn (string $query) => collect($this->actingAs($editor)->get("/admin/bookings?{$query}")->viewData('page')['props']['bookings']['data'])->pluck('customerName')->all();

        // With pending requests, they're the default tab.
        $this->actingAs($editor)->get('/admin/bookings')->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/index', false)
            ->where('filters.tab', 'pending')
            ->where('counts', ['pending' => 2, 'upcoming' => 1, 'attention' => 1, 'past' => 1, 'cancelled' => 1])
            ->where('bookings.data.0.reference', $pending->reference));

        $this->assertSame(['Cora Confirmed'], $names('tab=upcoming'));
        $this->assertSame(['Cora Confirmed'], $names("tab=upcoming&crew={$ana->id}"));
        $this->assertSame([], $names('tab=upcoming&crew=none'));
        $this->assertSame(['Polly Past'], $names('tab=past'));
        $this->assertSame(['100% Cancelled'], $names('tab=cancelled'));
        $this->assertSame(['Pat Pending'], $names('tab=pending&search=pat'));
        $this->assertSame([], $names('tab=cancelled&search=0_'));
        $this->assertSame(['Pat Pending'], $names('tab=pending&search='.substr($pending->reference, 3)));
    }

    public function test_the_team_adds_a_booking_in_a_window_for_a_new_customer(): void
    {
        Event::fake([BookingCreated::class]);
        $crew = Crew::factory()->working()->create();

        $response = $this->actingAs($this->editor())->post('/admin/bookings', $this->payload(['crew_note' => 'Use the side gate']));

        $booking = Booking::query()->sole();
        // The note for the cleaner shows on their "My jobs".
        $this->assertTrue($booking->notes()->where('body', 'Use the side gate')->sole()->for_crew);
        $response->assertRedirect("/admin/bookings/{$booking->id}");
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(BookingSource::Admin, $booking->source);
        $this->assertSame($crew->id, $booking->crew_id);
        // Team bookings ignore the 24-hour notice: Tuesday 8 am, 3 h 30.
        $this->assertSame('2026-11-03 08:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame(210, $booking->duration_minutes);
        // The suggested 3 h 30: $80 for 2 hours, 1 h 30 at $40, plus the $25 booking fee.
        $this->assertSame(8000 + 6000 + 2500, $booking->price_estimate);
        $this->assertSame(2500, $booking->booking_fee);
        $this->assertSame('ana@example.com', $booking->customer->email);
        $this->assertSame('Key safe 4821', $booking->address->access_instructions);
        Event::assertDispatched(BookingCreated::class, fn (BookingCreated $event) => $event->booking->is($booking) && $event->by === 'team' && $event->notifyCustomer);
    }

    public function test_an_existing_customer_and_address_are_reused_without_overwriting_them(): void
    {
        Crew::factory()->working()->create();
        $customer = Customer::factory()->create(['name' => 'Ana Smith', 'email' => 'ana@example.com', 'phone' => '0400 000 000']);
        $address = Address::factory()->create(['customer_id' => $customer->id, 'line1' => '12 Rose St', 'suburb' => 'Norwood', 'postcode' => '5067']);

        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload(['name' => 'Someone Else', 'email' => 'ANA@example.com', 'phone' => '0499 999 999', 'line1' => '12 rose st.']))
            ->assertSessionHasNoErrors();

        $booking = Booking::query()->sole();
        $this->assertSame($customer->id, $booking->customer_id);
        $this->assertSame($address->id, $booking->address_id);
        $this->assertSame('Ana Smith', $customer->fresh()->name);
        $this->assertSame('0400 000 000', $customer->fresh()->phone);

        // Or chosen explicitly; an address of another customer is refused.
        $other = Address::factory()->create();
        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload(['customer_id' => $customer->id, 'address_id' => $other->id, 'window_key' => 'midday']))
            ->assertSessionHasErrors('address_id');
    }

    public function test_an_exact_time_with_clashes_needs_an_override(): void
    {
        $crew = Crew::factory()->working('08:00', '16:00')->create(['name' => 'Team Ana']);
        Booking::factory()->at(CarbonImmutable::parse('2026-11-03 09:00'))->create(['crew_id' => $crew->id, 'customer_id' => Customer::factory()->create(['name' => 'Ben Jones'])->id]);
        // 12:15 leaves only 15 minutes after Ben's 9–12 job, and 3 h 30 runs to 3:45 pm.
        $exact = ['mode' => 'exact', 'start_time' => '12:15', 'crew_id' => $crew->id, 'window_key' => null];

        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload($exact))
            ->assertSessionHasErrors(['conflicts' => 'Overlaps with Ben Jones, 9:00 am–12:00 pm (travel time included).']);
        $this->assertSame(1, Booking::query()->count());
        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload([...$exact, 'start_time' => '13:00']))
            ->assertSessionHasErrors(['conflicts' => "Outside Team Ana's hours (8:00 am–4:00 pm)."]);

        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload([...$exact, 'override' => true]))->assertSessionHasNoErrors();
        $booking = Booking::query()->latest('id')->first();
        $this->assertSame('12:15', $booking->starts_at->format('H:i'));
        $this->assertSame('12–2 pm', $booking->window_label);
        $this->assertSame(['created', 'override'], $booking->events->pluck('type')->all());
        $this->assertStringStartsWith('Booked despite: Overlaps with Ben Jones', $booking->events->last()->describe());

        // Without a team: accepted, flagged until one is assigned; a time in no window gets its own label.
        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload(['mode' => 'exact', 'start_time' => '14:30', 'crew_id' => null, 'date' => '2026-11-10']))->assertSessionHasNoErrors();
        $unassigned = Booking::query()->latest('id')->first();
        $this->assertNull($unassigned->crew_id);
        $this->assertTrue($unassigned->needs_attention);
        $this->assertSame('Arriving 2:30 pm', $unassigned->window_label);
    }

    public function test_a_full_window_is_refused_and_quote_requests_become_bookings(): void
    {
        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload())->assertSessionHasErrors('window_key');

        Crew::factory()->working()->create();
        $quote = QuoteRequest::factory()->create(['email' => 'ana@example.com', 'status' => QuoteStatus::Quoted]);
        $this->actingAs($this->editor())->get("/admin/bookings/create?quote={$quote->id}")->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/create', false)
            ->where('prefill.quoteId', $quote->id)
            ->where('prefill.email', 'ana@example.com')
            ->has('windows', 3));

        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload(['quote_request_id' => $quote->id]))->assertSessionHasNoErrors();
        $booking = Booking::query()->sole();
        $this->assertSame(BookingSource::Quote, $booking->source);
        $this->assertSame($booking->id, $quote->fresh()->booking_id);
        $this->assertSame(QuoteStatus::Won, $quote->fresh()->status);
    }

    public function test_status_changes_follow_the_allowed_steps(): void
    {
        Event::fake([BookingStatusChanged::class]);
        // Earlier today, so it can be completed.
        $booking = Booking::factory()->at(CarbonImmutable::parse('2026-11-02 06:00'), 60)->create();
        $editor = $this->editor();

        $this->actingAs($editor)->patch("/admin/bookings/{$booking->id}/status", ['status' => 'confirmed'])->assertSessionHas('success', 'Booking confirmed.');
        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNotNull($booking->confirmed_at);
        Event::assertDispatched(BookingStatusChanged::class, fn (BookingStatusChanged $event) => $event->to === BookingStatus::Confirmed && $event->by === 'team');

        // Confirmed can't go back to declined.
        $this->actingAs($editor)->patch("/admin/bookings/{$booking->id}/status", ['status' => 'declined'])->assertSessionHas('error');
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $this->actingAs($editor)->patch("/admin/bookings/{$booking->id}/status", ['status' => 'completed', 'price_final' => '210.50'])->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame(21050, $booking->price_final);
        $this->assertNotNull($booking->completed_at);

        $other = Booking::factory()->create(['needs_attention' => true]);
        $this->actingAs($editor)->patch("/admin/bookings/{$other->id}/status", ['status' => 'cancelled', 'reason' => 'Customer moved away', 'notify' => false])->assertSessionHasNoErrors();
        $other->refresh();
        $this->assertSame('team', $other->cancelled_by);
        $this->assertSame('Customer moved away', $other->cancel_reason);
        $this->assertFalse($other->needs_attention);
        $this->assertSame("Cancelled by {$editor->name}: Customer moved away", $other->events->last()->describe());
        Event::assertDispatched(BookingStatusChanged::class, fn (BookingStatusChanged $event) => $event->to === BookingStatus::Cancelled && ! $event->notifyCustomer);
    }

    public function test_the_team_moves_a_booking_by_window_or_exact_time(): void
    {
        Event::fake([BookingRescheduled::class]);
        $ana = Crew::factory()->working()->create(['name' => 'Team Ana']);
        $ben = Crew::factory()->working()->create(['name' => 'Team Ben']);
        $booking = Booking::factory()->at(CarbonImmutable::parse('2026-11-03 08:00'))->create(['crew_id' => $ana->id, 'needs_attention' => true]);
        $editor = $this->editor();

        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/move", ['date' => '2026-11-05', 'mode' => 'window', 'window_key' => 'midday'])->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame('2026-11-05 10:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertFalse($booking->needs_attention);
        Event::assertDispatched(BookingRescheduled::class, fn (BookingRescheduled $event) => $event->from->format('Y-m-d H:i') === '2026-11-03 08:00');

        // Same time, other team: no reschedule announced, the change is in the history.
        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/move", ['date' => '2026-11-05', 'mode' => 'exact', 'start_time' => '10:00', 'crew_id' => $ben->id])->assertSessionHasNoErrors();
        $this->assertSame($ben->id, $booking->fresh()->crew_id);
        Event::assertDispatchedTimes(BookingRescheduled::class, 1);
        $this->assertSame("Assigned to Team Ben by {$editor->name}", $booking->fresh()->events->last()->describe());

        // Onto Ana's other job: refused without an override.
        Booking::factory()->at(CarbonImmutable::parse('2026-11-06 09:00'))->create(['crew_id' => $ana->id]);
        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/move", ['date' => '2026-11-06', 'mode' => 'exact', 'start_time' => '09:00', 'crew_id' => $ana->id])->assertSessionHasErrors('conflicts');

        $booking->update(['status' => BookingStatus::Cancelled]);
        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/move", ['date' => '2026-11-10', 'mode' => 'window', 'window_key' => 'morning'])
            ->assertSessionHas('error', 'Only pending or confirmed bookings can be moved.');
    }

    public function test_final_price_attention_notes_and_the_booking_page(): void
    {
        $booking = Booking::factory()->create(['needs_attention' => true, 'attention_reason' => 'Team off', 'customer_notes' => 'Dog is friendly']);
        $booking->address->update(['access_instructions' => 'Key safe 4821']);
        $editor = $this->editor();

        $this->actingAs($editor)->patch("/admin/bookings/{$booking->id}", ['price_final' => '199', 'dismiss_attention' => true])->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame(19900, $booking->price_final);
        $this->assertFalse($booking->needs_attention);

        $this->actingAs($editor)->post("/admin/bookings/{$booking->id}/notes", ['body' => 'Called to confirm'])->assertSessionHasNoErrors();
        $this->actingAs($editor)->post("/admin/customers/{$booking->customer_id}/notes", ['body' => 'Prefers Tuesdays'])->assertSessionHasNoErrors();
        $this->assertSame(['booking', 'customer'], Note::query()->orderBy('id')->pluck('notable_type')->all());

        $this->actingAs($editor)->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/show', false)
            ->where('booking.address.accessInstructions', 'Key safe 4821')
            ->where('booking.customerNotes', 'Dog is friendly')
            ->where('booking.priceFinal', 19900)
            ->where('next', [['value' => 'confirmed', 'label' => 'Confirmed'], ['value' => 'declined', 'label' => 'Declined'], ['value' => 'cancelled', 'label' => 'Cancelled']])
            ->where('booking.history.0.text', "Final price set to $199.00 by {$editor->name}")
            ->has('notes', 1));
    }

    public function test_the_export_leaves_access_instructions_out(): void
    {
        $booking = Booking::factory()->create(['customer_id' => Customer::factory()->create(['name' => '=HYPERLINK("x")'])->id]);
        $booking->address->update(['access_instructions' => 'Key safe 4821']);

        $csv = $this->actingAs($this->editor())->get('/admin/bookings/export?tab=pending')->streamedContent();

        $this->assertStringContainsString($booking->reference, $csv);
        $this->assertStringNotContainsString('4821', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_availability_for_the_add_and_move_forms(): void
    {
        $crew = Crew::factory()->working('08:00', '16:00')->create(['name' => 'Team Ana']);
        $job = Booking::factory()->at(CarbonImmutable::parse('2026-11-02 09:00'))->create(['crew_id' => $crew->id, 'customer_id' => Customer::factory()->create(['name' => 'Ben Jones'])->id]);
        $query = http_build_query(['service_id' => $this->service->id, 'bedrooms' => '3', 'bathrooms' => '2', 'frequency' => 'once', 'date' => '2026-11-02']);

        // Today, for the team: the morning is taken (9–12 + travel), the afternoon is free.
        $this->actingAs($this->editor())->getJson("/admin/bookings/availability?{$query}")
            ->assertOk()
            ->assertJsonPath('minutes', 210)
            ->assertJsonPath('suggested', 210)
            ->assertJsonPath('price', 16500)
            ->assertJsonPath('fee', 2500)
            ->assertJsonPath('windows.0.free', false)
            ->assertJsonPath('windows.2.free', true)
            ->assertJsonPath('crews.0.hours', ['start' => '08:00', 'end' => '16:00'])
            ->assertJsonPath('crews.0.jobs.0', ['start' => '09:00', 'end' => '12:00', 'customer' => 'Ben Jones']);

        // Moving that job itself: it doesn't block its own morning.
        $this->actingAs($this->editor())->getJson("/admin/bookings/availability?{$query}&length=180&ignore={$job->id}")
            ->assertJsonPath('windows.0.free', true)
            ->assertJsonPath('crews.0.jobs', []);
    }

    public function test_customers_list_page_edit_and_lookup(): void
    {
        $booking = Booking::factory()->create(['status' => BookingStatus::Completed, 'price_estimate' => 20000, 'price_final' => 21000]);
        $customer = $booking->customer;
        $customer->update(['name' => 'Ana Smith', 'email' => 'ana@example.com']);
        $booking->address->update(['access_instructions' => 'Key safe 4821']);
        Customer::factory()->create(['name' => 'Ben Jones']);
        $editor = $this->editor();

        $this->actingAs($editor)->get('/admin/customers?search=ana')->assertInertia(fn (Assert $page) => $page
            ->component('admin/customers/index', false)
            ->has('customers.data', 1)
            ->where('customers.data.0.bookings', 1));
        $this->actingAs($editor)->get("/admin/customers/{$customer->id}")->assertInertia(fn (Assert $page) => $page
            ->component('admin/customers/show', false)
            ->where('customer.lifetimeValue', 21000)
            ->where('customer.addresses.0.accessInstructions', 'Key safe 4821')
            ->has('customer.bookings', 1));
        $this->actingAs($editor)->getJson('/admin/customers/lookup?q=ana')->assertJsonPath('0.email', 'ana@example.com')->assertJsonCount(1);
        $this->actingAs($editor)->getJson('/admin/customers/lookup?q=a')->assertJsonCount(0);

        $this->actingAs($editor)->put("/admin/customers/{$customer->id}", ['name' => 'Ana Smith-Jones', 'email' => 'Ana.SJ@Example.com', 'phone' => null])->assertSessionHasNoErrors();
        $this->assertSame('ana.sj@example.com', $customer->fresh()->email);
        $ben = Customer::query()->where('name', 'Ben Jones')->sole();
        $this->actingAs($editor)->put("/admin/customers/{$customer->id}", ['name' => 'Ana', 'email' => strtoupper($ben->email)])->assertSessionHasErrors('email');

        $this->actingAs($editor)->put("/admin/customers/{$customer->id}/addresses/{$booking->address_id}", [
            'line1' => '14 Rose St', 'suburb' => 'Norwood', 'access_instructions' => 'Key under the mat',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Key under the mat', $booking->address->fresh()->access_instructions);
        // Another customer's address isn't reachable through this one.
        $this->actingAs($editor)->put("/admin/customers/{$ben->id}/addresses/{$booking->address_id}", ['line1' => 'x', 'suburb' => 'y'])->assertNotFound();
    }

    public function test_anonymising_keeps_the_bookings_without_personal_details(): void
    {
        $booking = Booking::factory()->create(['customer_notes' => 'Gate code 1234', 'price_final' => 20000]);
        $customer = $booking->customer;
        $booking->address->update(['access_instructions' => 'Key safe 4821']);
        $booking->notes()->create(['body' => 'Their dog is called Rex']);
        $customer->notes()->create(['body' => 'Lives with Sam']);

        $this->actingAs($this->owner())->post("/admin/customers/{$customer->id}/anonymize")->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('Former customer', $customer->name);
        $this->assertNull($customer->phone);
        $this->assertStringEndsWith('@anonymised.invalid', $customer->email);
        $address = $booking->address->fresh();
        $this->assertSame('Address removed', $address->line1);
        $this->assertNull($address->access_instructions);
        $booking->refresh();
        $this->assertNull($booking->customer_notes);
        $this->assertSame(20000, $booking->price_final);
        $this->assertSame(0, Note::query()->count());

        $this->actingAs($this->owner())->delete("/admin/customers/{$customer->id}")->assertRedirect('/admin/customers');
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_anonymising_also_scrubs_history_reasons_and_quote_requests(): void
    {
        $crew = Crew::factory()->working()->create();
        $ana = Customer::factory()->create(['name' => 'Ana Smith', 'email' => 'ana@example.com']);
        $anasJob = Booking::factory()->at(CarbonImmutable::parse('2026-11-03 09:00'))->create(['customer_id' => $ana->id, 'crew_id' => $crew->id, 'cancel_reason' => 'Ana is moving to Perth']);
        $anasJob->record('status', ['to' => 'cancelled', 'reason' => 'Ana is moving to Perth', 'by' => 'team']);
        // Someone else's booking placed over Ana's, with the clash in its history.
        $other = Booking::factory()->create();
        $other->record('override', ['reasons' => ['Overlaps with Ana Smith, 9:00 am–12:00 pm (travel time included).']]);
        $other->update(['needs_attention' => true, 'attention_reason' => 'Overlaps with Ana Smith, 9:00 am–12:00 pm (travel time included).']);
        // A longer name that merely contains hers is left alone.
        $lisa = Booking::factory()->create(['needs_attention' => true, 'attention_reason' => 'Overlaps with Ana Smithson.']);
        $quote = QuoteRequest::factory()->create(['name' => 'Ana Smith', 'email' => 'ana@example.com', 'phone' => '0412 345 678', 'priorities' => 'Ana’s dog sheds']);

        $this->actingAs($this->owner())->post("/admin/customers/{$ana->id}/anonymize")->assertSessionHasNoErrors();

        $this->assertNull($anasJob->fresh()->cancel_reason);
        $this->assertArrayNotHasKey('reason', $anasJob->events()->first()->data);
        $this->assertSame(['Overlaps with a former customer, 9:00 am–12:00 pm (travel time included).'], $other->events()->first()->data['reasons']);
        $this->assertSame('Overlaps with a former customer, 9:00 am–12:00 pm (travel time included).', $other->fresh()->attention_reason);
        $this->assertSame('Overlaps with Ana Smithson.', $lisa->fresh()->attention_reason);
        $quote->refresh();
        $this->assertSame('Former customer', $quote->name);
        $this->assertNull($quote->phone);
        $this->assertNull($quote->priorities);
        $this->assertStringEndsWith('@anonymised.invalid', $quote->email);
    }

    public function test_review_fixes_for_quotes_past_dates_and_completing(): void
    {
        Crew::factory()->working()->create();
        $editor = $this->editor();

        // A quote request can only be booked once.
        $quote = QuoteRequest::factory()->create(['email' => 'ana@example.com']);
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['quote_request_id' => $quote->id]))->assertSessionHasNoErrors();
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['quote_request_id' => $quote->id, 'window_key' => 'midday']))
            ->assertSessionHasErrors(['quote_request_id' => 'This quote request already has a booking.']);

        // A past day in window mode gets a clear message; an exact time records it.
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['date' => '2026-10-30']))->assertSessionHasErrors('date');
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['date' => '2026-10-30', 'mode' => 'exact', 'start_time' => '09:00', 'crew_id' => null]))->assertSessionHasNoErrors();
        $past = Booking::query()->latest('id')->first();

        // A visit that hasn't happened can't be completed; a past one can, and shows in "Past" right away.
        $future = Booking::query()->where('starts_at', '>', now())->first();
        $this->actingAs($editor)->patch("/admin/bookings/{$future->id}/status", ['status' => 'completed'])->assertSessionHas('error', 'This visit hasn’t started yet.');
        $this->actingAs($editor)->patch("/admin/bookings/{$past->id}/status", ['status' => 'completed', 'price_final' => '180'])->assertSessionHasNoErrors();
        $this->assertSame(['created', 'status', 'price'], $past->fresh()->events->pluck('type')->all());
        $this->actingAs($editor)->patch("/admin/bookings/{$past->id}/status", ['status' => 'no_show'])->assertSessionHasNoErrors();
        $this->assertNull($past->fresh()->completed_at);

        $today = Booking::factory()->at(CarbonImmutable::parse('2026-11-02 07:00'), 60)->create(['status' => BookingStatus::Completed]);
        $references = collect($this->actingAs($editor)->get('/admin/bookings?tab=past')->viewData('page')['props']['bookings']['data'])->pluck('reference');
        $this->assertContains($today->reference, $references);

        // Hidden extras are refused; typed access details update a known address.
        $hidden = PriceExtra::query()->create(['name' => 'Hidden', 'is_published' => false]);
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['extras' => [$hidden->id], 'window_key' => 'afternoon']))->assertSessionHasErrors('extras.0');
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['access_instructions' => 'New code 9999', 'window_key' => 'afternoon']))->assertSessionHasNoErrors();
        $this->assertSame('New code 9999', Customer::findByEmail('ana@example.com')->addresses()->first()->access_instructions);
    }

    public function test_the_menu_counts_pending_booking_requests(): void
    {
        Booking::factory()->count(2)->create();
        Booking::factory()->create(['status' => BookingStatus::Confirmed]);

        $this->actingAs($this->editor())->get('/admin/bookings')->assertInertia(fn (Assert $page) => $page->where('inbox.bookings', 2));
    }

    public function test_the_admin_pages_exist_and_the_dashboard_shows_todays_cleans(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('bookings', null));

        $crew = Crew::factory()->create();
        $today = Booking::factory()->at(CarbonImmutable::parse('2026-11-02 10:00'), 120)->create(['crew_id' => $crew->id, 'status' => BookingStatus::Confirmed, 'price_estimate' => 20000]);
        Booking::factory()->at(CarbonImmutable::parse('2026-11-04 10:00'), 120)->create(['status' => BookingStatus::Pending, 'needs_attention' => true]);
        Booking::factory()->at(CarbonImmutable::parse('2026-11-05 10:00'), 120)->create(['status' => BookingStatus::Confirmed, 'price_estimate' => 15000, 'price_final' => 18000]);
        // Next week: not in this week's total.
        Booking::factory()->at(CarbonImmutable::parse('2026-11-10 10:00'), 120)->create(['status' => BookingStatus::Confirmed, 'price_estimate' => 99900]);

        $this->actingAs($editor)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')
            ->where('bookings.today.0.id', $today->id)
            ->count('bookings.today', 1)
            ->where('bookings.pending', 1)
            ->where('bookings.attention', 1)
            ->where('bookings.weekCount', 2)
            ->where('bookings.weekValue', 38000));

        foreach (['/admin/bookings/calendar', '/admin/bookings/calendar?view=day', '/admin/bookings/calendar?view=month', '/admin/bookings/create', "/admin/bookings/{$today->id}"] as $url) {
            $this->actingAs($editor)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component(str_contains($url, 'calendar') ? 'admin/bookings/calendar' : (str_contains($url, 'create') ? 'admin/bookings/create' : 'admin/bookings/show')));
        }

        $quote = QuoteRequest::factory()->create();
        $this->actingAs($editor)->get("/admin/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page->where('quote.bookingId', null));
    }

    public function test_moving_into_the_past_asks_first_and_emails_nobody(): void
    {
        Event::fake([BookingRescheduled::class]);
        $crew = Crew::factory()->working('08:00', '16:00', [1, 2, 3, 4, 5, 6])->create();
        $booking = Booking::factory()->at(CarbonImmutable::parse('2026-11-04 09:00'), 120)->create(['crew_id' => $crew->id, 'status' => BookingStatus::Confirmed]);
        $move = ['date' => '2026-10-30', 'mode' => 'exact', 'start_time' => '09:00', 'crew_id' => $crew->id, 'notify' => true];

        $this->actingAs($this->editor())->post("/admin/bookings/{$booking->id}/move", $move)->assertSessionHasErrors(['conflicts' => 'That time has already passed.']);
        $this->assertSame('2026-11-04 09:00', $booking->fresh()->starts_at->format('Y-m-d H:i'));

        $this->actingAs($this->editor())->post("/admin/bookings/{$booking->id}/move", [...$move, 'override' => true])->assertSessionHasNoErrors();
        $this->assertSame('2026-10-30 09:00', $booking->fresh()->starts_at->format('Y-m-d H:i'));
        Event::assertDispatched(BookingRescheduled::class, fn (BookingRescheduled $event) => $event->notifyCustomer === false);
    }

    public function test_a_past_move_shows_its_clashes_too_and_a_past_job_recorded_later_emails_nobody(): void
    {
        Event::fake([BookingCreated::class]);
        $crew = Crew::factory()->working('08:00', '16:00', [1, 2, 3, 4, 5, 6])->create();
        Booking::factory()->at(CarbonImmutable::parse('2026-10-30 09:00'), 120)->create(['crew_id' => $crew->id, 'status' => BookingStatus::Confirmed]);
        $booking = Booking::factory()->at(CarbonImmutable::parse('2026-11-04 09:00'), 120)->create(['crew_id' => $crew->id, 'status' => BookingStatus::Confirmed]);

        $this->actingAs($this->editor())->post("/admin/bookings/{$booking->id}/move", ['date' => '2026-10-30', 'mode' => 'exact', 'start_time' => '09:30', 'crew_id' => $crew->id])
            ->assertSessionHasErrors('conflicts');
        $this->assertStringContainsString("That time has already passed.\nOverlaps with", session('errors')->first('conflicts'));

        $this->actingAs($this->editor())->post('/admin/bookings', $this->payload(['mode' => 'exact', 'date' => '2026-10-29', 'start_time' => '09:00', 'crew_id' => $crew->id, 'notify' => true]))
            ->assertSessionHasNoErrors();
        Event::assertDispatched(BookingCreated::class, fn (BookingCreated $event) => $event->notifyCustomer === false);
    }

    public function test_the_team_books_chosen_hours_and_changes_them_later(): void
    {
        $crew = Crew::factory()->working()->create();
        $oven = PriceExtra::query()->create(['name' => 'Oven', 'duration_minutes' => 30]);
        $editor = $this->editor();

        // 2 h 30 plus the oven's 30 minutes: 3 hours at $40 after the $80 minimum, plus the fee.
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['minutes' => 150, 'extras' => [$oven->id]]))->assertSessionHasNoErrors();
        $booking = Booking::query()->sole();
        $this->assertSame([180, 12000 + 2500, 2500], [$booking->duration_minutes, $booking->price_estimate, $booking->booking_fee]);
        $this->assertSame([['id' => $oven->id, 'name' => 'Oven', 'minutes' => 30]], $booking->extras);
        $this->assertSame('$145.00 (includes the $25.00 booking fee)', CustomerBookingMail::price($booking));
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['minutes' => 90, 'window_key' => 'afternoon']))->assertSessionHasErrors('minutes');

        // A typed price includes the fee.
        $this->actingAs($editor)->post('/admin/bookings', $this->payload(['minutes' => 120, 'price' => '100', 'date' => '2026-11-04']))->assertSessionHasNoErrors();
        $typed = Booking::query()->latest('id')->first();
        $this->assertSame([10000, 2500], [$typed->price_estimate, $typed->booking_fee]);

        // Four hours instead: priced again, the planned end follows.
        $this->actingAs($editor)->patch("/admin/bookings/{$booking->id}", ['minutes' => 240])->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame([270, 8000 + 10000 + 2500], [$booking->duration_minutes, $booking->price_estimate]);
        $this->assertSame('12:30', $booking->ends_at->format('H:i'));
        $this->assertSame('Booked for 4 h 30 min at $205.00 by '.$editor->name, $booking->events()->where('type', 'hours')->sole()->describe());

        // Past the end of the team's day it clashes, unless overridden.
        $this->actingAs($editor)->patch("/admin/bookings/{$booking->id}", ['minutes' => 600])->assertSessionHasErrors('conflicts');
        $this->assertSame(270, $booking->fresh()->duration_minutes);
        $this->actingAs($editor)->patch("/admin/bookings/{$booking->id}", ['minutes' => 600, 'override' => true])->assertSessionHasNoErrors();
        $this->assertSame(630, $booking->fresh()->duration_minutes);
    }

    public function test_emails_word_an_exact_arrival_time_naturally(): void
    {
        $booking = Booking::factory()->at(CarbonImmutable::parse('2026-11-04 10:45'))->create(['window_key' => 'custom', 'window_label' => 'Arriving 10:45 am', 'status' => BookingStatus::Confirmed]);
        $html = (new BookingConfirmed($booking))->render();

        $this->assertStringContainsString('arrive at 10:45 am on Wednesday 4 November', $html);
        $this->assertStringNotContainsString('Arriving Arriving', Ics::for($booking));
        $this->assertSame('between 8–10 am', Booking::factory()->make(['window_label' => '8–10 am'])->arrivalPhrase());
    }
}
