<?php

namespace App\Bookings;

use App\Enums\BookingFrequency;
use Carbon\CarbonImmutable;

/**
 * When a website customer would like their clean (2026-12-21): the days that suit them,
 * an arrival window and when to start. Nothing is checked against the teams: the office
 * calls, agrees a day and a cleaner, and confirms. Until then the booking sits at a
 * placeholder time worked out from these, never shown to the customer as their booking.
 */
final readonly class Preferences
{
    public const ANY_DAY = 'any';

    /** The most cleans a week a customer can ask for. */
    public const MAX_VISITS_PER_WEEK = 5;

    /** How far to look for one of the preferred days (two weeks always holds one). */
    private const SEARCH_DAYS = 14;

    /**
     * @param  list<int>|list<'any'>  $days  ISO weekdays (1 = Monday), or `['any']`.
     * @param  ?CarbonImmutable  $startDate  Null: as soon as possible.
     */
    public function __construct(
        public array $days,
        public string $windowKey,
        public ?CarbonImmutable $startDate,
        public int $visitsPerWeek = 1,
    ) {}

    /**
     * From the website's validated fields. "Any day" with days besides it is just any day.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromRequest(array $data, BookingFrequency $frequency): self
    {
        $days = in_array(self::ANY_DAY, $data['days'], true)
            ? [self::ANY_DAY]
            : collect($data['days'])->map(fn ($day) => (int) $day)->unique()->sort()->values()->all();

        return new self(
            days: $days,
            windowKey: $data['window_key'],
            startDate: ($data['start'] ?? 'asap') === 'date' ? CarbonImmutable::parse($data['start_date'])->startOfDay() : null,
            visitsPerWeek: self::visitsFor($data['visits_per_week'] ?? null, $frequency),
        );
    }

    /** Cleans a week that count: what was asked for (1–5) for a weekly clean, one for anything else. */
    public static function visitsFor(mixed $requested, BookingFrequency $frequency): int
    {
        return $frequency === BookingFrequency::Weekly ? max(1, min(self::MAX_VISITS_PER_WEEK, (int) $requested)) : 1;
    }

    /** The first day a website customer can ask to start on: today plus the notice period. */
    public static function firstDay(): CarbonImmutable
    {
        return Availability::make()->earliestStart()->startOfDay();
    }

    /** The last day a website customer can ask to start on. */
    public static function lastDay(): CarbonImmutable
    {
        return Availability::make()->lastDate()->startOfDay();
    }

    public function anyDay(): bool
    {
        return $this->days === [self::ANY_DAY];
    }

    /**
     * Where the request waits: the first preferred day (any day the business offers, for
     * "any day") from the day asked for, at the start of the window, and never inside the
     * notice period.
     *
     * @param  list<int>  $offered  The weekdays the business offers.
     */
    public function placeholderStart(Availability $availability, array $offered): CarbonImmutable
    {
        $window = $availability->window($this->windowKey) ?? $availability->windows()[0];
        $earliest = $availability->earliestStart();
        $from = $this->startDate !== null && $this->startDate->greaterThan($earliest->startOfDay()) ? $this->startDate : $earliest->startOfDay();
        $days = $this->anyDay() ? $offered : $this->days;

        for ($offset = 0; $offset < self::SEARCH_DAYS; $offset++) {
            $start = $from->addDays($offset)->setTimeFromTimeString($window['start']);
            if (in_array($start->dayOfWeekIso, $days, true) && $start->greaterThanOrEqualTo($earliest)) {
                return $start;
            }
        }

        // No such day (nothing offered): the first moment after the notice period, in the window.
        $start = $from->setTimeFromTimeString($window['start']);

        return $start->lessThan($earliest) ? $start->addDay() : $start;
    }

    /**
     * The booking's columns for these preferences.
     *
     * @return array{preferred_days: list<int|string>, preferred_window: string, preferred_date: ?string, visits_per_week: int}
     */
    public function columns(): array
    {
        return [
            'preferred_days' => $this->days,
            'preferred_window' => $this->windowKey,
            'preferred_date' => $this->startDate?->toDateString(),
            'visits_per_week' => $this->visitsPerWeek,
        ];
    }
}
