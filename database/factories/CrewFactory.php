<?php

namespace Database\Factories;

use App\Models\Crew;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Crew>
 */
class CrewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Team '.fake()->unique()->firstName(),
            'color' => fake()->randomElement(Crew::COLORS),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * Working hours on the given ISO weekdays (Monday to Friday by default).
     *
     * @param  list<int>  $weekdays
     */
    public function working(string $from = '08:00', string $to = '16:00', array $weekdays = [1, 2, 3, 4, 5]): static
    {
        return $this->afterCreating(function (Crew $crew) use ($from, $to, $weekdays) {
            foreach ($weekdays as $weekday) {
                $crew->hours()->create(['weekday' => $weekday, 'starts_at' => "{$from}:00", 'ends_at' => "{$to}:00"]);
            }
        });
    }
}
