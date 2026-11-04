<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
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
 * with what to collect (the cleaner takes payment at the home). No other customers; access
 * codes and phone numbers only on the day.
 */
class CrewPortalController extends Controller
{
    private const DAYS_AHEAD = 14;

    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today();
        $crewIds = $request->user()->crews()->pluck('crews.id');
        $bookings = Booking::query()->holdingSlot()
            ->whereIn('crew_id', $crewIds)
            ->where('starts_at', '>=', $today)->where('starts_at', '<', $today->addDays(self::DAYS_AHEAD + 1))
            ->with([
                'customer:id,name,phone', 'address', 'crew:id,name,color',
                'events' => fn ($query) => $query->whereIn('type', ['started', 'finished']),
                'notes' => fn ($query) => $query->where('for_crew', true)->oldest()->oldest('id')->with('user:id,name'),
            ])
            ->orderBy('starts_at')->orderBy('id')
            ->get();
        $checklists = Service::query()->whereIn('id', $bookings->pluck('service_id')->filter()->unique())->pluck('checklist', 'id');

        return Inertia::render('crew/index', [
            'today' => $today->toDateString(),
            'teams' => $request->user()->crews()->orderBy('sort_order')->get(['crews.id', 'name', 'color', 'solo'])->map->only(['id', 'name', 'color', 'solo']),
            'jobs' => $bookings->map(fn (Booking $booking) => $this->job($booking, $today, $checklists, $request->user()->id))->values(),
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
        $booking->notes()->create(['body' => trim($data['body']), 'for_crew' => true, 'user_id' => $request->user()->id]);

        return back()->with('success', 'Note sent to the office.');
    }

    /**
     * @param  Collection<int, mixed>  $checklists
     * @return array<string, mixed>
     */
    private function job(Booking $booking, CarbonImmutable $today, Collection $checklists, int $userId): array
    {
        $onTheDay = $booking->starts_at->isSameDay($today);
        $event = fn (string $type) => $booking->events->firstWhere('type', $type)?->created_at?->toIso8601String();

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
            'startedAt' => $event('started'),
            'finishedAt' => $event('finished'),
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
