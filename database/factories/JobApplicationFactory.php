<?php

namespace Database\Factories;

use App\Models\JobApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobApplication>
 */
class JobApplicationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('04## ### ###'),
            'suburb' => fake()->randomElement(['Norwood', 'Glenelg', 'Prospect', 'Unley', 'Henley Beach']),
            'availability' => ['mon' => ['am'], 'wed' => ['am', 'pm']],
            'experience' => fake()->optional()->paragraph(),
            'right_to_work' => true,
            'has_licence' => fake()->boolean(),
            'has_car' => fake()->boolean(),
            'police_check' => fake()->randomElement(array_keys(JobApplication::POLICE_CHECK)),
        ];
    }
}
