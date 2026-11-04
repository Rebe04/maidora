<?php

namespace Database\Factories;

use App\Enums\Region;
use App\Models\ServiceArea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceArea>
 */
class ServiceAreaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'suburb' => fake()->unique()->city(),
            'postcode' => fake()->numerify('5###'),
            'region' => Region::East,
            'is_serviced' => true,
        ];
    }
}
