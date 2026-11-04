<?php

namespace App\Bookings;

use App\Content\PriceEstimator;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Support\Settings;
use Closure;

/**
 * The one place a booking's price and length are worked out. The customer
 * books a number of cleaner-hours (suggested from the rooms); the chosen
 * extras add their time, and all of it is charged at the service's rate (see
 * PriceEstimator), plus the service's booking fee. The price is fixed when
 * booking and null when the service has no rate. The planned length is the
 * billed time: one cleaner, rounded up to 15 minutes.
 */
final readonly class BookingQuote
{
    /** Durations are planned in steps of this many minutes. */
    public const STEP_MINUTES = 15;

    /**
     * @param  ?int  $price  Cents, booking fee included.
     * @param  int  $minutes  Billed and planned.
     * @param  list<array{id: int, name: string, minutes: int}>  $extras  As chosen, copied onto the booking.
     * @param  int  $fee  Cents of the price that are the booking fee: a new booking's, never a planned visit's.
     */
    public function __construct(
        public ?int $price,
        public int $minutes,
        public array $extras,
        public int $fee = 0,
    ) {}

    /**
     * @param  list<int>  $extraIds  Unknown or hidden extras are ignored.
     * @param  ?int  $minutes  The time booked (extras aside); null books the suggested time.
     */
    public static function for(Service $service, string $bedrooms, string $bathrooms, string $frequency, array $extraIds = [], ?int $minutes = null): self
    {
        $extras = PriceExtra::query()->published()->ordered()->whereIn('id', $extraIds)->get()
            ->map(fn (PriceExtra $extra) => ['id' => $extra->id, 'name' => $extra->name, 'minutes' => $extra->duration_minutes])
            ->values()
            ->all();

        $billed = self::roundMinutes(($minutes ?? self::suggestedMinutes($service, $bedrooms, $bathrooms)) + array_sum(array_column($extras, 'minutes')));
        $price = PriceEstimator::price($service, $billed, $frequency, Settings::prices());
        $fee = $price === null ? 0 : $service->booking_fee;

        return new self($price === null ? null : $price + $fee, $billed, $extras, $fee);
    }

    /**
     * The hours a home like this usually needs: the service's times for the rooms, in whole half
     * hours, never less than the minimum. Just the minimum while the service has no times.
     */
    public static function suggestedMinutes(Service $service, string $bedrooms, string $bathrooms): int
    {
        $minimum = PriceEstimator::minimum($service);
        if ($service->duration_base === null) {
            return $minimum;
        }

        $minutes = $service->duration_base
            + (PriceEstimator::rooms($bedrooms) - 1) * ($service->duration_per_bedroom ?? 0)
            + (PriceEstimator::rooms($bathrooms) - 1) * ($service->duration_per_bathroom ?? 0);
        $steps = (int) ceil($minutes / PriceEstimator::STEP_MINUTES);

        return min(PriceEstimator::MAX_MINUTES, max($minimum, $steps * PriceEstimator::STEP_MINUTES));
    }

    /**
     * Validation for the time booked: whole half hours, from the service's minimum to the longest clean.
     *
     * @return list<mixed>
     */
    public static function minutesRules(mixed $serviceId): array
    {
        return [
            'nullable', 'integer', 'multiple_of:'.PriceEstimator::STEP_MINUTES, 'max:'.PriceEstimator::MAX_MINUTES,
            function (string $attribute, mixed $value, Closure $fail) use ($serviceId) {
                $service = is_numeric($serviceId) ? Service::query()->find($serviceId) : null;
                if ($service !== null && (int) $value < PriceEstimator::minimum($service)) {
                    $fail('Book at least '.(PriceEstimator::minimum($service) / 60).' hours for this clean.');
                }
            },
        ];
    }

    /** Up to the next step, and never less than one step. */
    public static function roundMinutes(int $minutes): int
    {
        return max(self::STEP_MINUTES, (int) ceil($minutes / self::STEP_MINUTES) * self::STEP_MINUTES);
    }
}
