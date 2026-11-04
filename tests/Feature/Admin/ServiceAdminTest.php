<?php

namespace Tests\Feature\Admin;

use App\Content\ReservedSlugs;
use App\Models\Asset;
use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'window-cleaning-adelaide',
            'title' => 'Window Cleaning',
            'short_title' => 'Window cleaning',
            'heading' => 'Window Cleaning in Adelaide',
            'tag' => 'Inside and out',
            'summary' => 'Streak-free windows, tracks and sills.',
            'cta' => 'Explore Window Cleaning',
            'icon' => 'sparkles',
            'asks_frequency' => false,
            'highlights' => ['Streak-free glass', 'Tracks and sills'],
            'checklist' => ['Inside and outside glass', 'Tracks'],
            'faq_ids' => [],
            'image_asset_id' => null,
            'seo_title' => null,
            'meta_description' => null,
            'is_published' => true,
        ], $overrides);
    }

    public function test_index_lists_services_in_order(): void
    {
        $this->actingAs($this->editor())->get('/admin/services')->assertInertia(fn (Assert $page) => $page
            ->component('admin/services/index')
            ->has('services', 4)
            ->where('services.0.slug', 'regular-house-cleaning-adelaide')
            ->where('services.0.path', '/regular-house-cleaning-adelaide'));
    }

    public function test_staff_can_create_a_service_with_ordered_faqs(): void
    {
        $faqs = Faq::ordered()->take(2)->pluck('id')->reverse()->values()->all();

        $response = $this->actingAs($this->editor())->post('/admin/services', $this->payload(['faq_ids' => $faqs]));

        $service = Service::firstWhere('slug', 'window-cleaning-adelaide');
        $response->assertSessionHasNoErrors()->assertRedirect("/admin/services/{$service->id}/edit");
        $this->assertSame($faqs, $service->faqs->pluck('id')->all());
        $this->assertSame(['Inside and outside glass', 'Tracks'], $service->checklist);
        $this->assertSame(4, $service->sort_order);
        $this->get('/window-cleaning-adelaide')->assertOk();
    }

    public function test_slugs_are_validated(): void
    {
        $editor = $this->editor();

        foreach (['admin', 'regular-house-cleaning-adelaide', 'Not A Slug', 'about'] as $slug) {
            $this->actingAs($editor)->post('/admin/services', $this->payload(['slug' => $slug]))->assertSessionHasErrors('slug');
        }
    }

    public function test_images_need_alt_text(): void
    {
        $asset = Asset::create(['width' => 1600, 'height' => 1000]);

        $this->actingAs($this->editor())
            ->post('/admin/services', $this->payload(['image_asset_id' => $asset->id]))
            ->assertSessionHasErrors('image_asset_id');
    }

    public function test_before_and_after_photos_show_only_as_a_pair(): void
    {
        $before = Asset::create(['width' => 1600, 'height' => 1000, 'alt' => 'Oven before']);
        $after = Asset::create(['width' => 1600, 'height' => 1000, 'alt' => 'Oven after']);
        $service = Service::firstWhere('slug', 'once-off-cleaning-adelaide');
        $editor = $this->editor();

        $this->actingAs($editor)
            ->put("/admin/services/{$service->id}", $this->payload(['slug' => $service->slug, 'before_image_id' => $before->id]))
            ->assertSessionHasNoErrors();
        $this->get("/{$service->slug}")->assertInertia(fn (Assert $page) => $page->where('service.beforeAfter', null));

        $this->actingAs($editor)
            ->put("/admin/services/{$service->id}", $this->payload(['slug' => $service->slug, 'before_image_id' => $before->id, 'after_image_id' => $after->id]))
            ->assertSessionHasNoErrors();
        $this->get("/{$service->slug}")->assertInertia(fn (Assert $page) => $page
            ->where('service.beforeAfter.before.alt', 'Oven before')
            ->where('service.beforeAfter.after.alt', 'Oven after'));

        $this->assertSame(1, $after->usageCount());
        $this->actingAs($this->owner())->delete("/admin/media/{$after->id}")->assertSessionHas('error');
    }

    public function test_before_and_after_must_be_two_different_photos(): void
    {
        $photo = Asset::create(['width' => 1600, 'height' => 1000, 'alt' => 'Kitchen']);

        $this->actingAs($this->editor())
            ->post('/admin/services', $this->payload(['before_image_id' => $photo->id, 'after_image_id' => $photo->id]))
            ->assertSessionHasErrors('after_image_id');
    }

    public function test_edit_page_has_everything_the_editor_needs(): void
    {
        $service = Service::firstWhere('slug', 'move-in-move-out-cleaning-adelaide');

        $this->actingAs($this->editor())->get("/admin/services/{$service->id}/edit")->assertInertia(fn (Assert $page) => $page
            ->component('admin/services/edit')
            ->where('service.slug', 'move-in-move-out-cleaning-adelaide')
            ->has('service.faq_ids', 3)
            ->has('allFaqs', 9)
            ->has('icons', 10)
            ->where('reservedSlugs', ReservedSlugs::ALL));
    }

    public function test_updates_reach_the_website(): void
    {
        $service = Service::firstWhere('slug', 'event-cleaning-adelaide');
        $this->get('/event-cleaning-adelaide');

        $this->actingAs($this->editor())
            ->put("/admin/services/{$service->id}", $this->payload(['slug' => 'event-cleaning-adelaide', 'heading' => 'Party Cleaning in Adelaide']))
            ->assertSessionHasNoErrors();

        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page->where('service.heading', 'Party Cleaning in Adelaide'));
    }

    public function test_changing_faqs_reaches_the_website(): void
    {
        $service = Service::firstWhere('slug', 'event-cleaning-adelaide');
        $this->get('/event-cleaning-adelaide');
        $faq = Faq::firstWhere('question', 'Which Adelaide suburbs do you service?');

        $this->actingAs($this->editor())
            ->put("/admin/services/{$service->id}", $this->payload(['slug' => 'event-cleaning-adelaide', 'faq_ids' => [$faq->id]]))
            ->assertSessionHasNoErrors();

        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page
            ->has('faqs', 1)
            ->where('faqs.0.question', 'Which Adelaide suburbs do you service?'));
    }

    public function test_services_can_be_reordered_and_unpublished(): void
    {
        $ids = Service::ordered()->pluck('id')->reverse()->values()->all();
        $editor = $this->editor();

        $this->actingAs($editor)->put('/admin/services/order', ['ids' => $ids])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('services.0.slug', 'event-cleaning-adelaide'));

        $this->actingAs($editor)->patch("/admin/services/{$ids[0]}/publish", ['is_published' => false]);
        $this->get('/event-cleaning-adelaide')->assertNotFound();
    }

    public function test_only_the_owner_can_delete(): void
    {
        $service = Service::first();

        $this->actingAs($this->editor())->delete("/admin/services/{$service->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/services/{$service->id}")->assertRedirect('/admin/services');
        $this->assertModelMissing($service);
    }

    public function test_users_without_a_role_cannot_manage_services(): void
    {
        $this->actingAs(User::factory()->create(['role' => null]))->get('/admin/services')->assertForbidden();
    }
}
