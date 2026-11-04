<?php

namespace Tests\Feature\Content;

use App\Content\HomePage;
use App\Models\Asset;
use App\Models\Page;
use App\Models\Service;
use App\Support\Settings;
use Database\Seeders\PhotoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeImagesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    private string $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        PhotoSeeder::$manifest = dirname(__DIR__, 3).'/database/seeders/photos/photos.php';

        if (isset($this->fixtures)) {
            array_map('unlink', glob("{$this->fixtures}/*"));
            rmdir($this->fixtures);
        }

        parent::tearDown();
    }

    private function asset(?string $alt = 'A tidy kitchen'): Asset
    {
        $asset = Asset::fromUpload(UploadedFile::fake()->image('kitchen.jpg', 1600, 1000), null);
        $asset->update(['alt' => $alt]);

        return $asset;
    }

    public function test_hydrate_keeps_image_ids_as_integers_or_null(): void
    {
        $content = HomePage::hydrate([
            'hero' => ['image' => '7'],
            'why' => ['image' => 'not-an-id'],
            'steps' => ['steps' => [['title' => 'One', 'body' => 'Body', 'image' => 3], ['title' => 'Two', 'body' => 'Body']]],
        ]);

        $this->assertSame(7, $content['hero']['image']);
        $this->assertNull($content['why']['image']);
        $this->assertNull($content['approach']['image']);
        $this->assertSame(3, $content['steps']['steps'][0]['image']);
        $this->assertNull($content['steps']['steps'][1]['image']);
        $this->assertSame([7, 3], HomePage::assetIds($content));
    }

    public function test_publishing_requires_alt_text_on_images_but_drafts_do_not(): void
    {
        $asset = $this->asset(alt: null);
        $content = HomePage::defaults();
        $content['hero']['image'] = $asset->id;

        $this->assertFalse(Validator::make(['content' => $content], HomePage::rules())->passes());
        $this->assertTrue(Validator::make(['content' => $content], HomePage::rules(draft: true))->passes());

        $content['hero']['image'] = 999999;
        $this->assertFalse(Validator::make(['content' => $content], HomePage::rules(draft: true))->passes());
    }

    public function test_images_used_by_the_home_are_tracked_and_cannot_be_deleted(): void
    {
        $live = $this->asset();
        $drafted = $this->asset();
        $page = Page::home();
        $page->update(['content' => [...$page->content, 'hero' => [...$page->content['hero'], 'image' => $live->id]]]);
        $page->saveDraft([...$page->content, 'why' => [...$page->content['why'], 'image' => $drafted->id]], $this->editor());

        $this->assertEqualsCanonicalizing([$live->id, $drafted->id], $page->contentAssets()->pluck('assets.id')->all());
        $this->assertSame(1, $drafted->usageCount());

        $this->actingAs($this->owner())->delete("/admin/media/{$drafted->id}")->assertSessionHas('error');
        $this->assertModelExists($drafted);

        $page->discardDraft();
        $this->assertSame([$live->id], $page->contentAssets()->pluck('assets.id')->all());
    }

    public function test_home_and_service_pages_receive_the_images_their_content_uses(): void
    {
        $hero = $this->asset();
        $step = $this->asset();
        $page = Page::home();
        $content = $page->content;
        $content['hero']['image'] = $hero->id;
        $content['steps']['steps'][0]['image'] = $step->id;
        $page->update(['content' => $content]);

        $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('content.hero.image', $hero->id)
            ->where("images.{$hero->id}.alt", 'A tidy kitchen')
            ->has("images.{$hero->id}.placeholder")
            ->has("images.{$step->id}"));

        $this->get('/regular-house-cleaning-adelaide')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.steps.steps.0.image', $step->id)
            ->has("images.{$step->id}"));
    }

    public function test_restoring_a_revision_drops_images_deleted_since(): void
    {
        $asset = $this->asset();
        $owner = $this->owner();
        $page = Page::home();
        $page->saveDraft([...$page->content, 'hero' => [...$page->content['hero'], 'image' => $asset->id]], $owner);
        $page->publish($owner);
        $revision = $page->revisions()->latest('id')->first();

        $page->update(['content' => HomePage::defaults()]);
        $asset->delete();
        $page->restore($revision, $owner);

        $this->assertNull($page->fresh()->draft_content['hero']['image']);
    }

    /** @param  array<string, list<string>>  $pages  Slots on other pages, by page key. */
    private function fixtureManifest(array $pages = []): void
    {
        $this->fixtures = sys_get_temp_dir().'/maidora-photos-'.uniqid();
        mkdir($this->fixtures);
        $image = imagecreatetruecolor(1200, 800);
        imagejpeg($image, "{$this->fixtures}/room.jpg");
        file_put_contents("{$this->fixtures}/photos.php", '<?php return '.var_export([[
            'file' => 'room.jpg',
            'title' => 'Stock · Test room',
            'alt' => 'A test room',
            'focal' => [40, 60],
            'source' => 'https://example.test/room',
            'home' => ['hero.image', 'steps.steps.1.image', 'steps.steps.9.image'],
            'pages' => $pages,
            'services' => ['regular-house-cleaning-adelaide'],
        ]], true).';');
        PhotoSeeder::$manifest = "{$this->fixtures}/photos.php";
    }

    public function test_photo_seeder_fills_empty_slots_once(): void
    {
        $this->fixtureManifest();

        $this->seed(PhotoSeeder::class);
        $this->seed(PhotoSeeder::class);

        $asset = Asset::sole();
        $this->assertSame(['A test room', 40, 60, 1200], [$asset->alt, $asset->focal_x, $asset->focal_y, $asset->width]);
        $content = Page::home()->content;
        $this->assertSame($asset->id, $content['hero']['image']);
        $this->assertSame($asset->id, $content['steps']['steps'][1]['image']);
        $this->assertCount(4, $content['steps']['steps'], 'a missing list item is never created');
        $this->assertSame($asset->id, Service::firstWhere('slug', 'regular-house-cleaning-adelaide')->image_asset_id);
    }

    public function test_photo_seeder_never_brings_back_a_photo_the_owner_removed(): void
    {
        $this->fixtureManifest();
        $this->seed(PhotoSeeder::class);
        $asset = Asset::sole();
        $asset->update(['title' => 'Renamed by the owner']);
        $page = Page::home();
        $content = $page->content;
        $content['hero']['image'] = null;
        $page->update(['content' => $content]);
        Service::query()->update(['image_asset_id' => null]);

        $this->seed(PhotoSeeder::class);

        $this->assertSame(1, Asset::count());
        $this->assertNull(Page::home()->content['hero']['image']);
        $this->assertSame(0, Service::query()->whereNotNull('image_asset_id')->count());
    }

    public function test_photo_seeder_leaves_slots_the_owner_already_filled(): void
    {
        $this->fixtureManifest();
        $chosen = $this->asset();
        $page = Page::home();
        $content = $page->content;
        $content['hero']['image'] = $chosen->id;
        $page->update(['content' => $content]);
        $page->saveDraft($content, $this->owner());

        $this->seed(PhotoSeeder::class);

        $page->refresh();
        $this->assertSame($chosen->id, $page->content['hero']['image']);
        $this->assertSame($chosen->id, $page->draft_content['hero']['image']);
        $this->assertNotNull($page->draft_content['steps']['steps'][1]['image'], 'drafts get the empty slots too');
    }

    public function test_photo_seeder_fills_new_page_slots_with_photos_seeded_before(): void
    {
        $this->fixtureManifest(['services' => ['hero.image']]);
        // A run from before page slots existed recorded the bare file name.
        Settings::set([PhotoSeeder::DONE_SETTING => ['room.jpg']]);

        $this->seed(PhotoSeeder::class);

        $this->assertNull(Page::home()->content['hero']['image'], 'its original placements stay handled');
        $asset = Asset::sole();
        $this->assertSame($asset->id, Page::forKey('services')->content['hero']['image']);

        // Cleared by the owner later: not brought back.
        $page = Page::forKey('services');
        $content = $page->content;
        $content['hero']['image'] = null;
        $page->update(['content' => $content]);
        $this->seed(PhotoSeeder::class);
        $this->assertNull(Page::forKey('services')->content['hero']['image']);
    }
}
