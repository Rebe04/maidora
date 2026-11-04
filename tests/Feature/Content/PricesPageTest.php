<?php

namespace Tests\Feature\Content;

use App\Models\Faq;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Support\ContentCache;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PricesPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    /** The seeded regular clean ($40 an hour, 2-hour minimum, $25 booking fee), with an extra. */
    private function priceFirstService(): Service
    {
        PriceExtra::create(['name' => 'Inside the oven', 'duration_minutes' => 30, 'unit' => 'per oven']);

        return Service::published()->ordered()->first();
    }

    public function test_while_prices_are_hidden_the_page_has_no_amounts(): void
    {
        $this->priceFirstService();

        $this->get('/prices')
            ->assertOk()
            ->assertSee('<title inertia>House Cleaning Prices Adelaide | Maidora Cleaning Services</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('prices')
                ->where('prices.visible', false)
                ->where('prices.services', [])
                ->where('prices.extras.0.name', 'Inside the oven')
                ->where('prices.extras.0.minutes', 30)
                ->where('content.hidden.title', 'A Price That Fits Your Home')
                ->has('blocks.quote'));
    }

    public function test_public_prices_give_the_estimator_its_table(): void
    {
        $service = $this->priceFirstService();
        Settings::set(['prices.public' => true, 'prices.weekly_discount' => 10]);
        ContentCache::flush();

        $this->get('/prices')->assertInertia(fn (Assert $page) => $page
            ->where('prices.visible', true)
            // Keyed by minutes and frequency, in cents without the booking fee: 3 hours is $80 + $40.
            ->where("prices.services.{$service->slug}.table.180|once", 12000)
            ->where("prices.services.{$service->slug}.table.180|weekly", 10800)
            ->where("prices.services.{$service->slug}.table.600|fortnightly", 40000)
            ->missing("prices.services.{$service->slug}.table.90|once")
            // The lowest price for the minimum hours.
            ->where("prices.services.{$service->slug}.from", 7200)
            ->where("prices.services.{$service->slug}.rateCard", '$40 per hour · 2-hour minimum · $25 booking fee on your first visit')
            ->where('prices.services.once-off-cleaning-adelaide.rateCard', '$260 for the first 3 hours, then $60 per hour')
            ->where('prices.services.once-off-cleaning-adelaide.table.210|once', 29000)
            ->missing('prices.services.once-off-cleaning-adelaide.table.180|weekly')
            ->where('prices.services.event-cleaning-adelaide.from', 29500)
            ->where('prices.discounts.weekly', 10)
            ->where('prices.extras.0.minutes', 30));
    }

    public function test_pricing_faqs_show_with_their_structured_data(): void
    {
        Faq::factory()->create(['question' => 'Do prices include GST?', 'answer' => 'Yes.', 'show_on_prices' => true]);

        $response = $this->get('/prices');

        $response->assertInertia(fn (Assert $page) => $page->where('faqs', [['question' => 'Do prices include GST?', 'answer' => 'Yes.']]));
        $response->assertSee('"@type":"FAQPage"', false);
    }

    public function test_the_editor_opens_the_prices_page(): void
    {
        $this->actingAs($this->editor())->get('/admin/pages/prices')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'prices')
            ->where('path', '/prices')
            ->has('pending', 1));

        $this->actingAs($this->editor())->get('/admin/pages/prices/preview')->assertInertia(fn (Assert $page) => $page->component('prices')->where('preview', true));
    }
}
