<?php

namespace Tests\Feature\Inbox;

use App\Mail\ContactMessageReceived;
use App\Mail\JobApplicationReceived;
use App\Mail\QuoteRequested;
use App\Models\JobApplication;
use App\Models\QuoteRequest;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FormSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'quote' => ['recipients' => '', 'confirmation' => true, 'ask_date' => true, 'ask_priorities' => true, 'phone_required' => false, 'lead_days' => 0],
            'message' => ['recipients' => '', 'confirmation' => true],
            'application' => ['recipients' => '', 'confirmation' => true, 'retention_months' => 12],
        ], $overrides);
    }

    /** @return array<string, string> */
    private function quote(array $overrides = []): array
    {
        return [
            'service' => QuoteRequest::UNSURE,
            'suburb' => 'Norwood',
            'name' => 'Ana Smith',
            'email' => 'ana@example.com',
            ...$overrides,
        ];
    }

    public function test_only_the_owner_manages_form_settings(): void
    {
        $this->actingAs($this->editor())->get('/admin/forms')->assertForbidden();
        $this->actingAs($this->editor())->put('/admin/forms', $this->payload())->assertForbidden();

        $this->actingAs($this->owner())->get('/admin/forms')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/forms')
                ->where('forms.quote.ask_date', true)
                ->where('forms.application.retention_months', 12)
                ->where('retentionOptions', [6, 12, 24]));
    }

    public function test_settings_are_saved_with_recipients_split_into_a_list(): void
    {
        $this->actingAs($this->owner())->put('/admin/forms', $this->payload([
            'quote' => ['recipients' => "sales@maidora.com.au, ops@maidora.com.au\nowner@maidora.com.au", 'phone_required' => true, 'lead_days' => 2, 'extra' => 'ignored'],
            'application' => ['confirmation' => false, 'retention_months' => 6],
        ]))->assertSessionHasNoErrors()->assertSessionHas('success');

        $forms = Settings::forms();
        $this->assertSame(['sales@maidora.com.au', 'ops@maidora.com.au', 'owner@maidora.com.au'], $forms['quote']['recipients']);
        $this->assertTrue($forms['quote']['phone_required']);
        $this->assertSame(2, $forms['quote']['lead_days']);
        $this->assertArrayNotHasKey('extra', $forms['quote']);
        $this->assertNull(Settings::get('forms.quote.extra'));
        $this->assertFalse($forms['application']['confirmation']);
        $this->assertSame(6, $forms['application']['retention_months']);
        $this->assertSame([], $forms['message']['recipients']);
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $this->actingAs($this->owner())->put('/admin/forms', $this->payload([
            'quote' => ['recipients' => 'not-an-email, a@b.co, a@b.co', 'lead_days' => 30, 'confirmation' => 'maybe'],
            'message' => ['recipients' => 'a@x.co,b@x.co,c@x.co,d@x.co,e@x.co,f@x.co'],
            'application' => ['retention_months' => 18],
        ]))->assertSessionHasErrors([
            'quote.recipients.0', 'quote.recipients.2', 'quote.lead_days', 'quote.confirmation',
            'message.recipients', 'application.retention_months',
        ]);
    }

    public function test_each_form_notifies_its_own_recipients_or_the_business_address(): void
    {
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        Settings::set(['business.notification_email' => 'owner@maidora.com.au', 'forms.quote.recipients' => ['sales@maidora.com.au', 'ops@maidora.com.au']]);

        $this->post('/quote', $this->quote())->assertSessionHasNoErrors();
        $this->post('/contact', ['name' => 'Ana', 'email' => 'ana@example.com', 'topic' => 'Feedback', 'message' => 'Lovely job.'])->assertSessionHasNoErrors();

        Mail::assertQueued(QuoteRequested::class, fn ($mail) => $mail->hasTo('sales@maidora.com.au') && $mail->hasTo('ops@maidora.com.au') && ! $mail->hasTo('owner@maidora.com.au'));
        Mail::assertQueued(ContactMessageReceived::class, fn ($mail) => $mail->hasTo('owner@maidora.com.au'));
        Mail::assertNotQueued(JobApplicationReceived::class);
    }

    public function test_a_malformed_payload_is_rejected_not_an_error(): void
    {
        $this->actingAs($this->owner())->put('/admin/forms', [...$this->payload(), 'quote' => 'x'])
            ->assertSessionHasErrors(['quote.confirmation']);
    }

    public function test_the_page_says_how_many_applications_a_shorter_period_would_delete(): void
    {
        JobApplication::factory()->create(['created_at' => now()->subMonths(8)]);
        JobApplication::factory()->create(['created_at' => now()->subMonths(13)]);

        $this->actingAs($this->owner())->get('/admin/forms')
            ->assertInertia(fn (Assert $page) => $page->where('retentionImpact.6', 2)->where('retentionImpact.12', 1)->where('retentionImpact.24', 0));
    }

    public function test_the_phone_can_be_made_required(): void
    {
        Mail::fake();
        Settings::set(['forms.quote.phone_required' => true]);

        $this->post('/quote', $this->quote())->assertSessionHasErrors(['phone' => 'Add a phone number so we can call you about your quote.']);
        $this->post('/quote', $this->quote(['phone' => '0412 345 678']))->assertSessionHasNoErrors();
    }

    public function test_the_preferred_date_respects_the_notice_period(): void
    {
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        Settings::set(['forms.quote.lead_days' => 2]);

        $this->post('/quote', $this->quote(['preferred_date' => now()->addDay()->toDateString()]))->assertSessionHasErrors('preferred_date');
        $this->post('/quote', $this->quote(['preferred_date' => now()->addDays(2)->toDateString()]))->assertSessionHasNoErrors();
    }

    public function test_fields_switched_off_are_ignored(): void
    {
        Mail::fake();
        Settings::set(['forms.quote.ask_date' => false, 'forms.quote.ask_priorities' => false]);

        $this->post('/quote', $this->quote(['preferred_date' => '2000-01-01', 'priorities' => 'ignored']))->assertSessionHasNoErrors();

        $quote = QuoteRequest::sole();
        $this->assertNull($quote->preferred_date);
        $this->assertNull($quote->priorities);
    }

    public function test_the_public_pages_receive_the_quote_form_options(): void
    {
        Settings::set(['forms.quote.ask_date' => false, 'forms.quote.lead_days' => 3]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('quoteForm.askDate', false)
            ->where('quoteForm.leadDays', 3)
            ->where('quoteForm.phoneRequired', false)
            ->where('quoteForm.minDate', now()->addDays(3)->toDateString()));
    }

    public function test_pruning_follows_the_retention_setting(): void
    {
        Settings::set(['forms.application.retention_months' => 6]);
        $old = JobApplication::factory()->create(['created_at' => now()->subMonths(7)]);
        $recent = JobApplication::factory()->create(['created_at' => now()->subMonths(5)]);

        Artisan::call('model:prune', ['--model' => [JobApplication::class]]);

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }
}
