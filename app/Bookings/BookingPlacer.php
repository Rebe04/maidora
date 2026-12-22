<?php

namespace App\Bookings;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Crew;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Turns a draft into a booking with a real crew and time. The search runs
 * again under a per-day lock, inside a transaction, so two people can't take
 * the same last slot: the second one gets SlotTaken. The team can also place
 * or move a job at an exact time; clashes then need an explicit override.
 */
final class BookingPlacer
{
    /** Why a website request is flagged until the office arranges it. */
    public const REQUEST_REASON = 'Website request: call the customer to agree the day, time and cleaner, then confirm.';

    public function __construct(private readonly Availability $availability) {}

    public static function make(): self
    {
        return new self(Availability::make());
    }

    /** For the team: no notice period, and as far ahead as they like. */
    public static function forTeam(): self
    {
        return new self(Availability::forTeam());
    }

    /** @throws SlotTaken */
    public function place(BookingDraft $draft): Booking
    {
        $window = $this->availability->window($draft->windowKey) ?? throw new SlotTaken('That arrival window is no longer offered.');

        return $this->locked($draft->date, function () use ($draft, $window) {
            $slot = $this->availability->slot($draft->date, $draft->windowKey, $draft->quote->minutes) ?? throw new SlotTaken;

            return $this->create($draft, [
                'window_key' => $window['key'],
                'window_label' => $window['label'],
                'starts_at' => $slot->startsAt,
                'ends_at' => $slot->endsAt,
                'crew_id' => $slot->crewId,
            ]);
        });
    }

    /**
     * A website request (the draft's preferences): placed on the draft's day at the start of
     * its window, with no crew and nothing checked, and flagged until the office has agreed a
     * time with the customer, moved it there and confirmed it.
     */
    public function request(BookingDraft $draft): Booking
    {
        $window = $this->availability->window($draft->windowKey) ?? throw new LogicException('That arrival window is no longer offered.');
        $startsAt = $draft->date->startOfDay()->setTimeFromTimeString($window['start']);

        return DB::transaction(fn () => $this->create($draft, [
            'window_key' => $window['key'],
            'window_label' => $window['label'],
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes($draft->quote->minutes),
            'crew_id' => null,
            'needs_attention' => true,
            'attention_reason' => self::REQUEST_REASON,
            'placeholder_time' => true,
            ...($draft->preferences?->columns() ?? []),
        ]));
    }

    /**
     * Places a booking at an exact time the team chose. With a crew, the time is
     * checked against their hours, time off and other jobs, and any clash stops
     * it unless $override (the clash is then kept in the booking's history).
     * Without a crew the booking is flagged until one is assigned.
     *
     * @throws SlotConflict
     */
    public function placeAt(BookingDraft $draft, ?int $crewId, CarbonImmutable $startsAt, bool $override): Booking
    {
        return $this->locked($startsAt, function () use ($draft, $crewId, $startsAt, $override) {
            $endsAt = $startsAt->addMinutes($draft->quote->minutes);
            $conflicts = $this->conflicts($crewId, $startsAt, $endsAt, null, $override);
            [$key, $label] = $this->windowFor($startsAt);

            $booking = $this->create($draft, [
                'window_key' => $key,
                'window_label' => $label,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'crew_id' => $crewId,
                ...self::assignment($crewId),
            ]);
            if ($conflicts !== []) {
                $booking->record('override', ['reasons' => $conflicts], $draft->userId);
            }

            return $booking;
        });
    }

