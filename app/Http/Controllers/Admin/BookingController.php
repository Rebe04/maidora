<?php

namespace App\Http\Controllers\Admin;

use App\Bookings\Availability;
use App\Bookings\BookingDraft;
use App\Bookings\BookingPlacer;
use App\Bookings\BookingQuote;
use App\Bookings\BookingTransitions;
use App\Bookings\SeriesGenerator;
use App\Bookings\SlotConflict;
use App\Bookings\SlotTaken;
use App\Content\PriceEstimator;
use App\Enums\BookingFrequency;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Events\Bookings\BookingCreated;
use App\Events\Bookings\BookingRescheduled;
use App\Http\Controllers\Admin\Concerns\InboxFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminBookingRequest;
use App\Http\Requests\Admin\MoveBookingRequest;
use App\Models\Address;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\Crew;
use App\Models\CrewHour;
use App\Models\Customer;
use App\Models\Note;
use App\Models\PriceExtra;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\TimeOff;
use App\Support\Csv;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The team's bookings: lists, a booking's page, adding, moving and changing status. */
class BookingController extends Controller
{
    use InboxFilters;

    /** The list's tabs, in order. */
    private const TABS = ['pending', 'upcoming', 'attention', 'past', 'cancelled'];

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('admin/bookings/index', [
            'bookings' => $this->filtered($filters)
                ->with(['customer:id,name', 'address:id,suburb', 'crew:id,name,color'])
                ->paginate(self::PER_PAGE)
                ->withQueryString()
                ->through(fn (Booking $booking) => $this->row($booking)),
            'filters' => $filters,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $tab) => [$tab => $this->tab($tab)->count()]),
            'crews' => Crew::query()->ordered()->get(['id', 'name', 'color']),
        ]);
    }

    /** The calendar: a day (one column per team), a week or a month. */
    public function calendar(Request $request): Response
    {
        $view = in_array($request->query('view'), ['day', 'week', 'month'], true) ? $request->query('view') : 'week';
        $date = self::dateParam($request->query('date'));
        [$from, $to] = match ($view) {
            'day' => [$date, $date->addDay()],
            'week' => [$date->startOfWeek(CarbonImmutable::MONDAY), $date->startOfWeek(CarbonImmutable::MONDAY)->addWeek()],
            default => [$date->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $date->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->addDay()->startOfDay()],
        };

        return Inertia::render('admin/bookings/calendar', [
            'view' => $view,
            'date' => $date->toDateString(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => CarbonImmutable::today()->toDateString(),
            'bookings' => Booking::query()->with(['customer:id,name', 'address:id,suburb'])
                ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::NoShow])
                ->overlapping($from, $to)->orderBy('starts_at')->get()
                ->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'reference' => $booking->reference,
                    'customerName' => $booking->customer->name,
                    'suburb' => $booking->address->suburb,
                    'service' => $booking->service_title,
                    'startsAt' => $booking->starts_at->toIso8601String(),
                    'endsAt' => $booking->ends_at->toIso8601String(),
                    'windowLabel' => $booking->window_label,
                    'crewId' => $booking->crew_id,
                    'status' => $booking->status->value,
                    'statusLabel' => $booking->status->label(),
                    'needsAttention' => $booking->needs_attention,
                    'isRequest' => $booking->hasPlaceholderTime(),
                ]),
            'timeOff' => TimeOff::query()->overlapping($from, $to)->orderBy('starts_at')->get()->map(fn (TimeOff $off) => [
                'id' => $off->id,
                'crewId' => $off->crew_id,
                'startsAt' => $off->starts_at->toIso8601String(),
                'endsAt' => $off->ends_at->toIso8601String(),
                'reason' => $off->reason,
            ]),
            'crews' => Crew::query()->ordered()->with('hours')->get()->map(fn (Crew $crew) => [
                'id' => $crew->id,
                'name' => $crew->name,
                'color' => $crew->color,
                'isActive' => $crew->is_active,
                'hours' => $crew->hours->map(fn (CrewHour $hour) => ['weekday' => $hour->weekday, 'start' => substr($hour->starts_at, 0, 5), 'end' => substr($hour->ends_at, 0, 5)])->values(),
            ]),
        ]);
    }

    /** A day's jobs for one team (or all), to print or share: where to go, how to get in, what to do. */
    public function runSheet(Request $request): Response
    {
        $date = self::dateParam($request->query('date'));
        $crewId = ctype_digit((string) $request->query('crew')) ? (int) $request->query('crew') : null;

        $bookings = Booking::query()->with(['customer', 'address', 'crew:id,name,color'])
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::Completed])
            ->overlapping($date, $date->addDay())
            ->when($crewId !== null, fn (Builder $query) => $query->where('crew_id', $crewId))
            ->orderBy('crew_id')->orderBy('starts_at')->get();

        return Inertia::render('admin/bookings/run-sheet', [
            'date' => $date->toDateString(),
            'crewId' => $crewId,
            'crews' => Crew::query()->ordered()->get(['id', 'name', 'color']),
            'jobs' => $bookings->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'startsAt' => $booking->starts_at->toIso8601String(),
                'endsAt' => $booking->ends_at->toIso8601String(),
                'windowLabel' => $booking->window_label,
                'status' => $booking->status->value,
                'crew' => $booking->crew ? ['id' => $booking->crew->id, 'name' => $booking->crew->name, 'color' => $booking->crew->color] : null,
                'customerName' => $booking->customer->name,
                'phone' => $booking->customer->phone,
                'address' => $booking->address->oneLine(),
                'accessInstructions' => $booking->address->access_instructions,
                'parking' => $booking->address->parking,
                'pets' => $booking->address->pets,
                'service' => $booking->service_title,
                'rooms' => "{$booking->bedrooms} bed · {$booking->bathrooms} bath",
                'extras' => array_column($booking->extras ?? [], 'name'),
                'customerNotes' => $booking->customer_notes,
            ]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($this->filters($request))->with(['customer', 'address', 'crew:id,name'])->lazy()
            ->map(fn (Booking $booking) => [
                $booking->reference,
                $booking->starts_at->format('Y-m-d'),
                $booking->window_label,
                $booking->starts_at->format('H:i'),
                $booking->ends_at->format('H:i'),
                $booking->status->label(),
                $booking->customer->name,
                $booking->customer->email,
                $booking->customer->phone,
                $booking->address->suburb,
                $booking->service_title,
                $booking->bedrooms,
                $booking->bathrooms,
                $booking->frequency->label(),
                $booking->crew?->name,
                self::dollars($booking->price_estimate),
                self::dollars($booking->price_final),
                $booking->source->label(),
            ]);

        // Access instructions and notes never leave the admin.
        return Csv::download('maidora-bookings-'.now()->format('Y-m-d').'.csv', [
            'Reference', 'Date', 'Arrival window', 'Planned start', 'Planned end', 'Status', 'Customer', 'Email', 'Phone', 'Suburb',
            'Service', 'Bedrooms', 'Bathrooms', 'Frequency', 'Assigned to', 'Price', 'Final price', 'Source',
        ], $rows);
    }

    public function show(Booking $booking): Response
    {
        $booking->load([
            'customer', 'address', 'crew:id,name,color', 'series', 'service',
            'events' => fn ($query) => $query->with('user:id,name'),
            'notes' => fn ($query) => $query->latest()->latest('id')->with('user:id,name'),
        ]);

        return Inertia::render('admin/bookings/show', [
            'booking' => [
                ...$this->row($booking),
                'endsAt' => $booking->ends_at->toIso8601String(),
                'customer' => ['id' => $booking->customer->id, 'name' => $booking->customer->name, 'email' => $booking->customer->email, 'phone' => $booking->customer->phone],
                'address' => [
                    'id' => $booking->address->id,
                    'oneLine' => $booking->address->oneLine(),
                    // The team sees how to get in; nothing else does.
                    'accessInstructions' => $booking->address->access_instructions,
                    'parking' => $booking->address->parking,
                    'pets' => $booking->address->pets,
                    'mapsUrl' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($booking->address->oneLine()),
                ],
                'serviceId' => $booking->service_id,
                'bedrooms' => $booking->bedrooms,
                'bathrooms' => $booking->bathrooms,
                'frequency' => $booking->frequency->value,
                'frequencyLabel' => $booking->frequency->label(),
                'extras' => $booking->extras ?? [],
                'durationMinutes' => $booking->duration_minutes,
                // The hours that can be booked for its service (none once the service is deleted).
                'hourOptions' => $booking->service ? PriceEstimator::options($booking->service) : [],
                'priceEstimate' => $booking->price_estimate,
                'bookingFee' => $booking->booking_fee,
                'priceFinal' => $booking->price_final,
                'customerNotes' => $booking->customer_notes,
                'cancelReason' => $booking->cancel_reason,
                'cancelledBy' => $booking->cancelled_by,
                'series' => $booking->series ? ['id' => $booking->series->id, 'frequency' => $booking->series->frequency->label(), 'status' => $booking->series->status->label()] : null,
                'quoteId' => QuoteRequest::query()->where('booking_id', $booking->id)->value('id'),
                // What the customer asked for on the website.
                'preferences' => $booking->preferred_days === null ? null : collect($booking->preferenceRows())
                    ->map(fn (string $value, string $label) => ['label' => $label, 'value' => $value])->values()->all(),
                'visitsPerWeek' => $booking->visits_per_week,
                'canAddDay' => $booking->frequency === BookingFrequency::Weekly && $booking->visits_per_week > 1 && $booking->status->holdsSlot(),
                // The other days of the week already added for it.
                'addedDays' => $booking->events->where('type', 'day_added')->map(fn (BookingEvent $event) => [
                    'id' => $event->data['id'] ?? null,
                    'reference' => $event->data['reference'] ?? '',
                ])->filter(fn (array $day) => $day['id'] !== null)->values()->all(),
                'history' => $booking->events->map(fn (BookingEvent $event) => [
                    'id' => $event->id,
                    'text' => $event->describe(),
                    'at' => $event->created_at->toIso8601String(),
                ]),
            ],
            'notes' => $booking->notes->map(fn (Note $note) => $note->toAdminArray()),
            'next' => collect($booking->status->next())
                // Completed and no-show are refused before the visit starts: not offered either.
                ->reject(fn (BookingStatus $status) => $booking->starts_at->isFuture() && in_array($status, [BookingStatus::Completed, BookingStatus::NoShow], true))
                ->map(fn (BookingStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                ->values(),
            'crews' => Crew::query()->ordered()->get(['id', 'name', 'color', 'is_active']),
            'windows' => Settings::bookings()['windows'],
        ]);
    }

    public function create(Request $request): Response
    {
        $quote = $request->integer('quote') ? QuoteRequest::query()->find($request->integer('quote')) : null;
        $customer = $request->integer('customer')
            ? Customer::query()->find($request->integer('customer'))
            : ($quote ? Customer::findByEmail($quote->email) : null);

        return Inertia::render('admin/bookings/create', [
            'prefill' => [
                'quoteId' => $quote?->id,
                'customer' => $customer ? CustomerController::option($customer) : null,
                'name' => $quote?->name,
                'email' => $quote?->email,
                'phone' => $quote?->phone,
                'suburb' => $quote?->suburb,
                'serviceId' => $quote ? Service::query()->where('slug', $quote->service)->value('id') : null,
                'bedrooms' => $quote?->bedrooms,
                'bathrooms' => $quote?->bathrooms,
                'frequency' => $quote?->frequency,
                'date' => $quote?->preferred_date?->toDateString(),
                'price' => $quote?->estimated_value === null ? null : $quote->estimated_value / 100,
                'notes' => $quote?->priorities,
            ],
            ...$this->formOptions(),
        ]);
    }

    public function store(AdminBookingRequest $request): RedirectResponse
    {
        $data = $request->validated();
        if ($data['mode'] === 'window' && CarbonImmutable::parse($data['date'])->lt(CarbonImmutable::today())) {
            return back()->withErrors(['date' => 'That day has passed. To record a past job, set an exact time.'])->withInput();
        }
        if (($data['repeat'] ?? false) && $data['status'] !== 'confirmed') {
            return back()->withErrors(['repeat' => 'A regular clean starts from a confirmed booking: set it to confirmed, or repeat it later.'])->withInput();
        }
        $customer = $this->customerFor($data);
        $address = $this->addressFor($customer, $data);
        $service = Service::query()->findOrFail($data['service_id']);
        $frequency = BookingFrequency::from($data['frequency']);
        $quote = BookingQuote::for($service, $data['bedrooms'], $data['bathrooms'], $frequency->value, $data['extras'] ?? [], $data['minutes'] ?? null);
        if (($data['price'] ?? null) !== null) {
            // A price typed by the team includes the booking fee, as the quoted one does.
            $price = (int) round((float) $data['price'] * 100);
            $quote = new BookingQuote($price, $quote->minutes, $quote->extras, min($quote->fee, $price));
        }
        $fromQuote = ($data['quote_request_id'] ?? null) !== null;

        $draft = new BookingDraft(
            customer: $customer,
            address: $address,
            service: $service,
            serviceTitle: $service->title,
            bedrooms: $data['bedrooms'],
            bathrooms: $data['bathrooms'],
            frequency: $frequency,
            quote: $quote,
            date: CarbonImmutable::parse($data['date']),
            windowKey: $data['window_key'] ?? 'custom',
            status: BookingStatus::from($data['status']),
            source: $fromQuote ? BookingSource::Quote : BookingSource::Admin,
            customerNotes: $data['customer_notes'] ?? null,
            userId: $request->user()->id,
        );

        try {
            $booking = $data['mode'] === 'window'
                ? BookingPlacer::forTeam()->place($draft)
                : BookingPlacer::forTeam()->placeAt($draft, $data['crew_id'] ?? null, CarbonImmutable::parse("{$data['date']} {$data['start_time']}"), (bool) ($data['override'] ?? false));
        } catch (SlotTaken) {
            return back()->withErrors(['window_key' => 'Nobody is free in that window on that day. Choose another window, or set an exact time.'])->withInput();
        } catch (SlotConflict $conflict) {
            return back()->withErrors(['conflicts' => implode("\n", $conflict->reasons)])->withInput();
        }

        if (filled($data['crew_note'] ?? null)) {
            $booking->notes()->create(['body' => trim($data['crew_note']), 'for_crew' => true, 'user_id' => $request->user()->id]);
        }
        if ($fromQuote) {
            QuoteRequest::query()->findOrFail($data['quote_request_id'])->update(['booking_id' => $booking->id, 'status' => QuoteStatus::Won]);
        }
        // A past job recorded afterwards isn't news to the customer.
        BookingCreated::dispatch($booking, 'team', (bool) ($data['notify'] ?? false) && ! $booking->starts_at->isPast());
        if (($data['repeat'] ?? false) && $frequency->repeats()) {
            SeriesGenerator::make()->startFrom($booking, $frequency, $request->user()->id);
        }

        return redirect()->route('admin.bookings.show', $booking)->with('success', "Booking {$booking->reference} added.");
    }

    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            // Dollars in the form, cents stored.
            'price_final' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100000'],
            'dismiss_attention' => ['sometimes', 'accepted'],
            // The hours booked (extras aside): the price and the planned length follow.
            'minutes' => ['sometimes', 'required', ...BookingQuote::minutesRules($booking->service_id)],
            'override' => ['boolean'],
        ], [
            'minutes.multiple_of' => 'Choose the hours in half-hour steps.',
        ]);

        if (array_key_exists('minutes', $data)) {
            if ($booking->service === null) {
                return back()->with('error', 'Its service was deleted, so its hours can’t be priced. Set the final price instead.');
            }
            $minutes = BookingQuote::roundMinutes($data['minutes'] + array_sum(array_column($booking->extras ?? [], 'minutes')));
            $price = PriceEstimator::price($booking->service, $minutes, $booking->frequency->value, Settings::prices());

            try {
                BookingPlacer::forTeam()->resize($booking, $minutes, (bool) ($data['override'] ?? false), $request->user()->id);
            } catch (SlotConflict $conflict) {
                return back()->withErrors(['conflicts' => implode("\n", $conflict->reasons)]);
            } catch (LogicException $exception) {
                return back()->with('error', $exception->getMessage());
            }
            // Priced like a new booking: the hours at the service's rate, plus the fee it carried.
            $booking->update(['price_estimate' => $price === null ? $booking->price_estimate : $price + $booking->booking_fee]);
            $booking->record('hours', ['minutes' => $minutes, 'price' => $booking->price_estimate], $request->user()->id);
        }

        if (array_key_exists('price_final', $data)) {
            $cents = $data['price_final'] === null ? null : (int) round((float) $data['price_final'] * 100);
            if ($cents !== $booking->price_final) {
                $booking->update(['price_final' => $cents]);
                $booking->record('price', ['price' => $cents], $request->user()->id);
            }
        }
        if (isset($data['dismiss_attention'])) {
            // For a website request, the office has dealt with it: its time is the agreed one.
            $booking->update(['needs_attention' => false, 'attention_reason' => null, 'placeholder_time' => false]);
        }

        return back()->with('success', 'Booking updated.');
    }

    public function status(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', new Enum(BookingStatus::class)],
            'reason' => ['nullable', 'string', 'max:300'],
            'notify' => ['boolean'],
            'price_final' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100000'],
        ]);
        $to = BookingStatus::from($data['status']);
        // The final price is saved first, so whoever reacts to the change (the thank-you email) sees it.
        $price = ($data['price_final'] ?? null) === null ? null : (int) round((float) $data['price_final'] * 100);

        try {
            BookingTransitions::apply($booking, $to, $data['reason'] ?? null, 'team', $request->user()->id, (bool) ($data['notify'] ?? true), $price);
        } catch (LogicException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', match ($to) {
            BookingStatus::Confirmed => 'Booking confirmed.',
            BookingStatus::Declined => 'Booking declined.',
            BookingStatus::Cancelled => 'Booking cancelled.',
            BookingStatus::Completed => 'Marked as completed.',
            BookingStatus::NoShow => 'Marked as a no-show.',
            BookingStatus::Pending => 'Booking updated.',
        });
    }

    public function move(MoveBookingRequest $request, Booking $booking): RedirectResponse
    {
        $data = $request->validated();
        $from = $booking->starts_at;
        $past = $data['mode'] === 'exact' && CarbonImmutable::parse("{$data['date']} {$data['start_time']}")->isPast();

        // Usually a slip (a drop on the wrong day); "Move anyway" records when it really happened.
        if ($past && ! ($data['override'] ?? false)) {
            // "Move anyway" overrides everything at once, so any clash is shown now too.
            $start = CarbonImmutable::parse("{$data['date']} {$data['start_time']}");
            $clashes = ($data['crew_id'] ?? null) === null ? [] : Availability::forTeam()->conflicts((int) $data['crew_id'], $start, $start->addMinutes($booking->duration_minutes), $booking->id);

            return back()->withErrors(['conflicts' => implode("\n", ['That time has already passed.', ...$clashes])]);
        }

        try {
            $booking = $data['mode'] === 'window'
                ? BookingPlacer::forTeam()->reschedule($booking, CarbonImmutable::parse($data['date']), $data['window_key'], 'team', $request->user()->id)
                : BookingPlacer::forTeam()->moveTo($booking, $data['crew_id'] ?? null, CarbonImmutable::parse("{$data['date']} {$data['start_time']}"), (bool) ($data['override'] ?? false), $request->user()->id);
        } catch (SlotTaken) {
            return back()->withErrors(['window_key' => 'Nobody is free in that window on that day. Choose another window, or set an exact time.']);
        } catch (SlotConflict $conflict) {
            return back()->withErrors(['conflicts' => implode("\n", $conflict->reasons)]);
        } catch (LogicException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if (! $booking->starts_at->eq($from)) {
            // Nothing to tell the customer about a visit already behind them.
            BookingRescheduled::dispatch($booking, $from, 'team', ! $past && (bool) ($data['notify'] ?? true));
        }

        return back()->with('success', 'Booking moved.');
    }

    public function destroy(Booking $booking): RedirectResponse
    {
        $booking->delete();

        return redirect()->route('admin.bookings.index')->with('success', 'Booking deleted.');
    }

    /**
     * Price, length, free windows and each team's day, for the add and move forms.
     * The team isn't held to the notice period.
     */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'bedrooms' => ['required', Rule::in(PriceEstimator::BEDROOMS)],
            'bathrooms' => ['required', Rule::in(PriceEstimator::BATHROOMS)],
            'frequency' => ['required', Rule::enum(BookingFrequency::class)],
            'minutes' => BookingQuote::minutesRules($request->input('service_id')),
            'extras' => ['array'],
            'extras.*' => ['integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            // Moving a booking keeps its own length.
            'length' => ['nullable', 'integer', 'min:15', 'max:1440'],
            'ignore' => ['nullable', 'integer'],
        ]);
        $service = Service::query()->findOrFail($data['service_id']);
        $quote = BookingQuote::for($service, $data['bedrooms'], $data['bathrooms'], $data['frequency'], array_map('intval', $data['extras'] ?? []), $data['minutes'] ?? null);
        $minutes = $data['length'] ?? $quote->minutes;
        $date = CarbonImmutable::parse($data['date']);
        $ignore = $data['ignore'] ?? null;

        $free = Availability::forTeam()->days($date, $date, $minutes, $ignore)[$date->toDateString()] ?? [];
        $jobs = Booking::query()->with('customer:id,name')->holdingSlot()->whereNotNull('crew_id')
            ->overlapping($date, $date->addDay())
            ->when($ignore, fn (Builder $query) => $query->whereKeyNot($ignore))
            ->orderBy('starts_at')->get()->groupBy('crew_id');

        return response()->json([
            'price' => $quote->price,
            'fee' => $quote->fee,
            'minutes' => $minutes,
            'suggested' => BookingQuote::suggestedMinutes($service, $data['bedrooms'], $data['bathrooms']),
            'windows' => collect(Settings::bookings()['windows'])->map(fn (array $window) => [...$window, 'free' => $free[$window['key']] ?? false])->values(),
            'crews' => Crew::query()->active()->ordered()->with('hours')->get()->map(function (Crew $crew) use ($date, $jobs) {
                $hours = $crew->hours->first(fn (CrewHour $hour) => $hour->weekday === $date->isoWeekday());

                return [
                    'id' => $crew->id,
                    'name' => $crew->name,
                    'color' => $crew->color,
                    'hours' => $hours ? ['start' => substr($hours->starts_at, 0, 5), 'end' => substr($hours->ends_at, 0, 5)] : null,
                    'jobs' => ($jobs[$crew->id] ?? collect())->map(fn (Booking $job) => [
                        'start' => $job->starts_at->format('H:i'),
                        'end' => $job->ends_at->format('H:i'),
                        'customer' => $job->customer->name,
                    ])->values(),
                ];
            }),
        ]);
    }

    /**
     * @param  array{tab: string, crew: int|string|null, search: string}  $filters
     * @return Builder<Booking>
     */
    private function filtered(array $filters): Builder
    {
        $query = $this->tab($filters['tab']);

        if ($filters['crew'] === 'none') {
            $query->whereNull('crew_id');
        } elseif ($filters['crew'] !== null) {
            $query->where('crew_id', $filters['crew']);
        }

        $term = trim($filters['search']);
        if ($term !== '') {
            // LIKE wildcards typed in the search are literal (explicit ESCAPE, same on MySQL and SQLite).
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(fn (Builder $query) => $query
                ->whereRaw("reference like ? escape '!'", [$like])
                ->orWhereHas('customer', fn (Builder $customer) => $customer
                    ->whereRaw("name like ? escape '!'", [$like])
                    ->orWhereRaw("email like ? escape '!'", [$like])
                    ->orWhereRaw("phone like ? escape '!'", [$like]))
                ->orWhereHas('address', fn (Builder $address) => $address
                    ->whereRaw("suburb like ? escape '!'", [$like])
                    ->orWhereRaw("line1 like ? escape '!'", [$like])));
        }

        return $query;
    }

    /** @return Builder<Booking> */
    private function tab(string $tab): Builder
    {
        $today = CarbonImmutable::today();

        return match ($tab) {
            'pending' => Booking::query()->where('status', BookingStatus::Pending)->orderBy('starts_at')->orderBy('id'),
            'upcoming' => Booking::query()->where('status', BookingStatus::Confirmed)->where('starts_at', '>=', $today)->orderBy('starts_at')->orderBy('id'),
            'attention' => Booking::query()->holdingSlot()->where('needs_attention', true)->orderBy('starts_at')->orderBy('id'),
            // Before today, or already completed / missed (a clean finished this morning belongs here).
            'past' => Booking::query()
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query->where('status', BookingStatus::Confirmed)->where('starts_at', '<', $today))
                    ->orWhereIn('status', [BookingStatus::Completed, BookingStatus::NoShow]))
                ->orderByDesc('starts_at')->orderByDesc('id'),
            default => Booking::query()->whereIn('status', [BookingStatus::Cancelled, BookingStatus::Declined])->orderByDesc('cancelled_at')->orderByDesc('id'),
        };
    }

    /** @return array{tab: string, crew: int|string|null, search: string} */
    private function filters(Request $request): array
    {
        $tab = $request->query('tab');
        if (! in_array($tab, self::TABS, true)) {
            // Requests waiting for an answer come first; otherwise what's coming up.
            $tab = Booking::query()->where('status', BookingStatus::Pending)->exists() ? 'pending' : 'upcoming';
        }
        $crew = $request->query('crew');
        $crew = $crew === 'none' ? 'none' : (is_string($crew) && ctype_digit($crew) ? (int) $crew : null);

        return ['tab' => $tab, 'crew' => $crew, 'search' => mb_substr((string) $request->query('search', ''), 0, 100)];
    }

    /** @return array<string, mixed> */
    private function row(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'customerName' => $booking->customer->name,
            'suburb' => $booking->address->suburb,
            'service' => $booking->service_title,
            'startsAt' => $booking->starts_at->toIso8601String(),
            'windowLabel' => $booking->window_label,
            'crew' => $booking->crew ? ['id' => $booking->crew->id, 'name' => $booking->crew->name, 'color' => $booking->crew->color] : null,
            'status' => $booking->status->value,
            'statusLabel' => $booking->status->label(),
            'needsAttention' => $booking->needs_attention,
            'attentionReason' => $booking->attention_reason,
            // A website request the office hasn't arranged: its time is only a placeholder.
            'isRequest' => $booking->hasPlaceholderTime(),
            'price' => $booking->price_final ?? $booking->price_estimate,
            'priceIsFinal' => $booking->price_final !== null,
            'source' => $booking->source->label(),
        ];
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'services' => Service::query()->ordered()->get()->map(fn (Service $service) => [
                ...$service->only(['id', 'title', 'is_bookable', 'asks_frequency', 'is_published']),
                'hours' => PriceEstimator::options($service),
            ]),
            'extras' => PriceExtra::query()->published()->ordered()->get(['id', 'name', 'duration_minutes']),
            'crews' => Crew::query()->active()->ordered()->get(['id', 'name', 'color']),
            'windows' => Settings::bookings()['windows'],
            'bedrooms' => PriceEstimator::BEDROOMS,
            'bathrooms' => PriceEstimator::BATHROOMS,
            'frequencies' => array_map(fn (BookingFrequency $frequency) => ['value' => $frequency->value, 'label' => $frequency->label()], BookingFrequency::cases()),
        ];
    }

    /**
     * The chosen customer, or the one with this email, or a new one. An existing
     * customer's details are left as they are (they're edited on their own page).
     *
     * @param  array<string, mixed>  $data
     */
    private function customerFor(array $data): Customer
    {
        if (($data['customer_id'] ?? null) !== null) {
            return Customer::query()->findOrFail($data['customer_id']);
        }

        return Customer::findByEmail($data['email'])
            ?? Customer::query()->create(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null]);
    }

    /**
     * The chosen address, or one of the customer's that is the same place, or a new one.
     *
     * @param  array<string, mixed>  $data
     */
    private function addressFor(Customer $customer, array $data): Address
    {
        if (($data['address_id'] ?? null) !== null) {
            return $customer->addresses()->findOrFail($data['address_id']);
        }

        $fields = array_intersect_key($data, array_flip(['line1', 'line2', 'suburb', 'postcode', 'access_instructions', 'parking', 'pets']));
        $existing = $customer->addresses()->get()->first(fn (Address $address) => $address->isSamePlace($fields));
        if ($existing === null) {
            return $customer->addresses()->create($fields);
        }

        // Details the team typed for a known place update it (blank ones leave it as it was).
        $existing->update(array_filter(
            array_intersect_key($fields, array_flip(['access_instructions', 'parking', 'pets'])),
            fn ($value) => $value !== null && $value !== '',
        ));

        return $existing;
    }

    /** A "2026-11-03" query value, or today when it's missing or malformed. */
    private static function dateParam(mixed $value): CarbonImmutable
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return CarbonImmutable::parse($value);
        }

        return CarbonImmutable::today();
    }

    private static function dollars(?int $cents): ?string
    {
        return $cents === null ? null : number_format($cents / 100, 2, '.', '');
    }
}
