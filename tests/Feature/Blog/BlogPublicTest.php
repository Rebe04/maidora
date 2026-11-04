<?php

namespace Tests\Feature\Blog;

use App\Content\BlogRepository;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BlogPublicTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_the_index_shows_live_posts_with_the_featured_one_apart(): void
    {
        $featured = Post::factory()->create(['is_featured' => true, 'published_at' => now()->subDays(5)]);
        $newest = Post::factory()->create(['published_at' => now()->subDay()]);
        Post::factory()->draft()->create();
        Post::factory()->scheduled()->create();

        $this->get('/blog')
            ->assertOk()
            ->assertSee('<title inertia>Cleaning Tips &amp; News | Maidora Blog</title>', false)
            ->assertSee('application/rss+xml', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('blog/index')
                ->where('featured.id', $featured->id)
                ->has('posts', 1)
                ->where('posts.0.id', $newest->id)
                ->where('pagination', ['current' => 1, 'last' => 1, 'total' => 2])
                ->where('category', null)
                ->has('blocks.final_cta'));
    }

    public function test_the_index_paginates_and_404s_past_the_last_page(): void
    {
        Post::factory()->count(BlogRepository::PER_PAGE + 2)->create();

        $this->get('/blog?page=2')->assertOk()->assertInertia(fn (Assert $page) => $page->has('posts', 2)->where('pagination.current', 2));
        $this->get('/blog?page=3')->assertNotFound();
        $this->get('/blog?page=nonsense')->assertOk();
    }

    public function test_a_featured_post_never_repeats_across_pages(): void
    {
        // PER_PAGE + 1 posts, the newest featured: page 1 holds the featured card and the other PER_PAGE.
        Post::factory()->count(BlogRepository::PER_PAGE)->sequence(fn ($sequence) => ['published_at' => now()->subDays($sequence->index + 2)])->create();
        Post::factory()->create(['is_featured' => true, 'published_at' => now()->subDay()]);

        $this->get('/blog')->assertInertia(fn (Assert $page) => $page
            ->has('posts', BlogRepository::PER_PAGE)
            ->where('pagination', ['current' => 1, 'last' => 1, 'total' => BlogRepository::PER_PAGE + 1]));
        $this->get('/blog?page=2')->assertNotFound();

        // An older featured post is still kept out of the grid on later pages.
        Post::factory()->count(BlogRepository::PER_PAGE)->create(['published_at' => now()->subHour()]);
        $this->get('/blog?page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('featured', null)
            ->where('posts', fn ($posts) => collect($posts)->doesntContain('isFeatured', true)));
    }

    public function test_the_home_page_shows_the_three_newest_posts(): void
    {
        $posts = Post::factory()->count(4)->sequence(fn ($sequence) => ['published_at' => now()->subDays($sequence->index + 1)])->create();

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('latestPosts', 3)
            ->where('latestPosts.0.id', $posts[0]->id)
            ->where('content.blog.visible', true));
    }

    public function test_an_empty_blog_still_renders(): void
    {
        $this->get('/blog')->assertOk()->assertInertia(fn (Assert $page) => $page->where('featured', null)->has('posts', 0)->has('categories', 0));
    }

    public function test_a_category_page_lists_its_posts_and_old_slugs_redirect(): void
    {
        $tips = Category::factory()->create(['name' => 'Kitchen tips', 'slug' => 'kitchen-tips', 'description' => 'Benches, ovens and sinks.']);
        $inCategory = Post::factory()->create(['category_id' => $tips->id]);
        Post::factory()->create();

        $this->get('/blog/category/kitchen-tips')
            ->assertOk()
            ->assertSee('<title inertia>Kitchen tips | Maidora Blog</title>', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('category.slug', 'kitchen-tips')
                ->has('posts', 1)
                ->where('posts.0.id', $inCategory->id)
                ->where('featured', null));

        $tips->update(['slug' => 'kitchen']);
        $this->get('/blog/category/kitchen-tips')->assertRedirect('/blog/category/kitchen')->assertStatus(301);
        $this->get('/blog/category/nope')->assertNotFound();
    }

    public function test_an_article_renders_with_seo_schema_and_related_posts(): void
    {
        $category = Category::factory()->create();
        $cover = Asset::create(['title' => 'Cover', 'alt' => 'Sunlit kitchen', 'focal_x' => 50, 'focal_y' => 50, 'width' => 1600, 'height' => 900]);
        $post = Post::factory()->create(['category_id' => $category->id, 'cover_image_id' => $cover->id, 'title' => 'A calmer kitchen', 'excerpt' => 'Small habits, big difference.']);
        $sibling = Post::factory()->create(['category_id' => $category->id]);
        Post::factory()->create();

        $this->get($post->path())
            ->assertOk()
            ->assertSee('<title inertia>A calmer kitchen | Maidora Blog</title>', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('"@type":"BlogPosting"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('blog/post')
                ->where('post.title', 'A calmer kitchen')
                ->where('post.cover.alt', 'Sunlit kitchen')
                ->has('related', 2)
                ->where('related.0.id', $sibling->id)
                ->has('content.post.cta_title'));
    }

    public function test_drafts_and_scheduled_posts_404_until_their_date(): void
    {
        $draft = Post::factory()->draft()->create();
        $scheduled = Post::factory()->scheduled()->create();

        $this->get($draft->path())->assertNotFound();
        $this->get($scheduled->path())->assertNotFound();

        $this->travel(8)->days();
        $this->get($scheduled->path())->assertOk();
    }

    public function test_a_renamed_post_redirects_from_its_old_address(): void
    {
        $post = Post::factory()->create(['slug' => 'old-title']);
        $post->update(['slug' => 'new-title']);

        $this->get('/blog/old-title')->assertRedirect('/blog/new-title')->assertStatus(301);
    }

    public function test_the_feed_lists_live_posts_as_rss(): void
    {
        $live = Post::factory()->create(['title' => 'Tom & Jerry’s spring clean']);
        Post::factory()->draft()->create(['title' => 'Secret draft']);

        $response = $this->get('/blog/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('Tom & Jerry’s spring clean', (string) $xml->channel->item[0]->title);
        $this->assertSame(url($live->path()), (string) $xml->channel->item[0]->link);
        $this->assertCount(1, $xml->channel->item);
    }

    public function test_the_blog_page_is_editable_in_pages(): void
    {
        $this->actingAs($this->editor())->get('/admin/pages/blog')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'blog')
            ->has('pending', 1));

        $this->actingAs($this->editor())->get('/admin/pages/blog/preview')->assertInertia(fn (Assert $page) => $page->component('blog/index')->where('preview', true));
    }
}
