<?php

namespace App\Bookings;

use App\Models\Booking;
use App\Models\Crew;
use App\Models\TimeOff;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Which arrival windows can still take a job of a given length, and which
 * crew would do it. A window is free when some active crew working that day
 * can start inside it (on a 15-minute grid, window end included) and finish
 * before their day ends, without touching their time off, the business's
 * closures, or another pending/confirmed job plus the travel buffer either
 * side. The website only ever sees yes/no per window; crews and exact times
 * stay inside the admin.
 *
 * The search works on Unix timestamps: real elapsed seconds, so a job's
 * length stays right across daylight-saving changes, and every quarter hour
 * of Adelaide's clock is a quarter hour of UTC (its offsets end in :30).
 */
final class Availability
{
    private const STEP_SECONDS = BookingQuote::STEP_MINUTES * 60;

    /**
     * @param  array{windows: list<array{key: string, label: string, start: string, end: string}>, lead_hours: int, horizon_days: int, buffer_minutes: int}  $settings  As `Settings::bookings()` returns them.
     */
    public function __construct(private readonly array $settings) {}

    public static function make(): self
    {
        return new self(Settings::bookings());
    }

    /** For the team: no notice period, and up to a year ahead (they also book by phone). */
    public static function forTeam(): self
    {
        return new self([...Settings::bookings(), 'lead_hours' => 0, 'horizon_days' => 365]);
    }

    /** @return list<array{key: string, label: string, start: string, end: string}> */
    public function windows(): array
    {
        return $this->settings['windows'];
    }

    /** @return array{key: string, label: string, start: string, end: string}|null */
    public function window(string $key): ?array
    {
        return collect($this->settings['windows'])->firstWhere('key', $key);
    }

    /** The first moment a job may start: now plus the notice period. */
    public function earliestStart(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours($this->settings['lead_hours']);
    }

    /** The last day customers can book. */
    public function lastDate(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays($this->settings['horizon_days']);
    }

    /**
     * Free windows for each day from $from to $to (clamped to today … the last
     * bookable day): `['2026-11-03' => ['morning' => true, 'midday' => false, …], …]`.
     *
     * @return array<string, array<string, bool>>
     */
    public function days(CarbonImmutable $from, CarbonImmutable $to, int $minutes, ?int $ignoreBookingId = null): array
    {
        $from = $from->startOfDay()->max(CarbonImmutable::today());
        $to = $to->startOfDay()->min($this->lastDate());
        if ($from->gt($to)) {
            return [];
        }

        $context = $this->load($from, $to->addDay(), $ignoreBookingId);
        $days = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            foreach ($this->settings['windows'] as $window) {
                $days[$date->toDateString()][$window['key']] = $this->bestSlot($context, $date, $window, $minutes, decide: false) !== null;
            }
        }

