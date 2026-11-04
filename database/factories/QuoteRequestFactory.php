<?php

namespace Database\Factories;

use App\Models\QuoteRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuoteRequest>
 */
class QuoteRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'service' => QuoteRequest::UNSURE,
            'suburb' => fake()->randomElement(['Norwood', 'Glenelg', 'Prospect', 'Unley', 'Henley Beach']),
            'bedrooms' => fake()->randomElement(['1', '2', '3', '4', '5+']),
            'bathrooms' => fake()->randomElement(['1', '2', '3']),
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->optional()->numerify('04## ### ###'),
            'priorities' => fake()->optional()->sentence(),
        ];
    }
}
