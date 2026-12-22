<?php

namespace Tests\Feature\Inbox;

use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuoteInboxTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_only_the_team_sees_the_quotes_inbox(): void
    {
        $quote = QuoteRequest::factory()->create();

        $this->get('/admin/quotes')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role' => null]))->get('/admin/quotes')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => null]))->get("/admin/quotes/{$quote->id}")->assertForbidden();
        $this->actingAs($this->editor())->get('/admin/quotes')->assertOk();
    }

    public function test_the_list_filters_by_status_service_assignee_and_search(): void
    {
        $editor = $this->editor();
        QuoteRequest::factory()->create(['name' => 'Ana Smith', 'email' => 'ana@example.com', 'suburb' => 'Norwood', 'status' => QuoteStatus::Contacted, 'assigned_to' => $editor->id]);
        QuoteRequest::factory()->create(['name' => 'Ben Jones', 'email' => 'ben@example.com', 'suburb' => 'Glenelg', 'service' => 'regular-cleaning']);
        QuoteRequest::factory()->create(['name' => '100% Clean_Co', 'email' => 'clean@example.com', 'suburb' => 'Unley']);

        // Fixed emails: search also matches email, and a random one could contain "glen".
        $names = fn (string $query) => collect($this->actingAs($editor)->get("/admin/quotes?view=list&{$query}")->viewData('page')['props']['quotes']['data'])->pluck('name')->all();

        $this->assertSame(['Ana Smith'], $names('status=contacted'));
        $this->assertSame(['Ben Jones'], $names('service=regular-cleaning'));
        $this->assertSame(['Ana Smith'], $names('assigned=me'));
        $this->assertEqualsCanonicalizing(['Ben Jones', '100% Clean_Co'], $names('assigned=none'));
        $this->assertSame(['Ben Jones'], $names('search=glen'));
        // LIKE wildcards in the search are literal.
        $this->assertSame(['100% Clean_Co'], $names('search=0%25'));
        $this->assertSame([], $names('search=n_s'));
        // Unknown filter values are ignored.
        $this->assertCount(3, $names('status=bogus&assigned=someone'));
    }

    public function test_the_inbox_page_has_counts_and_remembers_the_board_view(): void
    {
        QuoteRequest::factory()->count(2)->create();
        QuoteRequest::factory()->create(['status' => QuoteStatus::Won]);
        QuoteRequest::factory()->create(['status' => QuoteStatus::Spam]);
        $editor = $this->editor();

        $this->actingAs($editor)->get('/admin/quotes?view=board')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/quotes/index')
                ->where('view', 'board')
                ->where('counts.all', 4)
                ->where('counts.new', 2)
                ->where('counts.spam', 1)
                // Spam has no column.
                ->has('board', 5)
                ->where('board.0.status', 'new')
                ->has('board.0.items', 2)
                ->where('board.3.total', 1)
                ->missing('quotes'));

        $this->actingAs($editor)->get('/admin/quotes')
            ->assertInertia(fn (Assert $page) => $page->where('view', 'board'));
    }

    public function test_a_quote_page_shows_everything_but_unsafe_source_urls(): void
    {
        $quote = QuoteRequest::factory()->create(['source_url' => 'javascript:alert(1)', 'utm' => ['utm_source' => 'google']]);
        $quote->notes()->create(['body' => 'Called once.', 'user_id' => $this->owner()->id]);

        $this->actingAs($this->editor())->get("/admin/quotes/{$quote->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/quotes/show')
                ->where('quote.name', $quote->name)
                ->where('quote.sourceUrl', null)
                ->where('quote.utm.utm_source', 'google')
                ->where('quote.notesCount', 1)
                ->has('notes', 1)
                ->where('notes.0.body', 'Called once.')
                ->has('statuses', 6)
                ->has('team'));
    }

    public function test_the_team_updates_status_value_and_assignee(): void
    {
        $quote = QuoteRequest::factory()->create();
        $editor = $this->editor();

        $this->actingAs($editor)->patch("/admin/quotes/{$quote->id}", ['status' => 'quoted'])
            ->assertSessionHas('success', 'Moved to Quoted.');
        $this->actingAs($editor)->patch("/admin/quotes/{$quote->id}", ['estimated_value' => '189.5', 'assigned_to' => $editor->id])
            ->assertSessionHasNoErrors();

        $quote->refresh();
        $this->assertSame(QuoteStatus::Quoted, $quote->status);
        $this->assertSame(18950, $quote->estimated_value);
        $this->assertSame($editor->id, $quote->assigned_to);

        $this->actingAs($editor)->patch("/admin/quotes/{$quote->id}", ['estimated_value' => null, 'assigned_to' => null]);
        $this->assertNull($quote->fresh()->estimated_value);
        $this->assertNull($quote->fresh()->assigned_to);
    }

    public function test_invalid_updates_are_rejected(): void
    {
        $quote = QuoteRequest::factory()->create();
        $outsider = User::factory()->create(['role' => null]);

        $this->actingAs($this->editor())->patch("/admin/quotes/{$quote->id}", [
            'status' => 'archived',
            'estimated_value' => -5,
            'assigned_to' => $outsider->id,
        ])->assertSessionHasErrors(['status', 'estimated_value', 'assigned_to']);
    }

    public function test_only_the_owner_deletes_a_quote(): void
    {
        $quote = QuoteRequest::factory()->create();

        $this->actingAs($this->editor())->delete("/admin/quotes/{$quote->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/quotes/{$quote->id}")->assertRedirect('/admin/quotes');
        $this->assertModelMissing($quote);
    }

    public function test_the_csv_export_follows_the_filters_and_defuses_formulas(): void
    {
        QuoteRequest::factory()->create(['name' => '=HYPERLINK("http://evil")', 'phone' => '+61 412 345 678', 'suburb' => 'Norwood', 'estimated_value' => 21000, 'status' => QuoteStatus::Won]);
        QuoteRequest::factory()->create(['name' => 'Ben Jones', 'suburb' => 'Glenelg']);

        $response = $this->actingAs($this->editor())->get('/admin/quotes/export?status=won');
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $lines = array_map('str_getcsv', array_filter(explode("\n", trim(substr($response->streamedContent(), 3)))));

        $this->assertSame('Received', $lines[0][0]);
        $this->assertCount(2, $lines);
        $this->assertSame('\'=HYPERLINK("http://evil")', $lines[1][1]);
        $this->assertSame('210.00', $lines[1][12]);
        // A plain phone number is not mistaken for a formula.
        $this->assertSame('+61 412 345 678', $lines[1][3]);
        $this->assertSame('Won', $lines[1][11]);
    }

    public function test_menu_badges_count_new_items_inside_the_panel_only(): void
    {
        QuoteRequest::factory()->count(2)->create();
        QuoteRequest::factory()->create(['status' => QuoteStatus::Contacted]);
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->actingAs($owner)->get('/admin')
            ->assertInertia(fn (Assert $page) => $page->where('inbox.quotes', 2)->where('inbox.messages', 0));
        $this->actingAs($owner)->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('inbox', null));
    }
}