        return $days;
    }

    /**
     * The crew and start time a job would get in this window, or null when none can take it.
     * Earliest start wins; then the crew with the fewest booked minutes that day; then crew order.
     */
    public function slot(CarbonImmutable $date, string $windowKey, int $minutes, ?int $ignoreBookingId = null): ?Slot
    {
        $date = $date->startOfDay();
        $window = $this->window($windowKey);
        if ($window === null || $date->lt(CarbonImmutable::today()) || $date->gt($this->lastDate())) {
            return null;
        }

        return $this->bestSlot($this->load($date, $date->addDay(), $ignoreBookingId), $date, $window, $minutes, decide: true);
    }

    /**
     * Why a crew can't do [$start, $end), in words for the team ("Overlaps with Ana Smith, 9:00 am–12:00 pm").
     * Empty when it can. Used when the team places or moves a job by hand.
     *
     * @return list<string>
     */
    public function conflicts(int $crewId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreBookingId = null): array
    {
        $crew = Crew::query()->with('hours')->find($crewId);
        if ($crew === null) {
            return ['That cleaner or team no longer exists.'];
        }

        $reasons = [];
        if (! $crew->is_active) {
            $reasons[] = "{$crew->name} is paused.";
        }

        $hours = $crew->hours->firstWhere('weekday', $start->isoWeekday());
        if ($hours === null) {
            $reasons[] = "{$crew->name} doesn't work on {$start->format('l')}s.";
        } elseif ($start->lt($this->at($start, $hours->starts_at)) || $end->gt($this->at($start, $hours->ends_at))) {
            $reasons[] = "Outside {$crew->name}'s hours ({$this->time($this->at($start, $hours->starts_at))}–{$this->time($this->at($start, $hours->ends_at))}).";
        }

        TimeOff::query()->overlapping($start, $end)->where(fn ($query) => $query->whereNull('crew_id')->orWhere('crew_id', $crewId))->get()
            ->each(function (TimeOff $off) use (&$reasons, $crew) {
                $why = $off->reason ? ": {$off->reason}" : '';
                $reasons[] = $off->crew_id === null ? "The business is closed{$why}." : "{$crew->name} is off{$why}.";
            });

        $buffer = $this->settings['buffer_minutes'];
        Booking::query()->with('customer:id,name')->holdingSlot()->where('crew_id', $crewId)
            ->overlapping($start->subMinutes($buffer), $end->addMinutes($buffer))
            ->when($ignoreBookingId, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->orderBy('starts_at')->get()
            ->each(function (Booking $booking) use (&$reasons) {
                $reasons[] = "Overlaps with {$booking->customer->name}, {$this->time($booking->starts_at)}–{$this->time($booking->ends_at)} (travel time included).";
            });

        return $reasons;
    }

    /**
     * Everything the search needs for [$from, $to), in three queries, as timestamps:
     * each crew's jobs widened by the travel buffer (plus their real span, for the
     * day's load), and time off per crew or for everyone.
     *
     * @return array{crews: Collection<int, Crew>, earliest: int, jobs: array<int, list<array{0: int, 1: int, 2: int, 3: int}>>, off: array<int|string, list<array{0: int, 1: int}>>}
     */
    private function load(CarbonImmutable $from, CarbonImmutable $to, ?int $ignoreBookingId): array
    {
        $buffer = $this->settings['buffer_minutes'] * 60;

        $jobs = [];
        Booking::query()->holdingSlot()->whereNotNull('crew_id')
            ->overlapping($from->subSeconds($buffer), $to->addSeconds($buffer))
            ->when($ignoreBookingId, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->get(['id', 'crew_id', 'starts_at', 'ends_at'])
            ->each(function (Booking $job) use (&$jobs, $buffer) {
                $start = $job->starts_at->getTimestamp();
                $end = $job->ends_at->getTimestamp();
                $jobs[(int) $job->crew_id][] = [$start - $buffer, $end + $buffer, $start, $end];
            });

        $off = ['all' => []];
        TimeOff::query()->overlapping($from, $to)->get()->each(function (TimeOff $timeOff) use (&$off) {
            $off[$timeOff->crew_id === null ? 'all' : (int) $timeOff->crew_id][] = [$timeOff->starts_at->getTimestamp(), $timeOff->ends_at->getTimestamp()];
        });

        return [
            'crews' => Crew::query()->active()->ordered()->with('hours')->get(),
            'earliest' => $this->earliestStart()->getTimestamp(),
            'jobs' => $jobs,
            'off' => $off,
        ];
    }

    /**
     * @param  array{crews: Collection<int, Crew>, earliest: int, jobs: array<int, list<array{0: int, 1: int, 2: int, 3: int}>>, off: array<int|string, list<array{0: int, 1: int}>>}  $context
     * @param  array{key: string, label: string, start: string, end: string}  $window
     * @param  bool  $decide  Whether to choose between crews; `days()` only needs to know if any can.
     */
    private function bestSlot(array $context, CarbonImmutable $date, array $window, int $minutes, bool $decide): ?Slot
    {
        $length = $minutes * 60;
        $windowStart = $this->at($date, $window['start'])->getTimestamp();
        $windowEnd = $this->at($date, $window['end'])->getTimestamp();

        /** @var array{0: int, 1: int}|null $best [start, crew id] */
        $best = null;
        $bestLoad = null;

        foreach ($context['crews'] as $crew) {
            $hours = $crew->hours->firstWhere('weekday', $date->isoWeekday());
            if ($hours === null) {
                continue;
            }
            $dayStart = $this->at($date, $hours->starts_at)->getTimestamp();
            $dayEnd = $this->at($date, $hours->ends_at)->getTimestamp();

            // Only what can touch this crew's day.
            $jobs = array_filter($context['jobs'][$crew->id] ?? [], fn (array $job) => $job[0] < $dayEnd && $job[1] > $dayStart);
            $off = array_filter([...$context['off']['all'], ...($context['off'][$crew->id] ?? [])], fn (array $timeOff) => $timeOff[0] < $dayEnd && $timeOff[1] > $dayStart);

            $start = null;
            for ($t = self::ceilToStep(max($windowStart, $dayStart, $context['earliest'])); $t <= $windowEnd; $t += self::STEP_SECONDS) {
                $end = $t + $length;
                if ($end > $dayEnd) {
                    break;
                }
                foreach ($jobs as $job) {
                    if ($t < $job[1] && $job[0] < $end) {
                        continue 2;
                    }
                }
                foreach ($off as $timeOff) {
                    if ($t < $timeOff[1] && $timeOff[0] < $end) {
                        continue 2;
                    }
                }
                $start = $t;
                break;
            }
            if ($start === null) {
                continue;
            }
            if (! $decide) {
                return $this->slotAt($crew->id, $start, $length);
            }

            if ($best === null || $start < $best[0]) {
                $best = [$start, $crew->id];
                $bestLoad = null;
            } elseif ($start === $best[0]) {
                // Only on a tie: the crew with fewer booked minutes that day takes it (the earlier crew keeps it on equal loads).
                $bestLoad ??= $this->dayLoad($context['jobs'][$best[1]] ?? [], $date);
                $load = $this->dayLoad($context['jobs'][$crew->id] ?? [], $date);
                if ($load < $bestLoad) {
                    $best = [$start, $crew->id];
                    $bestLoad = $load;
                }
            }
        }

        return $best === null ? null : $this->slotAt($best[1], $best[0], $length);
    }

    private function slotAt(int $crewId, int $start, int $length): Slot
    {
        $timezone = config('app.timezone');

        return new Slot($crewId, CarbonImmutable::createFromTimestamp($start, $timezone), CarbonImmutable::createFromTimestamp($start + $length, $timezone));
    }

    /**
     * Minutes of a crew's jobs that fall on this calendar day.
     *
     * @param  array<array{0: int, 1: int, 2: int, 3: int}>  $jobs
     */
    private function dayLoad(array $jobs, CarbonImmutable $date): int
    {
        $dayStart = $date->getTimestamp();
        $dayEnd = $date->addDay()->getTimestamp();

        return (int) array_sum(array_map(fn (array $job) => max(0, min($job[3], $dayEnd) - max($job[2], $dayStart)) / 60, $jobs));
    }

    /** That day at "HH:MM" or "HH:MM:SS", in the app's timezone. */
    private function at(CarbonImmutable $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString().' '.$time);
    }

    /** Up to the next quarter hour. */
    private static function ceilToStep(int $timestamp): int
    {
        return (int) (ceil($timestamp / self::STEP_SECONDS) * self::STEP_SECONDS);
    }

    private function time(CarbonImmutable $moment): string
    {
        return $moment->format('g:i a');
    }
}
