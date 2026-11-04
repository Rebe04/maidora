<?php

namespace Tests\Feature\Content;

use App\Content\ServicesPage;
use App\Models\Service;
use App\Support\ContentCache;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServicesPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_services_index_lists_published_services_in_order_with_the_shared_blocks(): void
    {
        $published = Service::published()->ordered()->pluck('slug')->all();
        Service::factory()->create(['slug' => 'secret-draft', 'is_published' => false]);

        $this->get('/services')
            ->assertOk()
            ->assertSee('<title inertia>Cleaning Services Adelaide | Maidora Cleaning Services</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('services')
                ->where('content.hero.title', 'Home Cleaning Services')
                ->where('services', fn ($services) => collect($services)->pluck('slug')->all() === $published)
                ->where('fromPrices', [])
                ->has('blocks.quote')
                ->has('blocks.final_cta')
                ->has('blockImages'));
    }

    public function test_from_prices_appear_only_when_prices_are_public(): void
    {
        // The seeded regular clean: $40 an hour, 2-hour minimum.
        $service = Service::published()->ordered()->first();

        $this->get('/services')->assertInertia(fn (Assert $page) => $page->where('fromPrices', []));

        Settings::set(['prices.public' => true]);
        ContentCache::flush();

        $this->get('/services')->assertInertia(fn (Assert $page) => $page->where("fromPrices.{$service->slug}", 8000));
    }

    public function test_the_editor_opens_the_services_page_and_previews_the_draft(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->get('/admin/pages/services')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'services')
            ->where('path', '/services'));

        $content = ServicesPage::defaults();
        $content['hero']['title'] = 'Draft headline';
        $this->actingAs($editor)->put('/admin/pages/services/draft', ['content' => $content])->assertSessionHasNoErrors();

        $this->actingAs($editor)->get('/admin/pages/services/preview')
            ->assertInertia(fn (Assert $page) => $page->component('services')->where('content.hero.title', 'Draft headline')->where('preview', true));
        $this->get('/services')->assertInertia(fn (Assert $page) => $page->where('content.hero.title', 'Home Cleaning Services'));
    }
}