    /**
     * Moves a booking to another day and window under the same rules as a new
     * booking (notice period, crews, buffer), keeping everything else.
     *
     * @param  'customer'|'team'  $by
     *
     * @throws SlotTaken
     */
    public function reschedule(Booking $booking, CarbonImmutable $date, string $windowKey, string $by = 'team', ?int $userId = null): Booking
    {
        self::ensureMovable($booking);
        $window = $this->availability->window($windowKey) ?? throw new SlotTaken('That arrival window is no longer offered.');

        return $this->locked($date, function () use ($booking, $date, $window, $by, $userId) {
            // Read again under the lock: it may have been cancelled meanwhile.
            Booking::query()->lockForUpdate()->whereKey($booking->id)->first();
            self::ensureMovable($booking->refresh());
            $slot = $this->availability->slot($date, $window['key'], $booking->duration_minutes, $booking->id) ?? throw new SlotTaken;
            $from = $booking->starts_at;

            $booking->update([
                'window_key' => $window['key'],
                'window_label' => $window['label'],
                'starts_at' => $slot->startsAt,
                'ends_at' => $slot->endsAt,
                'crew_id' => $slot->crewId,
                ...self::movedFields($booking),
                'needs_attention' => false,
                'attention_reason' => null,
                'placeholder_time' => false,
            ]);
            $booking->record('rescheduled', ['from' => $from->toIso8601String(), 'to' => $slot->startsAt->toIso8601String(), 'window' => $window['label'], 'by' => $by], $userId);

            return $booking;
        });
    }

    /**
     * Moves a booking to an exact time and crew the team chose (or just to another
     * crew, at the same time). Clashes stop it unless $override, as in placeAt().
     *
     * @throws SlotConflict
     */
    public function moveTo(Booking $booking, ?int $crewId, CarbonImmutable $startsAt, bool $override, ?int $userId = null): Booking
    {
        self::ensureMovable($booking);

        return $this->locked($startsAt, function () use ($booking, $crewId, $startsAt, $override, $userId) {
            Booking::query()->lockForUpdate()->whereKey($booking->id)->first();
            self::ensureMovable($booking->refresh());
            $endsAt = $startsAt->addMinutes($booking->duration_minutes);
            $conflicts = $this->conflicts($crewId, $startsAt, $endsAt, $booking->id, $override);
            $from = $booking->starts_at;
            $fromCrew = $booking->crew_id;
            $timeChanged = ! $from->eq($startsAt);
            [$key, $label] = $this->windowFor($startsAt);

            $booking->update([
                'window_key' => $key,
                'window_label' => $label,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'crew_id' => $crewId,
                ...self::assignment($crewId),
                // The team placed it: a website request's time is now theirs, not a placeholder.
                'placeholder_time' => false,
                ...($timeChanged ? self::movedFields($booking) : []),
                // Another team for one visit of a regular clean is a change of its own too.
                ...(! $timeChanged && $crewId !== $fromCrew && $booking->series_id !== null ? ['edited_individually' => true] : []),
            ]);

            if ($timeChanged) {
                $booking->record('rescheduled', ['from' => $from->toIso8601String(), 'to' => $startsAt->toIso8601String(), 'window' => $label, 'by' => 'team'], $userId);
            }
            if ($crewId !== $fromCrew) {
                $booking->record('crew', ['crew' => $crewId === null ? null : Crew::query()->whereKey($crewId)->value('name')], $userId);
            }
            if ($conflicts !== []) {
                $booking->record('override', ['reasons' => $conflicts], $userId);
            }

            return $booking;
        });
    }

    /**
     * Changes how long a booking is planned for, at the same start and with the
     * same crew (more hours booked, or the team's own time when two cleaners go).
     * Clashes stop it unless $override, as in placeAt(). The price is the caller's.
     *
     * @throws SlotConflict
     */
    public function resize(Booking $booking, int $minutes, bool $override, ?int $userId = null): Booking
    {
        self::ensureMovable($booking);

        return $this->locked($booking->starts_at, function () use ($booking, $minutes, $override, $userId) {
            Booking::query()->lockForUpdate()->whereKey($booking->id)->first();
            self::ensureMovable($booking->refresh());
            $endsAt = $booking->starts_at->addMinutes($minutes);
            $conflicts = $this->conflicts($booking->crew_id, $booking->starts_at, $endsAt, $booking->id, $override);

            $booking->update([
                'ends_at' => $endsAt,
                'duration_minutes' => $minutes,
                // Like a visit moved on its own, it keeps its length when the series changes.
                'edited_individually' => $booking->edited_individually || $booking->series_id !== null,
            ]);
            if ($conflicts !== []) {
                $booking->record('override', ['reasons' => $conflicts], $userId);
            }

            return $booking;
        });
    }

