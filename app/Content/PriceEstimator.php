<?php

namespace App\Content;

use App\Models\Service;

/**
 * The one place a price is worked out (Fase 7H). Services are priced per
 * cleaner-hour with a minimum: the minimum costs `price_from` (or minimum ×
 * rate when that's empty) and every minute beyond it is charged at the rate.
 * Recurring visits (weekly, fortnightly) get the owner's discount. Results are
 * exact cents. The booking fee isn't part of it: BookingQuote adds it to each
 * new booking. The Prices page's estimator only looks results up in `table()`;
 * it has no formula of its own.
 */
final class PriceEstimator
{
    /** The quote form's options. Rooms don't change the price: they suggest how many hours to book (BookingQuote). */
    public const BEDROOMS = ['1', '2', '3', '4', '5+'];

    public const BATHROOMS = ['1', '2', '3', '4+'];

    public const RECURRING = ['weekly', 'fortnightly'];

    public const ONCE = 'once';

    /** Time is booked in half hours… */
    public const STEP_MINUTES = 30;

    /** …up to this long a clean. */
    public const MAX_MINUTES = 600;

    /** A service has prices once it has an hourly rate. */
    public static function priced(Service $service): bool
    {
        return $service->hourly_rate !== null;
    }

    /** The least that can be booked: the service's minimum in whole steps, or one step when it has none. */
    public static function minimum(Service $service): int
    {
        $steps = (int) ceil(($service->min_minutes ?? 0) / self::STEP_MINUTES);

        return min(self::MAX_MINUTES, max(1, $steps) * self::STEP_MINUTES);
    }

    /** Cents for the minimum ("From $X" before any discount), or null without a rate. */
    public static function minimumPrice(Service $service): ?int
    {
        if (! self::priced($service)) {
            return null;
        }

        return $service->price_from ?? (int) round(self::minimum($service) * $service->hourly_rate / 60);
    }

    /**
     * Cents for this much cleaning (never less than the minimum), without the
     * booking fee; null when the service has no rate.
     *
     * @param  array{weekly_discount: int, fortnightly_discount: int}  $discounts  Percent off recurring visits.
     */
    public static function price(Service $service, int $minutes, string $frequency, array $discounts): ?int
    {
        $base = self::minimumPrice($service);
        if ($base === null) {
            return null;
        }

        $cents = $base + max(0, $minutes - self::minimum($service)) * $service->hourly_rate / 60;

        if ($service->asks_frequency && in_array($frequency, self::RECURRING, true)) {
            $percent = max(0, min(50, (int) ($discounts["{$frequency}_discount"] ?? 0)));
            $cents = $cents * (100 - $percent) / 100;
        }

        return (int) round($cents);
    }

    /**
     * The times that can be booked, in minutes: the minimum, then every half hour up to the longest clean
     * (the hours choices of the Prices estimator and the booking wizard).
     *
     * @return list<int>
     */
    public static function options(Service $service): array
    {
        return range(self::minimum($service), self::MAX_MINUTES, self::STEP_MINUTES);
    }

    /**
     * Prices to look up instead of working them out, keyed `minutes|frequency`
     * (`180|weekly`, `150|once`), in cents without the booking fee: from the
     * minimum to $longest, every $step minutes. Services that don't ask how
     * often only have `once`. Empty when the service has no rate.
     *
     * @param  array{weekly_discount: int, fortnightly_discount: int}  $discounts
     * @param  list<string>  $frequencies  Offered when the service asks how often.
     * @return array<string, int>
     */
    public static function table(Service $service, array $discounts, array $frequencies, int $step = self::STEP_MINUTES, int $longest = self::MAX_MINUTES): array
    {
        if (! self::priced($service)) {
            return [];
        }

        $frequencies = $service->asks_frequency ? $frequencies : [self::ONCE];
        $table = [];

        foreach (range(self::minimum($service), max(self::minimum($service), $longest), $step) as $minutes) {
            foreach ($frequencies as $frequency) {
                $table["{$minutes}|{$frequency}"] = (int) self::price($service, $minutes, $frequency, $discounts);
            }
        }

        return $table;
    }

    /**
     * How the service is charged, in words: "$40 per hour · 2-hour minimum · $25 booking fee on
     * your first visit", or "$260 for the first 3 hours, then $60 per hour". Null without a rate.
     */
    public static function rateCard(Service $service): ?string
    {
        if (! self::priced($service)) {
            return null;
        }

        $minimum = self::minimum($service);
        $rate = self::money($service->hourly_rate).' per hour';
        $parts = match (true) {
            // A price of its own for the minimum: it's worth saying what it covers.
            self::minimumPrice($service) !== (int) round($minimum * $service->hourly_rate / 60) => [
                self::money(self::minimumPrice($service)).' for the first '.self::hours($minimum).', then '.$rate,
            ],
            $service->min_minutes === null => [$rate],
            default => [$rate, ($minimum < 60 ? "{$minimum}-minute" : ($minimum / 60).'-hour').' minimum'],
        };
        if ($service->booking_fee > 0) {
            // Regular cleans pay it once; a one-off clean is its own first visit.
            $parts[] = self::money($service->booking_fee).' booking fee'.($service->asks_frequency ? ' on your first visit' : '');
        }

        return implode(' · ', $parts);
    }

    /** `5+` counts as 5 and `4+` as 4: the least it can be. */
    public static function rooms(string $option): int
    {
        return max(1, (int) rtrim($option, '+'));
    }

    /** "$40", or "$40.50" when there are cents. */
    private static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /** "hour", "3 hours", "2.5 hours", "30 minutes". */
    private static function hours(int $minutes): string
    {
        return match (true) {
            $minutes === 60 => 'hour',
            $minutes < 60 => "{$minutes} minutes",
            default => ($minutes / 60).' hours',
        };
    }
}
