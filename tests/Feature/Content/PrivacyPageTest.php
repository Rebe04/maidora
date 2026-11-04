<?php

namespace Tests\Feature\Content;

use App\Content\PrivacyPage;
use App\Models\Page;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_privacy_policy_renders_with_its_formatted_text_and_last_update(): void
    {
        $this->get('/privacy-policy')
            ->assertOk()
            ->assertSee('<title inertia>Privacy Policy | Maidora Cleaning Services</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('privacy')
                ->where('content.hero.title', 'Privacy Policy')
                ->where('content.body.text.type', 'doc')
                ->where('content.body.text.content.0.type', 'heading')
                ->where('updatedAt', Page::forKey('privacy')->published_at->toIso8601String())
                ->has('services')
                ->has('contact'));
    }

    public function test_the_editor_opens_the_privacy_page(): void
    {
        $this->actingAs($this->editor())->get('/admin/pages/privacy')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'privacy')
            ->where('path', '/privacy-policy')
            ->where('pending', PrivacyPage::PENDING)
            ->where('previewUrl', route('admin.pages.preview', 'privacy')));

        $this->actingAs($this->editor())->get('/admin/pages/privacy/preview')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('privacy')->where('preview', true));
    }

    public function test_publishing_needs_policy_text_and_the_draft_is_sanitised(): void
    {
        $editor = $this->editor();
        $content = PrivacyPage::defaults();

        $content['body']['text'] = RichText::empty();
        $this->actingAs($editor)->post('/admin/pages/privacy/publish', ['content' => $content])
            ->assertSessionHasErrors('content.body.text');

        $content['body']['text'] = ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kept', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]]]],
            ['type' => 'iframe', 'attrs' => ['src' => 'https://evil.example']],
        ]];
        $this->actingAs($editor)->put('/admin/pages/privacy/draft', ['content' => $content])->assertSessionHasNoErrors();

        $this->assertSame(RichText::fromBlocks([['p' => 'Kept']]), Page::forKey('privacy')->draft_content['body']['text']);
    }

    public function test_spaces_between_formatted_words_survive_saving(): void
    {
        $content = PrivacyPage::defaults();
        $content['body']['text'] = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Bold ', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => 'then plain'],
        ]]]];
        $content['hero']['title'] = '  Privacy Policy  ';

        $this->actingAs($this->editor())->put('/admin/pages/privacy/draft', ['content' => $content])->assertSessionHasNoErrors();

        $draft = Page::forKey('privacy')->draft_content;
        $this->assertSame('Bold ', $draft['body']['text']['content'][0]['content'][0]['text']);
        $this->assertSame('Privacy Policy', $draft['hero']['title']);
    }
}
