<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\Booking;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        $start = CarbonImmutable::tomorrow()->setTime(9, 0);

        return [
            'customer_id' => Customer::factory(),
            // An address of the same customer.
            'address_id' => fn (array $attributes) => Address::factory()->create(['customer_id' => $attributes['customer_id']])->id,
            'service_title' => 'Regular Domestic Cleaning',
            'bedrooms' => '3',
            'bathrooms' => '2',
            'frequency' => 'once',
            'window_key' => 'morning',
            'window_label' => '8–10 am',
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(180),
            'status' => 'pending',
            'duration_minutes' => 180,
            'source' => 'online',
        ];
    }

    /** Planned at this time, for this long. */
    public function at(CarbonImmutable $start, int $minutes = 180): static
    {
        return $this->state(fn () => ['starts_at' => $start, 'ends_at' => $start->addMinutes($minutes), 'duration_minutes' => $minutes]);
    }
}
