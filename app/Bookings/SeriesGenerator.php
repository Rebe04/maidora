<?php

namespace App\Bookings;

use App\Enums\BookingFrequency;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\SeriesStatus;
use App\Models\Booking;
use App\Models\BookingSeries;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Regular cleans: the visits of a series, planned a few weeks ahead. Each visit
 * keeps the usual team and start time when they're free; otherwise another
 * free team in the same window takes it, and failing that the visit is kept at
 * the usual time and flagged for the owner. Nothing is ever skipped silently,
 * and a date that already has a visit (even a cancelled one) is left alone,
 * so running it again is harmless.
 */
final class SeriesGenerator
{
    /** Why ending a regular clean cancels its upcoming visits (a restart plans those dates again). */
    private const ENDED = 'The regular clean ended.';

    public function __construct(private readonly BookingPlacer $placer) {}

    public static function make(): self
    {
        return new self(BookingPlacer::forTeam());
    }

    /** Makes a booking the first visit of a regular clean and plans the next ones. */
    public function startFrom(Booking $booking, BookingFrequency $frequency, ?int $userId = null): BookingSeries
    {
        if (! $frequency->repeats()) {
            throw new InvalidArgumentException('A regular clean needs a repeating frequency.');
        }

        $series = DB::transaction(function () use ($booking, $frequency) {
            // Two confirmations at once (a double click) mustn't make two series.
            if (Booking::query()->lockForUpdate()->whereKey($booking->id)->value('series_id') !== null) {
                throw new LogicException('This booking is already a regular clean.');
            }
            $series = BookingSeries::query()->create([
                'customer_id' => $booking->customer_id,
                'address_id' => $booking->address_id,
                'service_id' => $booking->service_id,
                'service_title' => $booking->service_title,
                'frequency' => $frequency,
                'weekday' => $booking->starts_at->isoWeekday(),
                'window_key' => $booking->window_key,
                'start_time' => $booking->starts_at->format('H:i:s'),
                'crew_id' => $booking->crew_id,
                'bedrooms' => $booking->bedrooms,
                'bathrooms' => $booking->bathrooms,
                'extras' => $booking->extras,
                // Later visits don't pay the first one's booking fee.
                'price' => $booking->price_estimate === null ? null : max(0, $booking->price_estimate - $booking->booking_fee),
                'duration_minutes' => $booking->duration_minutes,
                'starts_on' => $booking->starts_at->startOfDay(),
                'generated_until' => $booking->starts_at->startOfDay(),
            ]);
            $booking->update(['series_id' => $series->id, 'frequency' => $frequency]);

            return $series;
        });

        $this->generate($series, $userId);

        return $series;
    }

    /**
     * Plans the visits up to `series_weeks_ahead` from today (or the series' end).
     * Returns how many were created.
     */
    public function generate(BookingSeries $series, ?int $userId = null): int
    {
        $interval = $series->frequency->intervalWeeks();
        if ($series->status !== SeriesStatus::Active || $interval === null) {
            return 0;
        }

        // One run per series at a time (the nightly job and a "resume" click could meet).
        return Cache::lock("bookings:series:{$series->id}", 120)->block(30, function () use ($series, $interval, $userId) {
            $series->refresh();
            if ($series->status !== SeriesStatus::Active) {
                return 0;
            }

            $today = CarbonImmutable::today();
            $until = $today->addWeeks(Settings::bookings()['series_weeks_ahead']);
            if ($series->ends_on !== null && $series->ends_on->lt($until)) {
                $until = $series->ends_on;
            }
            $last = $series->generated_until ?? $series->starts_on;
            // Dates that already have a visit, whatever its status: a skipped (cancelled) visit stays skipped.
            // Not those cancelled by ending the clean: a restart plans them again.
            $taken = $series->bookings()
                ->where(fn ($query) => $query->whereNull('cancel_reason')->orWhere('cancel_reason', '!=', self::ENDED))
                ->pluck('starts_at')->map(fn (CarbonImmutable $start) => $start->toDateString())->flip();

            $created = 0;
            for ($date = $series->starts_on; $date->lte($until); $date = $date->addWeeks($interval)) {
                if ($date->lte($last) || $date->lt($today) || isset($taken[$date->toDateString()])) {
                    continue;
                }
                $this->visit($series, $date, $userId);
                $created++;
            }

            $series->update(['generated_until' => $until->max($last)]);

            return $created;
        });
    }

    public function pause(BookingSeries $series): void
    {
        $series->update(['status' => SeriesStatus::Paused]);
    }

    /**
     * Planning starts again from today; dates missed while paused aren't caught up. An ended
     * clean restarts the same way, and the visits its end cancelled are planned again.
     */
    public function resume(BookingSeries $series, ?int $userId = null): int
    {
        $series->update($series->status === SeriesStatus::Ended
            ? ['status' => SeriesStatus::Active, 'ends_on' => null, 'generated_until' => null]
            : ['status' => SeriesStatus::Active]);

        return $this->generate($series, $userId);
    }

