<?php

namespace Tests\Feature;

use App\Mail\QuoteRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MarketingSiteTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_home_page_renders_with_seo_metadata(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title inertia>House Cleaning Adelaide | Maidora Cleaning Services</title>', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('HousekeepingService', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('home')
                ->has('services', 4)
                ->has('faqs', 9)
            );
    }

    public function test_each_service_page_renders(): void
    {
        foreach ([
            'regular-house-cleaning-adelaide',
            'once-off-cleaning-adelaide',
            'move-in-move-out-cleaning-adelaide',
            'event-cleaning-adelaide',
        ] as $slug) {
            $this->get("/{$slug}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('service')
                    ->where('service.slug', $slug)
                    ->has('faqs', 3)
                );
        }
    }

    public function test_quote_request_is_validated(): void
    {
        $this->from('/')
            ->post('/quote', [])
            ->assertRedirect('/')
            ->assertSessionHasErrors(['service', 'suburb', 'name', 'email']);
    }

    public function test_quote_request_is_stored_and_emailed(): void
    {
        Mail::fake();
        config(['maidora.quote_recipient' => 'quotes@example.com']);

        $this->from('/')
            ->post('/quote', [
                'service' => 'regular-house-cleaning-adelaide',
                'frequency' => 'fortnightly',
                'suburb' => 'Norwood',
                'bedrooms' => '3',
                'bathrooms' => '2',
                'priorities' => 'Kitchen and bathrooms first.',
                'name' => 'Sam Taylor',
                'email' => 'sam@example.com',
            ])
            ->assertRedirect('/')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('quote_requests', [
            'email' => 'sam@example.com',
            'suburb' => 'Norwood',
            'service' => 'regular-house-cleaning-adelaide',
            'status' => 'new',
        ]);

        Mail::assertQueued(QuoteRequested::class, fn (QuoteRequested $mail) => $mail->hasTo('quotes@example.com')
            && $mail->quote->suburb === 'Norwood'
            && $mail->hasReplyTo('sam@example.com'));
    }

    public function test_honeypot_blocks_bots(): void
    {
        Mail::fake();

        $this->from('/')
            ->post('/quote', [
                'service' => 'once-off-cleaning-adelaide',
                'suburb' => 'Glenelg',
                'name' => 'Bot',
                'email' => 'bot@example.com',
                'website' => 'https://spam.example',
            ])
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('quote_requests', 0);
        Mail::assertNothingOutgoing();
    }
}
