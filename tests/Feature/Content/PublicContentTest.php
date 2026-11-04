<?php

namespace Tests\Feature\Content;

use App\Models\Faq;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\ServiceArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicContentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_home_lists_only_published_services_in_order(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['sort_order' => -1]);
        Service::firstWhere('slug', 'move-in-move-out-cleaning-adelaide')->update(['is_published' => false]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('services', 3)
            ->where('services.0.slug', 'event-cleaning-adelaide')
            ->where('services.0.shortTitle', 'Event cleaning')
            ->where('services.0.icon', 'party-popper')
            ->where('services.0.asksFrequency', false)
            ->where('services.1.asksFrequency', true)
            ->missing('services.0.faqs'));
    }

    public function test_home_receives_the_serviced_suburbs_for_the_checker(): void
    {
        ServiceArea::query()->delete();
        ServiceArea::create(['suburb' => 'Norwood', 'postcode' => '5067', 'region' => 'east']);
        ServiceArea::create(['suburb' => 'Glenelg', 'postcode' => '5045', 'region' => 'west']);
        ServiceArea::create(['suburb' => 'Paused', 'postcode' => '5000', 'region' => 'central', 'is_serviced' => false]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('areas', 2)
            ->where('areas.0', ['suburb' => 'Glenelg', 'postcode' => '5045', 'region' => 'west'])
            ->where('areas.1.suburb', 'Norwood'));
    }

    public function test_home_faqs_are_published_home_faqs_in_order(): void
    {
        Faq::firstWhere('question', 'How much does house cleaning cost in Adelaide?')->update(['show_on_home' => false]);
        Faq::firstWhere('question', 'Can I book weekly or fortnightly cleaning?')->update(['is_published' => false]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('faqs', 7)
            ->where('faqs.0.question', 'Can I arrange only one cleaning appointment?'));
    }

    public function test_service_page_faqs_follow_the_chosen_order(): void
    {
        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page
            ->component('service')
            ->where('faqs.0.question', 'Can Maidora clean before or after an event?')
            ->where('faqs.1.question', 'How much does house cleaning cost in Adelaide?')
            ->missing('service.faqs'));
    }

    public function test_unknown_and_unpublished_services_are_not_found(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['is_published' => false]);

        $this->get('/event-cleaning-adelaide')->assertNotFound();
        $this->get('/no-such-service')->assertNotFound();
    }

    public function test_an_old_slug_redirects_permanently_to_the_new_one(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['slug' => 'party-cleaning-adelaide']);

        $this->get('/event-cleaning-adelaide')->assertRedirect('/party-cleaning-adelaide')->assertStatus(301);
        $this->get('/party-cleaning-adelaide')->assertOk();
    }

    public function test_edits_show_up_on_the_site_immediately(): void
    {
        $this->get('/regular-house-cleaning-adelaide'); // warm the cache

        Service::firstWhere('slug', 'regular-house-cleaning-adelaide')->update(['heading' => 'Weekly Cleaning in Adelaide']);

        $this->get('/regular-house-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page->where('service.heading', 'Weekly Cleaning in Adelaide'));
    }

    public function test_structured_data_lists_published_services(): void
    {
        $this->get('/')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('/move-in-move-out-cleaning-adelaide', false);
    }

    public function test_quote_accepts_published_services_and_unsure_only(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['is_published' => false]);
        $base = ['suburb' => 'Norwood', 'name' => 'Sam', 'email' => 'sam@example.com'];

        $this->from('/')->post('/quote', [...$base, 'service' => 'unsure'])->assertSessionHasNoErrors();
        $this->from('/')->post('/quote', [...$base, 'service' => 'once-off-cleaning-adelaide'])->assertSessionHasNoErrors();
        $this->from('/')->post('/quote', [...$base, 'service' => 'event-cleaning-adelaide'])->assertSessionHasErrors('service');
    }

    public function test_quote_label_uses_the_service_title(): void
    {
        $quote = QuoteRequest::factory()->create(['service' => 'once-off-cleaning-adelaide']);

        $this->assertSame('Once-Off House Cleaning', $quote->serviceLabel());
        $this->assertSame('Not sure yet', QuoteRequest::factory()->create(['service' => 'unsure'])->serviceLabel());
    }

    public function test_other_top_level_routes_still_win(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/dashboard')->assertRedirect('/admin');
    }
}
