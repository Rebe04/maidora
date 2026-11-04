<?php

namespace Tests\Feature\Content;

use App\Content\HomePage;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeContentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_home_receives_the_published_content_and_seo(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('home')
            ->where('content.hero.title', 'House Cleaning in Adelaide,')
            ->where('content.ticker.visible', true)
            ->has('content.why.reasons', 5)
            ->where('seo.title', HomePage::SEO_DEFAULTS['title']));
    }

    public function test_published_changes_and_seo_reach_the_home(): void
    {
        $user = $this->editor();
        $page = Page::home();
        $content = HomePage::defaults();
        $content['ticker']['visible'] = false;
        $content['why']['title'] = 'Why Neighbours Choose Maidora';
        $page->saveDraft($content, $user);
        $page->publish($user);
        $page->update(['seo_title' => 'Maidora | Adelaide House Cleaning']);

        $this->get('/')
            ->assertSee('<title inertia>Maidora | Adelaide House Cleaning</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('content.ticker.visible', false)
                ->where('content.why.title', 'Why Neighbours Choose Maidora')
                ->where('seo.title', 'Maidora | Adelaide House Cleaning'));
    }

    public function test_service_pages_reuse_the_shared_home_blocks(): void
    {
        $this->get('/regular-house-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page
            ->where('blocks.scope.service_title', 'What Your Clean Can Include')
            ->has('blocks.steps.steps', 4)
            ->missing('blocks.hero'));
    }
}
