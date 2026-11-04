<?php

namespace Tests\Feature\Content;

use App\Content\HomePage;
use App\Content\PageRepository;
use App\Models\Page;
use App\Support\ContentCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PageModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_satisfy_the_publish_rules(): void
    {
        $validator = Validator::make(['content' => HomePage::defaults()], HomePage::rules());

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->all()));
    }

    public function test_every_default_field_has_a_rule(): void
    {
        $rules = HomePage::rules();

        foreach (HomePage::defaults() as $section => $fields) {
            foreach ($fields as $field => $value) {
                $this->assertArrayHasKey("content.{$section}.{$field}", $rules);

                if (is_array($value) && isset($value[0]) && is_array($value[0])) {
                    foreach (array_keys($value[0]) as $itemKey) {
                        $this->assertArrayHasKey("content.{$section}.{$field}.*.{$itemKey}", $rules);
                    }
                }
            }
        }
    }

    public function test_only_hideable_sections_have_a_visibility_flag(): void
    {
        foreach (HomePage::defaults() as $section => $fields) {
            $this->assertSame(in_array($section, HomePage::HIDEABLE, true), array_key_exists('visible', $fields), $section);
        }
    }

    public function test_hydrate_fills_gaps_keeps_lists_whole_and_drops_unknown_keys(): void
    {
        $content = HomePage::hydrate([
            'ticker' => ['items' => ['Only one']],
            'hero' => ['title' => null, 'visible' => false, 'rogue' => 'x'],
            'unknown' => ['a' => 'b'],
        ]);

        $this->assertSame(['Only one'], $content['ticker']['items']);
        $this->assertTrue($content['ticker']['visible']);
        $this->assertSame('', $content['hero']['title']);
        $this->assertArrayNotHasKey('visible', $content['hero']);
        $this->assertArrayNotHasKey('rogue', $content['hero']);
        $this->assertArrayNotHasKey('unknown', $content);
        $this->assertSame(HomePage::defaults()['why'], $content['why']);
    }

    public function test_hydrate_normalises_list_items_booleans_and_emptied_lists(): void
    {
        $content = HomePage::hydrate([
            'scope' => ['tasks' => ['loose string', null, ['task' => 'Ovens', 'extra' => 'x'], ['task' => ['nested'], 'area' => 3]], 'visible' => 'false'],
            'hero' => ['badges' => null, 'title' => ['not', 'a', 'string']],
        ]);

        $this->assertSame([
            ['task' => '', 'area' => '', 'room' => 'whole'],
            ['task' => '', 'area' => '', 'room' => 'whole'],
            ['task' => 'Ovens', 'area' => '', 'room' => 'kitchen'],
            ['task' => '', 'area' => '3', 'room' => 'whole'],
        ], $content['scope']['tasks']);
        $this->assertFalse($content['scope']['visible']);
        $this->assertSame([], $content['hero']['badges']);
        $this->assertSame('', $content['hero']['title']);
    }

    public function test_saving_a_draft_keeps_the_public_cache(): void
    {
        $page = Page::home();
        $this->assertSame('cached', ContentCache::remember('probe', fn () => 'cached'));

        $page->saveDraft(HomePage::defaults(), $this->editor());

        $this->assertSame('cached', ContentCache::remember('probe', fn () => 'fresh'));
    }

    public function test_draft_rules_allow_empty_fields_but_publish_rules_do_not(): void
    {
        $content = HomePage::defaults();
        $content['hero']['title'] = '';

        $this->assertTrue(Validator::make(['content' => $content], HomePage::rules(draft: true))->passes());
        $this->assertFalse(Validator::make(['content' => $content], HomePage::rules())->passes());
    }

    public function test_publishing_moves_the_draft_live_and_records_a_revision(): void
    {
        $user = $this->editor();
        $page = Page::home();
        $draft = HomePage::defaults();
        $draft['hero']['title'] = 'Fresh homes, lighter weeks,';

        $this->assertSame(HomePage::defaults()['hero']['title'], app(PageRepository::class)->home()['hero']['title']);

        $page->saveDraft($draft, $user);
        $this->assertSame(HomePage::defaults()['hero']['title'], app(PageRepository::class)->home()['hero']['title']);
        $this->assertSame('Fresh homes, lighter weeks,', app(PageRepository::class)->homeDraft()['hero']['title']);

        $page->publish($user);

        $page->refresh();
        $this->assertNull($page->draft_content);
        $this->assertNotNull($page->published_at);
        $this->assertSame('Fresh homes, lighter weeks,', app(PageRepository::class)->home()['hero']['title']);
        $this->assertSame(1, $page->revisions()->count());
        $this->assertSame($user->id, $page->revisions()->first()->user_id);
    }

    public function test_publishing_without_a_draft_does_nothing(): void
    {
        $page = Page::home();

        $page->publish($this->editor());

        $this->assertSame(0, $page->revisions()->count());
    }

    public function test_restoring_a_revision_loads_it_into_the_draft(): void
    {
        $user = $this->editor();
        $page = Page::home();
        $old = HomePage::defaults();
        $old['hero']['tagline'] = 'Old tagline';
        $page->saveDraft($old, $user);
        $page->publish($user);
        $revision = $page->revisions()->first();

        $new = HomePage::defaults();
        $new['hero']['tagline'] = 'New tagline';
        $page->saveDraft($new, $user);
        $page->publish($user);

        $page->restore($revision, $user);

        $this->assertSame('Old tagline', $page->fresh()->draft_content['hero']['tagline']);
        $this->assertSame('New tagline', app(PageRepository::class)->home()['hero']['tagline']);
    }

    public function test_only_the_latest_revisions_are_kept(): void
    {
        $user = $this->editor();
        $page = Page::home();

        foreach (range(1, Page::MAX_REVISIONS + 3) as $i) {
            $content = HomePage::defaults();
            $content['hero']['tagline'] = "Tagline {$i}";
            $page->saveDraft($content, $user);
            $page->publish($user);
        }

        $this->assertSame(Page::MAX_REVISIONS, $page->revisions()->count());
        $this->assertSame('Tagline '.(Page::MAX_REVISIONS + 3), $page->revisions()->latest('id')->first()->content['hero']['tagline']);
    }

    public function test_shared_blocks_are_the_published_home_sections(): void
    {
        $blocks = app(PageRepository::class)->sharedBlocks();

        $this->assertSame(PageRepository::SHARED_BLOCKS, array_keys($blocks));
        $this->assertSame(HomePage::defaults()['steps'], $blocks['steps']);
    }
}
