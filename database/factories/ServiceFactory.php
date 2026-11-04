<?php

namespace Database\Factories;

use App\Enums\ServiceIcon;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true));

        return [
            'slug' => fake()->unique()->slug(3),
            'title' => "{$name} Cleaning",
            'short_title' => mb_substr("{$name} cleaning", 0, 40),
            'heading' => "{$name} Cleaning in Adelaide",
            'tag' => fake()->words(3, true),
            'summary' => fake()->paragraph(),
            'cta' => "Explore {$name} Cleaning",
            'highlights' => [fake()->sentence(4), fake()->sentence(4), fake()->sentence(4)],
            'icon' => ServiceIcon::Sparkles,
            'sort_order' => 0,
            'is_published' => true,
        ];
    }
}
