<?php

namespace Tests\Feature\Content;

use App\Content\HomePage;
use App\Content\PageSchema;
use App\Content\PageSchemas;
use App\Content\PublicPages;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\TestCase;

/** A minimal page, to prove the hydration engine works for any schema. */
class FixturePage extends PageSchema
{
    public const KEY = 'fixture';

    public static function defaults(): array
    {
        return [
            'intro' => ['visible' => true, 'title' => 'Hello', 'image' => null, 'points' => ['One'], 'cards' => [['label' => 'A', 'image' => null]]],
        ];
    }

    public static function rules(bool $draft = false): array
    {
        return [];
    }
}

class PageSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_hydrate_works_for_any_schema(): void
    {
        $content = FixturePage::hydrate([
            'intro' => [
                'visible' => '0',
                'title' => 42,
                'image' => '7',
                'points' => ['First', ['nested'], 'Third'],
                'cards' => [['label' => 'B', 'image' => 'x', 'extra' => 'dropped']],
                'unknown' => 'dropped',
            ],
            'stray' => ['x' => 1],
        ]);

        $this->assertSame([
            'intro' => [
                'visible' => false,
                'title' => '42',
                'image' => 7,
                'points' => ['First', '', 'Third'],
                'cards' => [['label' => 'B', 'image' => null]],
            ],
        ], $content);
        $this->assertSame(FixturePage::defaults(), FixturePage::hydrate(null));
    }

    public function test_registry_resolves_known_keys_and_rejects_others(): void
    {
        $this->assertContains(HomePage::KEY, PageSchemas::keys());
        $this->assertSame(HomePage::class, PageSchemas::for('home'));

        $this->expectException(InvalidArgumentException::class);
        PageSchemas::for('nope');
    }

    /** Registering a page without its public component would break the editor's preview. */
    public function test_every_registered_page_has_a_public_page(): void
    {
        $public = app(PublicPages::class);

        foreach (PageSchemas::keys() as $key) {
            // component() throws for a key without a public page.
            $this->assertNotSame('', $public->component($key), $key);
        }
    }

    public function test_for_key_creates_the_page_with_its_defaults_once(): void
    {
        $page = Page::forKey('home');

        $this->assertSame('Home', $page->title);
        $this->assertSame(HomePage::defaults(), $page->content);
        $this->assertSame(HomePage::class, $page->schema());
        $this->assertTrue(Page::forKey('home')->is($page));
    }

    public function test_pages_index_lists_every_registered_page(): void
    {
        $editor = User::factory()->create();

        $this->actingAs($editor)->get('/admin/pages')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/index')
            ->has('pages', count(PageSchemas::keys()))
            ->where('pages.0.key', 'home')
            ->where('pages.0.path', '/'));
    }

    public function test_an_unknown_page_key_is_not_found(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/pages/nope')->assertNotFound();
    }
}
