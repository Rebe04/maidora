<?php

namespace Tests\Feature\Inbox;

use App\Enums\ApplicationStatus;
use App\Enums\MessageStatus;
use App\Enums\QuoteStatus;
use App\Models\ContactMessage;
use App\Models\JobApplication;
use App\Models\Note;
use App\Models\QuoteRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InboxModelsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_statuses_are_cast_to_their_enums(): void
    {
        $this->assertSame(QuoteStatus::New, QuoteRequest::factory()->create()->fresh()->status);
        $this->assertSame(MessageStatus::New, ContactMessage::factory()->create()->fresh()->status);
        $this->assertSame(ApplicationStatus::New, JobApplication::factory()->create()->fresh()->status);
    }

    public function test_notes_are_stored_under_short_type_names_and_deleted_with_their_record(): void
    {
        $quote = QuoteRequest::factory()->create();
        $note = $quote->notes()->create(['body' => 'Called, left a voicemail.', 'user_id' => $this->owner()->id]);
        $message = ContactMessage::factory()->create();
        $message->notes()->create(['body' => 'Replied by phone.']);

        $this->assertDatabaseHas('notes', ['id' => $note->id, 'notable_type' => 'quote']);

        $quote->delete();

        $this->assertModelMissing($note);
        $this->assertSame(1, Note::count());
    }

    public function test_pruning_old_applications_also_deletes_their_notes(): void
    {
        $old = JobApplication::factory()->create(['created_at' => now()->subMonths(JobApplication::retentionMonths() + 1)]);
        $old->notes()->create(['body' => 'Strong candidate.']);
        $recent = JobApplication::factory()->create();
        $recent->notes()->create(['body' => 'Interview on Monday.']);

        Artisan::call('model:prune', ['--model' => [JobApplication::class]]);

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertSame(['Interview on Monday.'], Note::pluck('body')->all());
    }

    public function test_the_status_change_time_is_recorded_on_creation_and_status_changes_only(): void
    {
        $quote = QuoteRequest::factory()->create();
        $created = $quote->fresh()->status_changed_at;
        $this->assertTrue($created->isSameMinute(now()));

        $this->travelTo(now()->addDay());
        $quote->update(['estimated_value' => 18000]);
        $this->assertTrue($quote->fresh()->status_changed_at->equalTo($created));

        $quote->update(['status' => QuoteStatus::Contacted]);
        $this->assertTrue($quote->fresh()->status_changed_at->isSameMinute(now()));
    }

    public function test_a_quote_keeps_the_utm_parameters_of_the_page_it_was_sent_from(): void
    {
        Mail::fake();

        $this->from('/regular-cleaning?utm_source=google&utm_medium=cpc&utm_campaign=spring&gclid=abc&utm_term=')
            ->post('/quote', [
                'service' => QuoteRequest::UNSURE,
                'suburb' => 'Norwood',
                'name' => 'Ana Smith',
                'email' => 'ana@example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'spring'],
            QuoteRequest::sole()->utm,
        );
    }

    public function test_a_referer_without_utm_parameters_stores_none(): void
    {
        $this->assertNull(QuoteRequest::utmFrom('https://maidora.com.au/prices?page=2'));
        $this->assertNull(QuoteRequest::utmFrom(null));
        $this->assertNull(QuoteRequest::utmFrom('https://maidora.com.au/?utm_source[]=x'));
    }
}
