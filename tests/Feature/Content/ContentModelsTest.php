<?php

namespace Tests\Feature\Content;

use App\Enums\ServiceIcon;
use App\Models\Faq;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Support\ContentCache;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_loads_the_current_site_content(): void
    {
        $this->seed(ContentSeeder::class);

        $this->assertSame([
            'regular-house-cleaning-adelaide',
            'once-off-cleaning-adelaide',
            'move-in-move-out-cleaning-adelaide',
            'event-cleaning-adelaide',
        ], Service::ordered()->pluck('slug')->all());

        $regular = Service::firstWhere('slug', 'regular-house-cleaning-adelaide');
        $this->assertTrue($regular->is_published);
        $this->assertSame(ServiceIcon::Repeat, $regular->icon);
        $this->assertSame('Regular cleaning', $regular->short_title);
        $this->assertSame('Regular House Cleaning Adelaide | Maidora Cleaning Services', $regular->seo_title);
        $this->assertSame([
            'Can I book weekly or fortnightly cleaning?',
            'What is included in a regular house clean?',
            'Do I need to be home during the cleaning?',
        ], $regular->faqs->pluck('question')->all());

        $this->assertSame(9, Faq::published()->where('show_on_home', true)->count());
        $this->assertSame('How much does house cleaning cost in Adelaide?', Faq::ordered()->first()->question);
        $this->assertGreaterThan(0, ServiceArea::count());
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(ContentSeeder::class);
        $this->seed(ContentSeeder::class);

        $this->assertSame(4, Service::count());
        $this->assertSame(9, Faq::count());
        $this->assertSame(3, Service::firstWhere('slug', 'event-cleaning-adelaide')->faqs()->count());
    }

    public function test_re_running_the_seeder_does_not_restore_deleted_content(): void
    {
        $this->seed(ContentSeeder::class);
        Service::firstWhere('slug', 'event-cleaning-adelaide')->delete();
        Faq::firstWhere('question', 'Can Maidora clean before or after an event?')->delete();

        $this->seed(ContentSeeder::class);

        $this->assertSame(3, Service::count());
        $this->assertSame(8, Faq::count());
    }

    public function test_public_array_falls_back_to_generated_seo_fields(): void
    {
        $service = Service::factory()->create([
            'heading' => 'Window Cleaning in Adelaide',
            'summary' => str_repeat('Sparkling windows. ', 20),
            'seo_title' => null,
            'meta_description' => null,
        ]);

        $public = $service->toPublicArray();

        $this->assertSame('Window Cleaning in Adelaide | Maidora Cleaning Services', $public['seoTitle']);
        $this->assertLessThanOrEqual(158, mb_strlen($public['metaDescription']));
        $this->assertSame('/'.$service->slug, $public['path']);
    }

    public function test_public_array_only_includes_published_faqs_in_pivot_order(): void
    {
        $service = Service::factory()->create();
        $first = Faq::factory()->create(['question' => 'First?']);
        $hidden = Faq::factory()->create(['question' => 'Hidden?', 'is_published' => false]);
        $second = Faq::factory()->create(['question' => 'Second?']);
        $service->faqs()->attach([$second->id => ['sort_order' => 2], $hidden->id => ['sort_order' => 1], $first->id => ['sort_order' => 0]]);

        $this->assertSame(['First?', 'Second?'], array_column($service->fresh()->toPublicArray()['faqs'], 'question'));
    }

    public function test_changing_a_slug_records_redirects_without_chains_or_loops(): void
    {
        $service = Service::factory()->create(['slug' => 'a']);

        $service->update(['slug' => 'b']);
        $service->update(['slug' => 'c']);

        $this->assertDatabaseHas('redirects', ['from_path' => '/a', 'to_path' => '/c']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/b', 'to_path' => '/c']);

        $service->update(['slug' => 'a']);

        $this->assertDatabaseMissing('redirects', ['from_path' => '/a']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/b', 'to_path' => '/a']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/c', 'to_path' => '/a']);
    }

    public function test_saving_content_flushes_the_content_cache(): void
    {
        $this->assertSame('old', ContentCache::remember('probe', fn () => 'old'));

        Faq::factory()->create();

        $this->assertSame('new', ContentCache::remember('probe', fn () => 'new'));
    }
}
