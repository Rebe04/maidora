<?php

namespace Tests\Feature\Content;

use App\Content\BookPage;
use App\Content\HomePage;
use App\Models\Asset;
use App\Models\Page;
use App\Models\Post;
use App\Support\Settings;
use Database\Seeders\ClientLogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Hiding whole pages and home sections from the admin, and the client-request sections (reviews, logos, address). */
class SiteVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    private ?string $fixtures = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        ClientLogoSeeder::$folder = dirname(__DIR__, 3).'/database/seeders/clients';
        if ($this->fixtures !== null) {
            array_map('unlink', glob("{$this->fixtures}/*"));
            rmdir($this->fixtures);
        }

        parent::tearDown();
    }

    private function publishHome(callable $change): void
    {
        $content = HomePage::hydrate(Page::home()->content);
        $content = $change($content);

        $this->actingAs($this->editor())->post('/admin/pages/home/publish', ['content' => $content])->assertSessionHasNoErrors();
    }

    public function test_a_hidden_page_404s_leaves_the_navigation_and_comes_back(): void
    {
        $editor = $this->editor();
        $this->get('/prices')->assertOk();

        $this->actingAs($editor)->put('/admin/pages/prices/visibility', ['hidden' => true])->assertSessionHasNoErrors();

        $this->get('/prices')->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.hiddenPages', ['prices']));
        $this->actingAs($editor)->get('/admin/pages')->assertInertia(fn (Assert $page) => $page
            ->where('pages.2.key', 'prices')->where('pages.2.hidden', true)->where('pages.2.canHide', true));
        $this->actingAs($editor)->get('/admin/pages/prices/preview')->assertOk();

        $this->actingAs($editor)->put('/admin/pages/prices/visibility', ['hidden' => false]);
        $this->get('/prices')->assertOk();
    }

    public function test_pages_that_must_stay_cannot_be_hidden(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->put('/admin/pages/privacy/visibility', ['hidden' => true])->assertNotFound();
        $this->actingAs($editor)->put('/admin/pages/home/visibility', ['hidden' => true])->assertNotFound();
        $this->get('/privacy-policy')->assertOk();
    }

    public function test_hiding_the_blog_hides_articles_feed_and_the_home_block(): void
    {
        $post = Post::factory()->create();
        $this->get($post->path())->assertOk();

        Page::forKey('blog')->update(['is_hidden' => true]);

        $this->get('/blog')->assertNotFound();
        $this->get($post->path())->assertNotFound();
        $this->get('/blog/feed.xml')->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('latestPosts', []));
    }

    public function test_hiding_the_quote_form_sends_quote_buttons_to_booking_or_contact(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.quote', 'form'));

        $this->publishHome(function (array $content) {
            $content['quote']['visible'] = false;
            $content['faqs']['visible'] = false;

            return $content;
        });

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('site.quote', 'contact')
            ->where('site.hiddenSections', ['quote', 'faqs'])
            ->where('content.quote.visible', false));

        Settings::set(['bookings.enabled' => true]);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.quote', 'book'));
    }

    public function test_reviews_keep_their_fields_and_may_be_empty_when_publishing(): void
    {
        $this->publishHome(function (array $content) {
            $this->assertSame([], $content['reviews']['items']);
            $content['reviews']['items'] = [['name' => 'Sarah M.', 'location' => 'Norwood', 'service' => '', 'rating' => '5', 'text' => 'Spotless every visit.']];

            return $content;
        });

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('content.reviews.items.0.name', 'Sarah M.')
            ->where('content.reviews.items.0.rating', '5')
            ->where('content.reviews.items.0.text', 'Spotless every visit.'));

        $content = HomePage::hydrate(Page::home()->content);
        $content['reviews']['items'][0]['rating'] = '9';
        $this->actingAs($this->editor())->post('/admin/pages/home/publish', ['content' => $content])
            ->assertSessionHasErrors('content.reviews.items.0.rating');
    }

    public function test_client_logo_seeder_places_logos_once_and_never_over_the_owners(): void
    {
        $this->fixtures = sys_get_temp_dir().'/maidora-logos-'.uniqid();
        mkdir($this->fixtures);
        imagepng(imagecreatetruecolor(300, 120), "{$this->fixtures}/barnacle-bill.png");
        imagepng(imagecreatetruecolor(300, 120), "{$this->fixtures}/mastec.png");
        ClientLogoSeeder::$folder = $this->fixtures;

        $this->seed(ClientLogoSeeder::class);
        $this->seed(ClientLogoSeeder::class);

        $logos = Page::home()->content['clients']['logos'];
        $this->assertSame(['Barnacle Bill', 'Mastec'], array_column($logos, 'name'));
        $this->assertSame(2, Asset::count());
        $this->assertSame('Mastec logo', Asset::find($logos[1]['image'])->alt);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('images.'.$logos[0]['image']));

        // A later run (after the owner changed the section) leaves it alone.
        Settings::set([ClientLogoSeeder::DONE_SETTING => false]);
        $own = Asset::fromUpload(UploadedFile::fake()->image('own.png', 200, 100), null);
        $own->update(['alt' => 'Own logo']);
        $this->publishHome(function (array $content) use ($own) {
            $content['clients']['logos'] = [['name' => 'Own client', 'url' => 'https://example.com', 'image' => $own->id]];

            return $content;
        });
        $this->seed(ClientLogoSeeder::class);
        $this->assertSame(['Own client'], array_column(Page::home()->content['clients']['logos'], 'name'));
    }

    public function test_the_booking_page_carries_step_notes_and_a_hideable_trust_panel(): void
    {
        Settings::set(['bookings.enabled' => true]);

        $this->get('/book')->assertInertia(fn (Assert $page) => $page
            ->where('content.guide.where_note', 'See your price before giving any personal details.')
            ->where('content.guide.help_label', 'Need help? Call')
            ->where('content.trust.visible', true)
            ->count('content.trust.items', 5));

        $content = BookPage::hydrate(Page::forKey('book')->content);
        $content['trust']['visible'] = false;
        $content['guide']['where_note'] = '';
        $this->actingAs($this->editor())->post('/admin/pages/book/publish', ['content' => $content])->assertSessionHasNoErrors();

        $this->get('/book')->assertInertia(fn (Assert $page) => $page->where('content.trust.visible', false)->where('content.guide.where_note', ''));
        $this->actingAs($this->editor())->get('/admin/pages/book')->assertInertia(fn (Assert $page) => $page->where('hideable', ['trust']));
    }

    public function test_the_office_address_reaches_the_site_and_its_schema(): void
    {
        $this->get('/contact')->assertInertia(fn (Assert $page) => $page->where('contact.address', '8/197 Hanson Rd, Athol Park SA 5012'))
            ->assertSee('"streetAddress":"8/197 Hanson Rd"', false);

        $owner = $this->owner();
        $this->actingAs($owner)->put('/admin/business', [
            ...Settings::business(),
            'street_address' => '',
            'postcode' => '12',
        ])->assertSessionHasErrors('postcode');
        $this->actingAs($owner)->put('/admin/business', [...Settings::business(), 'street_address' => '', 'postcode' => ''])->assertSessionHasNoErrors();

        $this->get('/contact')->assertInertia(fn (Assert $page) => $page->missing('contact.address'));
    }
}
