<?php

namespace Tests\Feature\Admin;

use App\Content\HomePage;
use App\Models\Asset;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageEditorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    private function content(array $hero = []): array
    {
        $content = HomePage::defaults();
        $content['hero'] = array_merge($content['hero'], $hero);

        return $content;
    }

    public function test_editor_opens_with_content_revisions_and_preview_url(): void
    {
        $this->actingAs($this->editor())->get('/admin/pages/home')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'home')
            ->where('page.content.hero.title', 'House Cleaning in Adelaide,')
            ->where('page.hasDraft', false)
            ->where('hideable', HomePage::HIDEABLE)
            ->where('previewUrl', route('admin.pages.preview', 'home'))
            ->has('revisions', 0));
    }

    public function test_a_draft_stays_private_until_published(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->put('/admin/pages/home/draft', ['content' => $this->content(['title' => 'Draft title,'])])
            ->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('content.hero.title', 'House Cleaning in Adelaide,'));
        $this->actingAs($editor)->get('/admin/pages/home/preview')
            ->assertSee('noindex', false)
            ->assertInertia(fn (Assert $page) => $page->component('home')->where('preview', true)->where('content.hero.title', 'Draft title,'));
        $this->actingAs($editor)->get('/admin/pages/home')->assertInertia(fn (Assert $page) => $page->where('page.hasDraft', true));
    }

    public function test_drafts_may_be_incomplete_but_publishing_may_not(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->put('/admin/pages/home/draft', ['content' => $this->content(['title' => ''])])->assertSessionHasNoErrors();
        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $this->content(['title' => ''])])
            ->assertSessionHasErrors('content.hero.title');

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('content.hero.title', 'House Cleaning in Adelaide,'));
    }

    public function test_publishing_updates_the_site_and_records_a_revision(): void
    {
        $content = $this->content(['title' => 'Fresh homes,']);
        $content['ticker']['visible'] = false;

        $this->actingAs($this->editor())->post('/admin/pages/home/publish', ['content' => $content])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('content.hero.title', 'Fresh homes,')
            ->where('content.ticker.visible', false));
        $this->assertSame(1, Page::home()->revisions()->count());
        $this->assertNull(Page::home()->draft_content);
    }

    public function test_a_revision_can_be_restored_into_the_draft(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $this->content(['tagline' => 'First'])]);
        $first = Page::home()->revisions()->first();
        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $this->content(['tagline' => 'Second'])]);

        $this->actingAs($editor)->post("/admin/pages/home/revisions/{$first->id}/restore")->assertSessionHas('success');

        $this->assertSame('First', Page::home()->draft_content['hero']['tagline']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('content.hero.tagline', 'Second'));
    }

    public function test_republishing_identical_content_adds_no_revision(): void
    {
        $editor = $this->editor();
        $content = $this->content(['tagline' => 'Same again']);

        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $content]);
        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $content]);

        $this->assertSame(1, Page::home()->revisions()->count());
    }

    public function test_revisions_of_other_pages_cannot_be_restored(): void
    {
        $other = Page::forKey('about');
        $revision = $other->revisions()->create(['content' => ['hero' => ['title' => 'Elsewhere']]]);

        $this->actingAs($this->editor())->post("/admin/pages/home/revisions/{$revision->id}/restore")->assertNotFound();
    }

    public function test_publishing_refreshes_the_cached_home(): void
    {
        $this->get('/'); // warm the cache

        $this->actingAs($this->editor())->post('/admin/pages/home/publish', ['content' => $this->content(['tagline' => 'Brand new tagline'])]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('content.hero.tagline', 'Brand new tagline'));
    }

    public function test_a_draft_can_be_discarded(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->put('/admin/pages/home/draft', ['content' => $this->content(['title' => 'Nope,'])]);

        $this->actingAs($editor)->delete('/admin/pages/home/draft')->assertSessionHas('success');

        $this->assertNull(Page::home()->draft_content);
    }

    public function test_seo_changes_apply_immediately(): void
    {
        $asset = Asset::create(['width' => 1600, 'height' => 1000, 'alt' => 'Bright lounge room']);

        $this->actingAs($this->editor())->put('/admin/pages/home/seo', [
            'seo_title' => 'Maidora | House Cleaning Adelaide', 'meta_description' => 'Tailored home cleaning across Adelaide.', 'og_image_id' => $asset->id,
        ])->assertSessionHasNoErrors();

        $this->get('/')
            ->assertSee('<title inertia>Maidora | House Cleaning Adelaide</title>', false)
            ->assertInertia(fn (Assert $page) => $page->where('seo.image.alt', 'Bright lounge room'));
    }

    public function test_the_preview_and_editor_are_staff_only(): void
    {
        $this->get('/admin/pages/home/preview')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => null]))->get('/admin/pages/home')->assertForbidden();
    }
}