    /**
     * Runs the callback holding the day's lock, inside its own transaction.
     * Call it outside any other transaction: an outer one would commit after
     * the lock is released and let a second booking read the old state.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function locked(CarbonImmutable $date, Closure $callback): mixed
    {
        try {
            return Cache::lock('bookings:day:'.$date->toDateString(), 10)->block(5, fn () => DB::transaction($callback));
        } catch (LockTimeoutException) {
            throw new SlotTaken('We are busy taking another booking for that day. Please try again.');
        }
    }

    /**
     * @param  array<string, mixed>  $placement  Window, times and crew.
     */
    private function create(BookingDraft $draft, array $placement): Booking
    {
        $booking = Booking::query()->create([
            'customer_id' => $draft->customer->id,
            'address_id' => $draft->address->id,
            'series_id' => $draft->seriesId,
            'service_id' => $draft->service?->id,
            'service_title' => $draft->serviceTitle,
            'bedrooms' => $draft->bedrooms,
            'bathrooms' => $draft->bathrooms,
            'frequency' => $draft->frequency,
            'extras' => $draft->quote->extras === [] ? null : $draft->quote->extras,
            'status' => $draft->status,
            'price_estimate' => $draft->quote->price,
            'booking_fee' => $draft->quote->fee,
            'duration_minutes' => $draft->quote->minutes,
            'customer_notes' => $draft->customerNotes,
            'source' => $draft->source,
            'confirmed_at' => $draft->status === BookingStatus::Confirmed ? now() : null,
            'source_url' => $draft->sourceUrl,
            'utm' => $draft->utm,
            ...$placement,
        ]);
        $booking->record('created', ['source' => $draft->source->value, 'status' => $draft->status->value], $draft->userId);
        // Planned visits of a regular clean aren't the customer booking again.
        if ($draft->source !== BookingSource::Series) {
            $draft->customer->forceFill(['last_booked_at' => now()])->save();
        }

        return $booking;
    }

    /**
     * The crew's clashes for [$start, $end), or none without a crew.
     *
     * @return list<string>
     *
     * @throws SlotConflict When there are clashes and no override.
     */
    private function conflicts(?int $crewId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreBookingId, bool $override): array
    {
        $conflicts = $crewId === null ? [] : $this->availability->conflicts($crewId, $start, $end, $ignoreBookingId);
        if ($conflicts !== [] && ! $override) {
            throw new SlotConflict($conflicts);
        }

        return $conflicts;
    }

    /**
     * The arrival window an exact start falls in, or a window of its own ("Arriving 10:45 am").
     *
     * @return array{0: string, 1: string}
     */
    public function windowFor(CarbonImmutable $startsAt): array
    {
        $time = $startsAt->format('H:i');
        foreach ($this->availability->windows() as $window) {
            if ($window['start'] <= $time && $time <= $window['end']) {
                return [$window['key'], $window['label']];
            }
        }

        return ['custom', 'Arriving '.$startsAt->format('g:i a')];
    }

    /**
     * A booking without a crew is flagged until one is assigned; placing it with
     * a crew by hand settles whatever it was flagged for (the team chose this).
     *
     * @return array{needs_attention: bool, attention_reason: ?string}
     */
    private static function assignment(?int $crewId): array
    {
        return $crewId === null
            ? ['needs_attention' => true, 'attention_reason' => 'Not assigned to anyone yet.']
            : ['needs_attention' => false, 'attention_reason' => null];
    }

    /**
     * What changes on any booking moved to a new time.
     *
     * @return array{edited_individually: bool, reminder_sent_at: null}
     */
    private static function movedFields(Booking $booking): array
    {
        return [
            // A series visit moved on its own keeps its new time when the series changes.
            'edited_individually' => $booking->edited_individually || $booking->series_id !== null,
            // A new time deserves a new reminder.
            'reminder_sent_at' => null,
        ];
    }

    private static function ensureMovable(Booking $booking): void
    {
        if (! $booking->status->holdsSlot()) {
            throw new LogicException('Only pending or confirmed bookings can be moved.');
        }
    }
}