    /**
     * Ends a regular clean: no more visits, and the planned ones from now on are
     * cancelled (without an email for each: the team tells the customer once).
     * Returns how many visits were cancelled.
     */
    public function end(BookingSeries $series, ?int $userId = null): int
    {
        $series->update(['status' => SeriesStatus::Ended, 'ends_on' => CarbonImmutable::today()]);

        $future = $series->bookings()->holdingSlot()->where('starts_at', '>=', now())->get();
        foreach ($future as $visit) {
            BookingTransitions::apply($visit, BookingStatus::Cancelled, self::ENDED, 'team', $userId, notifyCustomer: false);
        }

        return $future->count();
    }

    /**
     * Changes the series from one visit on ("this and future visits"): team,
     * usual start time, price per visit (booking fee aside) and length. Visits changed on their own keep their
     * changes. A visit whose new time clashes is moved anyway and flagged.
     * Returns how many visits were flagged.
     *
     * @param  array{crew_id?: ?int, start_time?: string, price?: ?int, duration_minutes?: int}  $changes
     */
    public function changeFrom(BookingSeries $series, Booking $from, array $changes, ?int $userId = null): int
    {
        // A new usual time may fall in another arrival window: later visits look for a team there.
        if (isset($changes['start_time'])) {
            $changes['window_key'] = $this->placer->windowFor(CarbonImmutable::parse('2000-01-03 '.$changes['start_time']))[0];
        }
        $series->update($changes);
        $series->refresh();

        $visits = $series->bookings()->holdingSlot()
            ->where('starts_at', '>=', $from->starts_at->startOfDay())
            ->where(fn ($query) => $query->where('edited_individually', false)->orWhere('id', $from->id))
            ->orderBy('starts_at')
            ->get();

        $flagged = 0;
        foreach ($visits as $visit) {
            // The first visit keeps its booking fee on top of the visit price.
            $visit->update([
                'price_estimate' => $series->price === null ? null : $series->price + $visit->booking_fee,
                'duration_minutes' => $series->duration_minutes,
            ]);
            $start = CarbonImmutable::parse($visit->starts_at->toDateString().' '.$series->start_time);
            try {
                $this->placer->moveTo($visit, $series->crew_id, $start, false, $userId);
            } catch (SlotConflict $conflict) {
                $this->placer->moveTo($visit, $series->crew_id, $start, true, $userId);
                $visit->update(['needs_attention' => true, 'attention_reason' => mb_substr($conflict->reasons[0], 0, 200)]);
                $flagged++;
            } catch (SlotTaken) {
                // The day was busy being booked: left where it was, for the owner to move.
                $visit->update(['needs_attention' => true, 'attention_reason' => 'Not moved with its regular clean (the day was busy): move it by hand.']);
                $flagged++;
            }
            // Changed with the series, not on its own.
            $visit->update(['edited_individually' => false]);
        }

        return $flagged;
    }

    private function visit(BookingSeries $series, CarbonImmutable $date, ?int $userId): void
    {
        $draft = new BookingDraft(
            customer: $series->customer,
            address: $series->address,
            service: $series->service,
            serviceTitle: $series->service_title,
            bedrooms: $series->bedrooms,
            bathrooms: $series->bathrooms,
            frequency: $series->frequency,
            quote: new BookingQuote($series->price, $series->duration_minutes, $series->extras ?? []),
            date: $date,
            windowKey: $series->window_key,
            status: BookingStatus::Confirmed,
            source: BookingSource::Series,
            seriesId: $series->id,
            userId: $userId,
        );
        $start = CarbonImmutable::parse($date->toDateString().' '.$series->start_time);
        $windowOffered = collect(Settings::bookings()['windows'])->contains('key', $series->window_key);
        $reason = null;

        // The usual team at the usual time.
        if ($series->crew_id !== null) {
            try {
                $this->placer->placeAt($draft, $series->crew_id, $start, false);

                return;
            } catch (SlotConflict $conflict) {
                $reason = $conflict->reasons[0];
            } catch (SlotTaken) {
                // The day's lock was busy: the next steps try again.
            }
        }

        // Another free team in the usual window.
        if ($windowOffered) {
            try {
                $booking = $this->placer->place($draft);
                if ($series->crew_id !== null) {
                    $booking->update(['needs_attention' => true, 'attention_reason' => 'Someone other than usual: the usual cleaner or team isn’t free.']);
                }

                return;
            } catch (SlotTaken) {
                // Nobody is free in the window either.
            }
        }

        // Kept at the usual time, for the owner to sort out.
        $booking = $this->placer->placeAt($draft, $series->crew_id, $start, true);
        $booking->update([
            'needs_attention' => true,
            'attention_reason' => mb_substr($reason ?? match (true) {
                $windowOffered => 'Nobody is free for this visit.',
                $series->window_key === 'custom' => 'Not assigned to anyone yet.',
                default => 'Its arrival window is no longer offered.',
            }, 0, 200),
        ]);
    }
}
