<?php

namespace Tests\Feature\Content;

use App\Content\AboutPage;
use App\Models\Asset;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AboutPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_about_page_renders_with_its_images_and_the_shared_call_to_action(): void
    {
        Storage::fake('public');
        $asset = Asset::create(['title' => 'Team', 'alt' => 'The Maidora team', 'focal_x' => 50, 'focal_y' => 50, 'width' => 800, 'height' => 1000]);
        $asset->addMedia(UploadedFile::fake()->image('team.jpg', 800, 1000))->toMediaCollection('file');
        $page = Page::forKey('about');
        $content = $page->content;
        $content['story']['image'] = $asset->id;
        $content['gallery']['photos'][0]['image'] = $asset->id;
        $page->update(['content' => $content]);

        $this->get('/about')
            ->assertOk()
            ->assertSee('<title inertia>About Maidora | House Cleaning in Adelaide</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('about')
                ->where('content.story.image', $asset->id)
                ->where("images.{$asset->id}.alt", 'The Maidora team')
                ->has('content.values.items', 4)
                ->has('blocks.final_cta'));
    }

    public function test_a_value_icon_outside_the_set_falls_back_to_the_sparkle(): void
    {
        $content = AboutPage::hydrate(['values' => ['items' => [['icon' => 'rocket', 'title' => 'Fast', 'body' => 'Quick.'], ['icon' => 'heart', 'title' => 'Care', 'body' => 'Kind.']]]]);

        $this->assertSame(['sparkles', 'heart'], array_column($content['values']['items'], 'icon'));
    }

    public function test_publishing_rejects_an_unknown_icon_and_the_editor_opens(): void
    {
        $editor = $this->editor();
        $content = AboutPage::defaults();
        $content['values']['items'][0]['icon'] = 'rocket';

        $this->actingAs($editor)->post('/admin/pages/about/publish', ['content' => $content])->assertSessionHasErrors('content.values.items.0.icon');

        $this->actingAs($editor)->get('/admin/pages/about')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'about')
            ->has('pending', 1));
    }
}
