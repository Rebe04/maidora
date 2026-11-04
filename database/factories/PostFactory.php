<?php

namespace Database\Factories;

use App\Models\Post;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    public function definition(): array
    {
        $title = rtrim(fake()->unique()->sentence(5), '.');

        return [
            'slug' => Str::slug($title),
            'title' => $title,
            'excerpt' => fake()->sentence(16),
            'body' => RichText::fromBlocks([
                ['p' => fake()->paragraph()],
                ['h2' => 'Why it matters'],
                ['p' => fake()->paragraph()],
                ['h2' => 'How we do it'],
                ['ul' => [fake()->sentence(), fake()->sentence()]],
            ]),
            'status' => Post::PUBLISHED,
            'published_at' => now()->subDay(),
            'is_featured' => false,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => Post::DRAFT, 'published_at' => null]);
    }

    public function scheduled(): static
    {
        return $this->state(['status' => Post::PUBLISHED, 'published_at' => now()->addWeek()]);
    }
}
