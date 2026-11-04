<?php

namespace Tests\Feature\Blog;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Post;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BlogAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    private function cover(): Asset
    {
        return Asset::create(['title' => 'Cover', 'alt' => 'A tidy living room', 'focal_x' => 50, 'focal_y' => 50, 'width' => 1600, 'height' => 900]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'title' => 'How to keep a tidy kitchen',
            'slug' => 'tidy-kitchen',
            'excerpt' => 'Five habits that keep benches clear all week.',
            'body' => RichText::fromBlocks([['p' => 'Start with the sink.'], ['h2' => 'Daily habits'], ['p' => 'Wipe as you go.']]),
            'cover_image_id' => null,
            'category_id' => null,
            'status' => Post::DRAFT,
            'published_at' => null,
            'is_featured' => false,
            'seo_title' => null,
            'meta_description' => null,
            ...$overrides,
        ];
    }

    public function test_an_editor_creates_a_draft_and_publishes_it(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/blog', $this->form(['excerpt' => null]))->assertRedirect()->assertSessionHas('success', 'Draft saved.');
        $post = Post::sole();
        $this->assertSame('draft', $post->state());
        $this->assertSame($editor->id, $post->author_id);

        $this->actingAs($editor)->put("/admin/blog/{$post->id}", $this->form(['status' => Post::PUBLISHED, 'cover_image_id' => $this->cover()->id]))
            ->assertSessionHas('success', 'Article published.');
        $this->assertSame('published', $post->fresh()->state());
    }

    public function test_publishing_needs_a_summary_a_cover_and_some_text(): void
    {
        $this->actingAs($this->editor())
            ->post('/admin/blog', $this->form(['status' => Post::PUBLISHED, 'excerpt' => null, 'body' => RichText::empty()]))
            ->assertSessionHasErrors(['excerpt', 'cover_image_id', 'body']);

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_a_future_date_schedules_the_article_in_adelaide_time(): void
    {
        $this->actingAs($this->editor())
            ->post('/admin/blog', $this->form(['status' => Post::PUBLISHED, 'cover_image_id' => $this->cover()->id, 'published_at' => now()->addDays(3)->format('Y-m-d\TH:i')]))
            ->assertSessionHas('success', fn (string $message) => str_starts_with($message, 'Article scheduled for'));

        $post = Post::sole();
        $this->assertSame('scheduled', $post->state());
        $this->assertSame(0, Post::live()->count());
    }

    public function test_a_past_date_publishes_right_away_and_an_untouched_date_keeps_its_seconds(): void
    {
        $editor = $this->editor();
        $past = now()->subDays(2)->setSeconds(42);

        $this->actingAs($editor)
            ->post('/admin/blog', $this->form(['status' => Post::PUBLISHED, 'cover_image_id' => $this->cover()->id, 'published_at' => $past->format('Y-m-d\TH:i')]))
            ->assertSessionHas('success', 'Article published.');
        $post = Post::sole();
        $post->update(['published_at' => $past]);

        // The edit form sends the date back without seconds.
        $this->actingAs($editor)->put("/admin/blog/{$post->id}", $this->form([
            'title' => 'Edited title', 'status' => Post::PUBLISHED, 'cover_image_id' => $post->cover_image_id, 'published_at' => $past->format('Y-m-d\TH:i'),
        ]));

        $this->assertSame(42, $post->fresh()->published_at->second);
        $this->assertSame('Edited title', $post->fresh()->title);
    }

    public function test_slugs_must_be_unique_well_formed_and_not_reserved(): void
    {
        Post::factory()->create(['slug' => 'taken']);
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/blog', $this->form(['slug' => 'taken']))->assertSessionHasErrors('slug');
        $this->actingAs($editor)->post('/admin/blog', $this->form(['slug' => 'category']))->assertSessionHasErrors('slug');
        $this->actingAs($editor)->post('/admin/blog', $this->form(['slug' => 'Not OK!']))->assertSessionHasErrors('slug');
    }

    public function test_rich_text_spaces_survive_the_request(): void
    {
        $body = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Bold ', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => 'and plain'],
        ]]]];

        $this->actingAs($this->editor())->post('/admin/blog', $this->form(['body' => $body]));

        $this->assertSame('Bold ', Post::sole()->body['content'][0]['content'][0]['text']);
    }

    public function test_the_list_filters_by_state_and_search(): void
    {
        Post::factory()->create(['title' => 'Spring cleaning checklist']);
        Post::factory()->draft()->create(['title' => 'Oven tips']);
        Post::factory()->scheduled()->create(['title' => 'Winter guide']);

        $this->actingAs($this->editor())->get('/admin/blog?state=draft')->assertInertia(fn (Assert $page) => $page
            ->component('admin/blog/index')
            ->has('posts.data', 1)
            ->where('posts.data.0.title', 'Oven tips')
            ->where('counts', ['all' => 3, 'draft' => 1, 'scheduled' => 1, 'published' => 1]));

        $this->actingAs($this->editor())->get('/admin/blog?search=spring')->assertInertia(fn (Assert $page) => $page->has('posts.data', 1));
    }

    public function test_only_the_owner_deletes_articles_and_categories(): void
    {
        $post = Post::factory()->create();
        $category = Category::factory()->create();

        $this->actingAs($this->editor())->delete("/admin/blog/{$post->id}")->assertForbidden();
        $this->actingAs($this->editor())->delete("/admin/blog/categories/{$category->id}")->assertForbidden();

        $this->actingAs($this->owner())->delete("/admin/blog/{$post->id}")->assertRedirect('/admin/blog');
        $this->assertModelMissing($post);
    }

    public function test_deleting_a_category_keeps_its_articles(): void
    {
        $category = Category::factory()->create();
        $post = Post::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->owner())->delete("/admin/blog/categories/{$category->id}");

        $this->assertNull($post->fresh()->category_id);
    }

    public function test_categories_are_created_and_validated(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/blog/categories', ['name' => 'Kitchen', 'slug' => 'kitchen'])->assertSessionHasNoErrors();
        $this->actingAs($editor)->post('/admin/blog/categories', ['name' => 'Kitchen 2', 'slug' => 'kitchen'])->assertSessionHasErrors('slug');

        $this->assertDatabaseHas('categories', ['slug' => 'kitchen']);
    }

    public function test_the_preview_renders_the_article_page_without_saving(): void
    {
        $post = Post::factory()->draft()->create();

        $this->actingAs($this->editor())->get("/admin/blog/preview?post={$post->id}")->assertInertia(fn (Assert $page) => $page
            ->component('blog/post')
            ->where('preview', true)
            ->where('post.id', $post->id));
        $this->actingAs($this->editor())->get('/admin/blog/preview')->assertInertia(fn (Assert $page) => $page->where('post.id', 0));
    }

    public function test_guests_cannot_reach_the_blog_admin(): void
    {
        $this->get('/admin/blog')->assertRedirect('/login');
    }
}
