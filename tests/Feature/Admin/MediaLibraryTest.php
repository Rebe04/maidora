<?php

namespace Tests\Feature\Admin;

use App\Models\Asset;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function upload(int $width = 1600, int $height = 1000): Asset
    {
        $this->actingAs($this->editor())->post('/admin/media', [
            'files' => [UploadedFile::fake()->image('kitchen.jpg', $width, $height)],
        ]);

        return Asset::latest('id')->firstOrFail();
    }

    public function test_staff_can_upload_several_images(): void
    {
        $this->actingAs($this->editor())->post('/admin/media', [
            'files' => [UploadedFile::fake()->image('a.jpg', 1600, 1000), UploadedFile::fake()->image('b.png', 1200, 1200)],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, Asset::count());
        $asset = Asset::orderBy('id')->first();
        $this->assertSame(1600, $asset->width);
        $this->assertTrue($asset->getFirstMedia('file')->hasGeneratedConversion('thumb'));
        $this->assertNull($asset->alt);
    }

    public function test_uploads_must_be_large_enough_images(): void
    {
        $this->actingAs($this->editor())->post('/admin/media', [
            'files' => [UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'), UploadedFile::fake()->image('tiny.jpg', 300, 200)],
        ])->assertSessionHasErrors(['files.0', 'files.1']);

        $this->assertSame(0, Asset::count());
    }

    public function test_alt_text_and_focal_point_can_be_edited(): void
    {
        $asset = $this->upload();

        $this->actingAs($this->editor())->put("/admin/media/{$asset->id}", [
            'title' => 'Kitchen bench', 'alt' => 'A clean kitchen bench in morning light', 'focal_x' => 30, 'focal_y' => 70,
        ])->assertSessionHasNoErrors();

        $image = $asset->fresh()->toImage();
        $this->assertSame('A clean kitchen bench in morning light', $image['alt']);
        $this->assertSame(['x' => 30, 'y' => 70], $image['focal']);

        $this->actingAs($this->editor())->put("/admin/media/{$asset->id}", ['alt' => '', 'focal_x' => 120, 'focal_y' => 50])
            ->assertSessionHasErrors(['alt', 'focal_x']);
    }

    public function test_the_public_srcset_leaves_out_the_base64_preview(): void
    {
        $image = $this->upload()->toImage();

        $this->assertNotNull($image['srcset']);
        $this->assertStringNotContainsString('data:', $image['srcset']);
        foreach (explode(', ', $image['srcset']) as $candidate) {
            $this->assertMatchesRegularExpression('#^\S+/responsive-images/\S+ \d+w$#', $candidate);
        }
    }

    public function test_replacing_a_file_keeps_the_asset(): void
    {
        $asset = $this->upload();

        $this->actingAs($this->editor())->post("/admin/media/{$asset->id}/replace", [
            'file' => UploadedFile::fake()->image('new.jpg', 2000, 1500),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Asset::count());
        $this->assertSame(2000, $asset->fresh()->width);
        $this->assertCount(1, $asset->fresh()->getMedia('file'));
    }

    public function test_only_the_owner_deletes_and_only_unused_images(): void
    {
        $this->seed(ContentSeeder::class);
        $asset = $this->upload();

        $this->actingAs($this->editor())->delete("/admin/media/{$asset->id}")->assertForbidden();

        Service::first()->update(['image_asset_id' => $asset->id]);
        $this->actingAs($this->owner())->delete("/admin/media/{$asset->id}")->assertSessionHas('error');
        $this->assertModelExists($asset);

        Service::first()->update(['image_asset_id' => null]);
        $this->actingAs($this->owner())->delete("/admin/media/{$asset->id}")->assertSessionHas('success');
        $this->assertModelMissing($asset);
    }

    public function test_usages_list_where_an_image_appears(): void
    {
        $this->seed(ContentSeeder::class);
        $asset = $this->upload();
        $service = Service::first();
        $service->update(['image_asset_id' => $asset->id]);

        $this->assertSame([['label' => "Service: {$service->title}", 'href' => "/admin/services/{$service->id}/edit"]], $asset->usages());
    }

    public function test_library_page_and_picker_list_assets(): void
    {
        $asset = $this->upload();
        $asset->update(['alt' => 'Folded towels']);

        $this->actingAs($this->editor())->get('/admin/media')->assertInertia(fn (Assert $page) => $page
            ->component('admin/media/index')
            ->has('assets.data', 1)
            ->where('assets.data.0.alt', 'Folded towels'));

        $this->actingAs($this->editor())->getJson('/admin/media/picker?search=towels')
            ->assertOk()
            ->assertJsonPath('data.0.id', $asset->id)
            ->assertJsonStructure(['data' => [['id', 'url', 'thumb', 'alt', 'width', 'height', 'focal']], 'next_page_url']);
    }

    public function test_guests_and_users_without_a_role_cannot_use_the_library(): void
    {
        $this->get('/admin/media')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => null]))->get('/admin/media')->assertForbidden();
    }

    public function test_a_service_image_becomes_its_social_image(): void
    {
        $this->seed(ContentSeeder::class);
        $asset = $this->upload();
        $asset->update(['alt' => 'Sunlit living room']);
        Service::firstWhere('slug', 'regular-house-cleaning-adelaide')->update(['image_asset_id' => $asset->id]);

        $this->get('/regular-house-cleaning-adelaide')
            ->assertSee('<meta property="og:image"', false)
            ->assertInertia(fn (Assert $page) => $page->where('service.image.alt', 'Sunlit living room'));
    }
}
