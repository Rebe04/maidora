<?php

namespace App\Http\Controllers;

use App\Bookings\BookingMailer;
use App\Enums\BookingStatus;
use App\Mail\Bookings\CrewNoteMail;
use App\Models\Booking;
use App\Models\Note;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "My jobs" for cleaners, on their phone: their teams' cleans today and in the next two weeks,
 * with what to collect (the cleaner takes payment at the home), and a month calendar of them.
 * No other customers; access codes and phone numbers only on the day.
 */
class CrewPortalController extends Controller
{
    private const DAYS_AHEAD = 14;

    /** On the calendar and their own pages: the jobs ahead, and the done ones to look back on. */
    private const CALENDAR = [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::Completed];

    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today();
        $view = $request->query('view') === 'calendar' ? 'calendar' : 'upcoming';
        $calendar = fn () => $this->calendar($request->user()->crews()->pluck('crews.id'), $this->month($request->query('month'), $today), $today);

        return Inertia::render('crew/index', [
            'today' => $today->toDateString(),
            'view' => $view,
            // Closures, so changing month reloads only the calendar.
            'teams' => fn () => $request->user()->crews()->orderBy('sort_order')->get(['crews.id', 'name', 'color', 'solo'])->map->only(['id', 'name', 'color', 'solo']),
            'jobs' => fn () => $this->upcoming($request, $today),
            // The list is the usual way in: the calendar loads when asked for.
            'calendar' => $view === 'calendar' ? $calendar : Inertia::optional($calendar),
        ]);
    }

    /** One of their jobs on its own page, from the list or the calendar; past ones to look back on. */
    public function show(Request $request, Booking $booking): Response
    {
        $this->authorizeJob($request, $booking);
        $today = CarbonImmutable::today();
        [$first, $last] = $this->months($today);
        abort_unless(in_array($booking->status, self::CALENDAR, true) && $booking->starts_at->gte($first) && $booking->starts_at->lt($last->addMonth()), 404);
        $booking->load($this->relations());

        return Inertia::render('crew/job', [
            'today' => $today->toDateString(),
            'showTeam' => $request->user()->crews()->count() > 1,
            'job' => $this->job($booking, $today, $this->checklists(collect([$booking])), $request->user()->id),
        ]);
    }

    public function start(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeToday($request, $booking);
        if (! $booking->events()->where('type', 'started')->exists()) {
            $booking->record('started', [], $request->user()->id);
        }

        return back()->with('success', 'Started. Have a good clean!');
    }

    public function finish(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeToday($request, $booking);
        if (! $booking->events()->where('type', 'finished')->exists()) {
            $booking->record('finished', [], $request->user()->id);
        }

        return back()->with('success', 'Finished. Thanks!');
    }

    /** A note for the office, kept with the booking. */
    public function note(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeJob($request, $booking);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        // Part of the job's conversation: they see it with the office's notes for them.
        $note = $booking->notes()->create(['body' => trim($data['body']), 'for_crew' => true, 'user_id' => $request->user()->id]);
        // Nobody watches the notes panel: the people who look after bookings hear about it.
        BookingMailer::toTeam(new CrewNoteMail($booking, $note, $request->user()->name));

        return back()->with('success', 'Note sent to the office.');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function upcoming(Request $request, CarbonImmutable $today): Collection
    {
        $bookings = Booking::query()->holdingSlot()
            ->whereIn('crew_id', $request->user()->crews()->pluck('crews.id'))
            ->where('starts_at', '>=', $today)->where('starts_at', '<', $today->addDays(self::DAYS_AHEAD + 1))
            ->with($this->relations())
            ->orderBy('starts_at')->orderBy('id')
            ->get();
        $checklists = $this->checklists($bookings);

        return $bookings->map(fn (Booking $booking) => $this->job($booking, $today, $checklists, $request->user()->id))->values();
    }

    /**
     * A month of their jobs in brief (when, who, which suburb, what), to pick one from:
     * nothing private, whatever the day.
     *
     * @param  Collection<int, int>  $crewIds
     * @return array<string, mixed>
     */
    private function calendar(Collection $crewIds, CarbonImmutable $month, CarbonImmutable $today): array
    {
        [$first, $last] = $this->months($today);

        return [
            'month' => $month->format('Y-m'),
            'first' => $first->format('Y-m'),
            'last' => $last->format('Y-m'),
            'jobs' => Booking::query()->whereIn('status', self::CALENDAR)
                ->whereIn('crew_id', $crewIds)
                ->where('starts_at', '>=', $month)->where('starts_at', '<', $month->addMonth())
                ->with(['customer:id,name', 'address:id,suburb', 'crew:id,name,color', 'events' => fn ($query) => $query->whereIn('type', ['started', 'finished'])])
                ->orderBy('starts_at')->orderBy('id')
                ->get()
                ->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'date' => $booking->starts_at->toDateString(),
                    'startsAt' => $booking->starts_at->toIso8601String(),
                    'endsAt' => $booking->ends_at->toIso8601String(),
                    'pending' => $booking->status === BookingStatus::Pending,
                    'team' => $booking->crew ? ['name' => $booking->crew->name, 'color' => $booking->crew->color] : null,
                    'customer' => $booking->customer->name,
                    'suburb' => $booking->address->suburb,
                    'service' => $booking->service_title,
                    'startedAt' => $this->event($booking, 'started'),
                    'finishedAt' => $this->event($booking, 'finished'),
                ])->values(),
        ];
    }

    /**
     * The months a cleaner can look through: last month (to look back) to three ahead
     * (regular cleans are planned about eight weeks out).
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function months(CarbonImmutable $today): array
    {
        return [$today->startOfMonth()->subMonth(), $today->startOfMonth()->addMonths(3)];
    }

    /** The month asked for ("2026-11"), kept within those; this month otherwise. */
    private function month(mixed $month, CarbonImmutable $today): CarbonImmutable
    {
        [$first, $last] = $this->months($today);
        $asked = is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $month)
            : $today->startOfMonth();

        return $asked->max($first)->min($last);
    }

    /** @return array<int|string, mixed> */
    private function relations(): array
    {
        return [
            'customer:id,name,phone', 'address', 'crew:id,name,color',
            'events' => fn ($query) => $query->whereIn('type', ['started', 'finished']),
            'notes' => fn ($query) => $query->where('for_crew', true)->oldest()->oldest('id')->with('user:id,name'),
        ];
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return Collection<int, mixed>
     */
    private function checklists(Collection $bookings): Collection
    {
        return Service::query()->whereIn('id', $bookings->pluck('service_id')->filter()->unique())->pluck('checklist', 'id');
    }

    private function event(Booking $booking, string $type): ?string
    {
        return $booking->events->firstWhere('type', $type)?->created_at?->toIso8601String();
    }

    /**
     * @param  Collection<int, mixed>  $checklists
     * @return array<string, mixed>
     */
    private function job(Booking $booking, CarbonImmutable $today, Collection $checklists, int $userId): array
    {
        $onTheDay = $booking->starts_at->isSameDay($today);

        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'date' => $booking->starts_at->toDateString(),
            'startsAt' => $booking->starts_at->toIso8601String(),
            'endsAt' => $booking->ends_at->toIso8601String(),
            'arrival' => $booking->arrivalLabel(),
            'pending' => $booking->status === BookingStatus::Pending,
            'team' => $booking->crew ? ['name' => $booking->crew->name, 'color' => $booking->crew->color] : null,
            'customer' => $booking->customer->name,
            'address' => $booking->address->oneLine(),
            'mapsUrl' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($booking->address->oneLine()),
            'service' => $booking->service_title,
            'home' => $booking->homeLabel(),
            // Cents: the final price once the office sets it, otherwise the price booked.
            'toCollect' => $booking->price_final ?? $booking->price_estimate,
            'extras' => array_column($booking->extras ?? [], 'name'),
            'checklist' => array_values(array_filter((array) ($checklists[$booking->service_id] ?? []), 'is_string')),
            // Customers sometimes write door codes here: on the day, like the access details.
            'notes' => $onTheDay ? $booking->customer_notes : null,
            'parking' => $booking->address->parking,
            'pets' => $booking->address->pets,
            // Only on the day: a phone left unlocked a week before shouldn't carry the key safe code.
            'onTheDay' => $onTheDay,
            'access' => $onTheDay ? $booking->address->access_instructions : null,
            'phone' => $onTheDay ? $booking->customer->phone : null,
            'startedAt' => $this->event($booking, 'started'),
            'finishedAt' => $this->event($booking, 'finished'),
            // The office's notes for them and their own, oldest first.
            'messages' => $booking->notes->map(fn (Note $note) => [
                'id' => $note->id,
                'body' => $note->body,
                'from' => $note->user_id === $userId ? 'You' : ($note->user?->name ?? 'The office'),
                'createdAt' => $note->created_at->toIso8601String(),
            ])->values(),
        ];
    }

    private function authorizeJob(Request $request, Booking $booking): void
    {
        abort_unless($booking->crew_id !== null && $request->user()->crews()->whereKey($booking->crew_id)->exists(), 404);
    }

    /** Start and finish are for today's jobs that still hold their time. */
    private function authorizeToday(Request $request, Booking $booking): void
    {
        $this->authorizeJob($request, $booking);
        abort_unless($booking->status->holdsSlot() && $booking->starts_at->isToday(), 403);
    }
}
