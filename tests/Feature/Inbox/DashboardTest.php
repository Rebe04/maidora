<?php

namespace Tests\Feature\Inbox;

use App\Enums\ApplicationStatus;
use App\Enums\MessageStatus;
use App\Enums\QuoteStatus;
use App\Models\ContactMessage;
use App\Models\JobApplication;
use App\Models\QuoteRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_the_dashboard_counts_whats_new_in_every_inbox(): void
    {
        QuoteRequest::factory()->count(2)->create();
        QuoteRequest::factory()->create(['status' => QuoteStatus::Contacted]);
        ContactMessage::factory()->create();
        ContactMessage::factory()->create(['status' => MessageStatus::Replied]);
        JobApplication::factory()->create();
        JobApplication::factory()->create(['status' => ApplicationStatus::Hired]);

        $this->actingAs($this->editor())->get('/admin')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/dashboard')
                ->where('stats.newQuotes', 2)
                ->where('stats.newMessages', 1)
                ->where('stats.newApplications', 1)
                ->has('recent', 7)
                ->where('pipeline.0.status', 'new')
                ->where('pipeline.0.count', 2)
                ->has('pipeline', 5));
    }

    public function test_the_trend_covers_thirty_days_with_empty_days_at_zero(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 22)->setTime(15, 0));
        QuoteRequest::factory()->count(2)->create(['created_at' => now()->subDays(3)]);
        QuoteRequest::factory()->create(['created_at' => now()]);
        QuoteRequest::factory()->create(['created_at' => now()->subDays(40)]);
        QuoteRequest::factory()->create(['created_at' => now(), 'status' => QuoteStatus::Spam]);

        $trend = $this->actingAs($this->editor())->get('/admin')->viewData('page')['props']['trend'];

        $this->assertCount(30, $trend);
        $this->assertSame('2026-09-23', $trend[0]['date']);
        $this->assertSame(['date' => '2026-10-22', 'count' => 1], $trend[29]);
        $this->assertSame(['date' => '2026-10-19', 'count' => 2], $trend[26]);
        $this->assertSame(3, array_sum(array_column($trend, 'count')));
    }

    public function test_won_this_month_only_adds_requests_won_this_month(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 22));
        QuoteRequest::factory()->create(['estimated_value' => 18000])->update(['status' => QuoteStatus::Won]);
        QuoteRequest::factory()->create(['estimated_value' => 9900])->update(['status' => QuoteStatus::Won]);
        $lastMonth = QuoteRequest::factory()->create(['estimated_value' => 50000, 'status' => QuoteStatus::Won]);
        $lastMonth->forceFill(['status_changed_at' => now()->subMonth()])->saveQuietly();
        QuoteRequest::factory()->create(['estimated_value' => 20000, 'status' => QuoteStatus::Quoted]);

        $this->actingAs($this->editor())->get('/admin')
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.wonThisMonth', 27900)
                ->where('stats.wonCountThisMonth', 2)
                ->where('stats.openValue', 20000));
    }
}
