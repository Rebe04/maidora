<?php

namespace Tests\Feature\Content;

use App\Content\FaqRepository;
use App\Content\PriceEstimator;
use App\Content\PriceRepository;
use App\Models\Faq;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PriceTest extends TestCase
{
    use RefreshDatabase;

    private const NO_DISCOUNT = ['weekly_discount' => 0, 'fortnightly_discount' => 0];

    private const FREQUENCIES = ['weekly', 'fortnightly', 'once'];

    /** $40 per cleaner-hour, 2-hour minimum, $25 booking fee: the regular clean. */
    private function priced(array $attributes = []): Service
    {
        return Service::factory()->create([
            'hourly_rate' => 4000, 'min_minutes' => 120, 'booking_fee' => 2500, 'asks_frequency' => true, 'is_published' => true,
            ...$attributes,
        ]);
    }

    public function test_the_minimum_then_every_minute_at_the_hourly_rate(): void
    {
        $service = $this->priced();

        // The minimum is minimum × rate; less is charged as the minimum.
        $this->assertSame(8000, PriceEstimator::price($service, 120, 'once', self::NO_DISCOUNT));
        $this->assertSame(8000, PriceEstimator::price($service, 60, 'once', self::NO_DISCOUNT));
        // Each extra half hour is half the rate; a quarter hour (an extra's time) a quarter.
        $this->assertSame(10000, PriceEstimator::price($service, 150, 'once', self::NO_DISCOUNT));
        $this->assertSame(10000 + 1000, PriceEstimator::price($service, 165, 'once', self::NO_DISCOUNT));

        // A price of its own for the minimum: $260 for 3 hours, then $60 an hour.
        $onceOff = $this->priced(['hourly_rate' => 6000, 'min_minutes' => 180, 'price_from' => 26000, 'asks_frequency' => false]);
        $this->assertSame(26000, PriceEstimator::price($onceOff, 180, 'once', self::NO_DISCOUNT));
        $this->assertSame(26000 + 6000 + 3000, PriceEstimator::price($onceOff, 270, 'once', self::NO_DISCOUNT));

        // Exact cents, rounded only where a cent splits: $41.50 an hour for 15 more minutes is $10.375.
        $odd = $this->priced(['hourly_rate' => 4150]);
        $this->assertSame(8300 + 1038, PriceEstimator::price($odd, 135, 'once', self::NO_DISCOUNT));

        // No minimum set: half an hour is the least that can be booked.
        $this->assertSame(30, PriceEstimator::minimum($this->priced(['min_minutes' => null])));
    }

    public function test_recurring_discounts_apply_to_the_hours_and_one_offs_and_unpriced_services_have_none(): void
    {
        $service = $this->priced();
        $discounts = ['weekly_discount' => 10, 'fortnightly_discount' => 5];

        $this->assertSame(10800, PriceEstimator::price($service, 180, 'weekly', $discounts));
        $this->assertSame(11400, PriceEstimator::price($service, 180, 'fortnightly', $discounts));
        // Every 4 weeks has no discount of its own.
        $this->assertSame(12000, PriceEstimator::price($service, 180, 'monthly', $discounts));
        $this->assertSame(12000, PriceEstimator::price($this->priced(['asks_frequency' => false]), 180, 'weekly', $discounts));
        $this->assertNull(PriceEstimator::price($this->priced(['hourly_rate' => null]), 180, 'once', self::NO_DISCOUNT));
    }

    public function test_the_table_is_keyed_by_minutes_and_frequency(): void
    {
        $table = PriceEstimator::table($this->priced(), ['weekly_discount' => 10, 'fortnightly_discount' => 0], self::FREQUENCIES);

        // 2 to 10 hours, every half hour, three ways.
        $this->assertCount(17 * 3, $table);
        $this->assertSame(10800, $table['180|weekly']);
        $this->assertSame(40000, $table['600|once']);
        $this->assertArrayNotHasKey('90|once', $table);

        $this->assertCount(17, PriceEstimator::table($this->priced(['asks_frequency' => false]), self::NO_DISCOUNT, self::FREQUENCIES));
        $this->assertSame([], PriceEstimator::table($this->priced(['hourly_rate' => null]), self::NO_DISCOUNT, self::FREQUENCIES));
        // Quarter hours further on, for the booking wizard's extras.
        $this->assertSame(9000, PriceEstimator::table($this->priced(), self::NO_DISCOUNT, ['once'], 15, 660)['135|once']);
    }

    public function test_the_rate_card_says_how_a_service_is_charged(): void
    {
        $this->assertSame('$40 per hour · 2-hour minimum · $25 booking fee on your first visit', PriceEstimator::rateCard($this->priced()));
        $this->assertSame(
            '$260 for the first 3 hours, then $60 per hour',
            PriceEstimator::rateCard($this->priced(['hourly_rate' => 6000, 'min_minutes' => 180, 'price_from' => 26000, 'booking_fee' => 0])),
        );
        $this->assertSame(
            '$42.50 per hour · 2.5-hour minimum · $25 booking fee',
            PriceEstimator::rateCard($this->priced(['hourly_rate' => 4250, 'min_minutes' => 150, 'asks_frequency' => false])),
        );
        $this->assertSame('$40 per hour', PriceEstimator::rateCard($this->priced(['min_minutes' => null, 'booking_fee' => 0])));
        $this->assertNull(PriceEstimator::rateCard($this->priced(['hourly_rate' => null])));
    }

    public function test_hidden_prices_show_no_amounts(): void
    {
        $this->priced();
        PriceExtra::create(['name' => 'Inside the oven', 'duration_minutes' => 30, 'unit' => 'per oven']);

        $prices = app(PriceRepository::class)->public();

        $this->assertFalse($prices['visible']);
        $this->assertSame([], $prices['services']);
        // Their time isn't a price: it shows either way.
        $this->assertSame([['name' => 'Inside the oven', 'description' => null, 'unit' => 'per oven', 'minutes' => 30]], $prices['extras']);
    }

    public function test_visible_prices_cover_published_priced_services_and_published_extras(): void
    {
        $service = $this->priced();
        $this->priced(['is_published' => false, 'slug' => 'draft-service']);
        $this->priced(['hourly_rate' => null, 'slug' => 'unpriced']);
        PriceExtra::create(['name' => 'Windows', 'duration_minutes' => 45]);
        PriceExtra::create(['name' => 'Hidden', 'is_published' => false]);
        Settings::set(['prices.public' => true, 'prices.weekly_discount' => 10]);

        $prices = app(PriceRepository::class)->public();

        $this->assertTrue($prices['visible']);
        $this->assertSame([$service->slug], array_keys($prices['services']));
        // The lowest price: the 2-hour minimum, weekly ($80 × 0.9), without the booking fee.
        $this->assertSame(7200, $prices['services'][$service->slug]['from']);
        $this->assertSame([$service->slug => 7200], app(PriceRepository::class)->fromPrices());
        $this->assertSame(['Windows'], array_column($prices['extras'], 'name'));
        $this->assertSame(45, $prices['extras'][0]['minutes']);
    }

    public function test_only_the_owner_changes_price_settings_and_the_cache_follows(): void
    {
        $this->priced();
        $this->assertFalse(app(PriceRepository::class)->public()['visible']);
        $settings = ['public' => true, 'weekly_discount' => 10, 'fortnightly_discount' => 5];

        $this->actingAs($this->editor())->put('/admin/prices/settings', $settings)->assertForbidden();
        $this->actingAs($this->owner())->put('/admin/prices/settings', $settings)->assertSessionHas('success');

        $this->assertSame($settings, Settings::prices());
        $this->assertTrue(app(PriceRepository::class)->public()['visible']);

        $this->actingAs($this->owner())->put('/admin/prices/settings', ['public' => true, 'weekly_discount' => 80, 'fortnightly_discount' => -1])
            ->assertSessionHasErrors(['weekly_discount', 'fortnightly_discount']);
    }

    public function test_extras_have_a_time_are_reordered_and_only_the_owner_deletes(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/prices/extras', ['name' => 'Inside the oven', 'duration_minutes' => 30, 'unit' => 'per oven', 'is_published' => true])
            ->assertSessionHas('success');
        $oven = PriceExtra::firstWhere('name', 'Inside the oven');
        $this->assertSame(30, $oven->duration_minutes);

        $this->actingAs($editor)->post('/admin/prices/extras', ['name' => 'Windows', 'duration_minutes' => 45, 'is_published' => true]);
        $windows = PriceExtra::firstWhere('name', 'Windows');

        $this->actingAs($editor)->put('/admin/prices/extras/order', ['ids' => [$windows->id, $oven->id]]);
        $this->assertSame(['Windows', 'Inside the oven'], PriceExtra::ordered()->pluck('name')->all());

        $this->actingAs($editor)->put("/admin/prices/extras/{$oven->id}", ['name' => 'Oven', 'duration_minutes' => 60, 'is_published' => false]);
        $this->assertSame(['Oven', 60, false], [$oven->fresh()->name, $oven->fresh()->duration_minutes, $oven->fresh()->is_published]);

        $this->actingAs($editor)->delete("/admin/prices/extras/{$oven->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/prices/extras/{$oven->id}")->assertSessionHas('success');
        $this->assertModelMissing($oven);
    }

    public function test_prices_page_in_the_admin_lists_settings_extras_and_rates_in_dollars(): void
    {
        $this->priced(['title' => 'Regular Cleaning']);
        PriceExtra::create(['name' => 'Windows', 'duration_minutes' => 45]);

        $this->actingAs($this->editor())->get('/admin/prices')->assertInertia(fn (Assert $page) => $page
            ->component('admin/prices/index')
            ->where('settings.public', false)
            ->where('extras.0.duration_minutes', 45)
            ->missing('extras.0.price')
            ->where('services.0.title', 'Regular Cleaning')
            ->where('services.0.hourly_rate', 40)
            ->where('services.0.min_minutes', 120)
            // The price for the minimum, worked out when it has none of its own.
            ->where('services.0.price_from', 80)
            ->where('services.0.booking_fee', 25));
    }

    public function test_service_rates_are_saved_in_cents(): void
    {
        $service = $this->priced();
        $payload = [
            'slug' => $service->slug, 'title' => $service->title, 'short_title' => $service->short_title, 'heading' => $service->heading,
            'tag' => $service->tag, 'summary' => $service->summary, 'cta' => $service->cta, 'icon' => $service->icon->value,
            'asks_frequency' => true, 'highlights' => ['One'], 'checklist' => [], 'faq_ids' => [], 'is_published' => true,
            'hourly_rate' => '60', 'min_minutes' => 180, 'price_from' => '260.50', 'booking_fee' => null,
        ];

        $this->actingAs($this->editor())->put("/admin/services/{$service->id}", $payload)->assertSessionHasNoErrors();

        $service->refresh();
        $this->assertSame([6000, 180, 26050, 0], [$service->hourly_rate, $service->min_minutes, $service->price_from, $service->booking_fee]);

        // $0 would read "From $0": empty is how "no price" is said. Minimums go in half hours.
        $this->actingAs($this->editor())->put("/admin/services/{$service->id}", [...$payload, 'hourly_rate' => '0'])->assertSessionHasErrors('hourly_rate');
        $this->actingAs($this->editor())->put("/admin/services/{$service->id}", [...$payload, 'min_minutes' => 100])->assertSessionHasErrors('min_minutes');
        $this->actingAs($this->editor())->put("/admin/services/{$service->id}", [...$payload, 'min_minutes' => null])->assertSessionHasErrors('min_minutes');
    }

    public function test_faqs_can_show_on_the_prices_page(): void
    {
        Faq::factory()->create(['question' => 'Do prices include GST?', 'show_on_prices' => true]);
        Faq::factory()->create(['question' => 'Home only', 'show_on_prices' => false]);

        $this->assertSame(['Do prices include GST?'], array_column(app(FaqRepository::class)->forPrices(), 'question'));
    }
}
