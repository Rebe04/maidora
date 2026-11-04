<?php

namespace Tests\Feature\Blog;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Post;
use App\Models\Redirect;
use App\Rules\RichTextDocument;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PostModelTest extends TestCase
{
    use RefreshDatabase;

    private function asset(): Asset
    {
        return Asset::create(['title' => 'Kitchen', 'alt' => 'A clean kitchen', 'focal_x' => 50, 'focal_y' => 50, 'width' => 1200, 'height' => 800]);
    }

    public function test_live_posts_exclude_drafts_and_scheduled_ones(): void
    {
        $live = Post::factory()->create();
        $draft = Post::factory()->draft()->create();
        $scheduled = Post::factory()->scheduled()->create();

        $this->assertSame([$live->id], Post::live()->pluck('id')->all());
        $this->assertSame(['published', 'draft', 'scheduled'], [$live->state(), $draft->state(), $scheduled->state()]);

        $this->travel(8)->days();
        $this->assertEqualsCanonicalizing([$live->id, $scheduled->id], Post::live()->pluck('id')->all());
    }

    public function test_changing_a_slug_redirects_the_old_url(): void
    {
        $post = Post::factory()->create(['slug' => 'old-name']);
        $category = Category::factory()->create(['slug' => 'tips']);

        $post->update(['slug' => 'new-name']);
        $category->update(['slug' => 'cleaning-tips']);

        $this->assertDatabaseHas('redirects', ['from_path' => '/blog/old-name', 'to_path' => '/blog/new-name', 'status_code' => 301]);
        $this->assertSame('/blog/category/cleaning-tips', Redirect::firstWhere('from_path', '/blog/category/tips')->to_path);
    }

    public function test_redirects_flatten_and_never_shadow_a_live_post(): void
    {
        $post = Post::factory()->create(['slug' => 'a']);
        $post->update(['slug' => 'b']);
        $post->update(['slug' => 'c']);

        // One hop from every old address.
        $this->assertSame('/blog/c', Redirect::firstWhere('from_path', '/blog/a')->to_path);
        $this->assertSame('/blog/c', Redirect::firstWhere('from_path', '/blog/b')->to_path);

        // A new post taking an old address replaces its redirect.
        Post::factory()->create(['slug' => 'a']);
        $this->assertNull(Redirect::firstWhere('from_path', '/blog/a'));

        // Deleting the target leaves no redirect pointing at a 404.
        $post->delete();
        $this->assertSame(0, Redirect::where('to_path', '/blog/c')->count());
    }

    public function test_reading_time_counts_words_in_any_script(): void
    {
        $this->assertSame(1, Post::readingMinutes(RichText::fromBlocks([['p' => 'Niño, café and the kids’ rooms.']])));
        $this->assertSame(2, Post::readingMinutes(RichText::fromBlocks([['p' => str_repeat('niño ', 300)]])));
    }

    public function test_reading_time_is_calculated_on_save(): void
    {
        $short = Post::factory()->create(['body' => RichText::fromBlocks([['p' => 'Just a few words.']])]);
        $long = Post::factory()->create(['body' => RichText::fromBlocks([['p' => str_repeat('word ', 900)]])]);

        $this->assertSame(1, $short->reading_minutes);
        $this->assertSame(5, $long->reading_minutes);
    }

    public function test_images_in_the_body_are_tracked_and_cannot_be_deleted_from_the_library(): void
    {
        $inBody = $this->asset();
        $cover = $this->asset();
        $post = Post::factory()->create([
            'cover_image_id' => $cover->id,
            'body' => ['type' => 'doc', 'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Before']]],
                ['type' => 'image', 'attrs' => ['assetId' => $inBody->id, 'caption' => 'After a deep clean']],
                ['type' => 'image', 'attrs' => ['assetId' => 999999]],
            ]],
        ]);

        $this->assertSame([$inBody->id], $post->contentAssets()->pluck('assets.id')->all());
        $this->assertSame(1, $inBody->usageCount());
        $this->assertSame(['Blog: '.$post->title], array_column($inBody->usages(), 'label'));
        $this->assertSame(['Blog: '.$post->title.' (cover)'], array_column($cover->usages(), 'label'));

        $post->update(['body' => RichText::fromBlocks([['p' => 'No images now.']])]);
        $this->assertSame(0, $inBody->usageCount());
    }

    public function test_publishing_rejects_images_without_alt_text_or_missing_from_the_library(): void
    {
        $withAlt = $this->asset();
        $noAlt = Asset::create(['title' => 'Untitled', 'alt' => '', 'focal_x' => 50, 'focal_y' => 50, 'width' => 10, 'height' => 10]);
        $doc = fn (int $id) => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Some text.']]],
            ['type' => 'image', 'attrs' => ['assetId' => $id]],
        ]];
        $passes = fn (array $value, bool $required) => Validator::make(['body' => $value], ['body' => [new RichTextDocument(1000, $required)]])->passes();

        $this->assertTrue($passes($doc($withAlt->id), true));
        $this->assertFalse($passes($doc($noAlt->id), true));
        $this->assertFalse($passes($doc(999999), true));
        // A draft may keep them while the owner fixes the image.
        $this->assertTrue($passes($doc($noAlt->id), false));
    }

    public function test_rich_text_keeps_only_valid_image_and_cta_nodes(): void
    {
        $clean = RichText::sanitize(['type' => 'doc', 'content' => [
            ['type' => 'image', 'attrs' => ['assetId' => '12', 'caption' => "  A\nkitchen  ", 'src' => 'https://evil.example/x.png']],
            ['type' => 'image', 'attrs' => ['assetId' => 'abc']],
            ['type' => 'image', 'attrs' => ['assetId' => -3]],
            ['type' => 'quoteCta', 'attrs' => ['href' => 'javascript:alert(1)'], 'content' => [['type' => 'text', 'text' => 'x']]],
        ]]);

        $this->assertSame([
            ['type' => 'image', 'attrs' => ['assetId' => 12, 'caption' => 'A kitchen']],
            ['type' => 'quoteCta'],
        ], $clean['content']);
        $this->assertSame([12], RichText::assetIds($clean));
        $this->assertSame('', RichText::plainText($clean));
    }
}
