<?php

namespace Tests\Feature\Inbox;

use App\Mail\ApplicationReceivedConfirmation;
use App\Mail\ContactMessageReceived;
use App\Mail\JobApplicationReceived;
use App\Mail\MessageReceivedConfirmation;
use App\Mail\QuoteReceivedConfirmation;
use App\Mail\QuoteRequested;
use App\Models\ContactMessage;
use App\Models\JobApplication;
use App\Models\QuoteRequest;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BrandedEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_a_quote_request_emails_the_team_and_confirms_to_the_visitor(): void
    {
        Mail::fake();
        Settings::set(['business.notification_email' => 'owner@maidora.com.au']);

        $this->post('/quote', ['service' => QuoteRequest::UNSURE, 'suburb' => 'Norwood', 'name' => 'Ana Smith', 'email' => 'ana@example.com'])
            ->assertSessionHasNoErrors();

        Mail::assertQueued(QuoteRequested::class, fn ($mail) => $mail->hasTo('owner@maidora.com.au'));
        Mail::assertQueued(QuoteReceivedConfirmation::class, fn ($mail) => $mail->hasTo('ana@example.com'));
    }

    public function test_confirmations_can_be_switched_off_per_form(): void
    {
        Mail::fake();
        Settings::set(['forms.quote.confirmation' => false]);

        $this->post('/quote', ['service' => QuoteRequest::UNSURE, 'suburb' => 'Norwood', 'name' => 'Ana', 'email' => 'ana@example.com']);
        $this->post('/contact', ['name' => 'Ana', 'email' => 'ana@example.com', 'topic' => 'Feedback', 'message' => 'Lovely.']);

        Mail::assertNotQueued(QuoteReceivedConfirmation::class);
        Mail::assertQueued(MessageReceivedConfirmation::class);
    }

    public function test_the_team_emails_are_branded_link_to_the_admin_and_escape_visitor_text(): void
    {
        $quote = QuoteRequest::factory()->create(['name' => 'Tom & <b>Jerry</b>', 'priorities' => "Oven\n<script>alert(1)</script>", 'frequency' => 'fortnightly']);

        $mail = new QuoteRequested($quote);
        $mail->assertSeeInHtml('Open in Maidora admin');
        $mail->assertSeeInHtml(route('admin.quotes.show', $quote), false);
        $mail->assertSeeInHtml('Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;', false);
        $mail->assertDontSeeInHtml('<script>alert(1)</script>', false);
        $mail->assertSeeInHtml('Oven<br />', false);
        $mail->assertSeeInHtml('Fortnightly');
        // The plain-text part keeps the visitor's characters as they are.
        $mail->assertSeeInText('Tom & <b>Jerry</b>');

        $message = ContactMessage::factory()->create(['message' => 'Can you do <Friday>?']);
        (new ContactMessageReceived($message))
            ->assertSeeInHtml(route('admin.messages.show', $message), false)
            ->assertSeeInHtml('Can you do &lt;Friday&gt;?', false);

        $application = JobApplication::factory()->create(['cv_path' => 'applications/cv.pdf', 'cv_name' => 'cv.pdf']);
        (new JobApplicationReceived($application))
            ->assertSeeInHtml(route('admin.applications.show', $application), false)
            ->assertSeeInHtml('cv.pdf')
            ->assertSeeInText('Monday: morning');
    }

    public function test_the_confirmations_greet_by_first_name_and_reply_to_the_business(): void
    {
        Settings::set(['business.email' => 'hello@maidora.com.au', 'business.phone' => '0400 000 000', 'forms.application.retention_months' => 6]);

        $quote = QuoteRequest::factory()->create(['name' => 'Ana Smith']);
        $confirmation = new QuoteReceivedConfirmation($quote);
        $confirmation->assertHasReplyTo('hello@maidora.com.au');
        $confirmation->assertHasSubject('We’ve received your quote request');
        $confirmation->assertSeeInHtml('Thanks, Ana.');
        $confirmation->assertSeeInHtml('0400 000 000');
        $confirmation->assertDontSeeInHtml('Open in Maidora admin');

        (new MessageReceivedConfirmation(ContactMessage::factory()->create(['name' => 'Ben Jones', 'topic' => 'Feedback', 'message' => 'Hello there'])))
            ->assertSeeInText('Thanks, Ben.')
            ->assertSeeInText('Feedback');

        (new ApplicationReceivedConfirmation(JobApplication::factory()->create(['name' => 'Cleo Park'])))
            ->assertSeeInHtml('Thanks for applying, Cleo.')
            ->assertSeeInHtml('6 months')
            ->assertSeeInText('6 months');
    }

    public function test_confirmations_never_repeat_free_text_to_the_address_given(): void
    {
        // The address may belong to someone else: no links, messages or file names reach it.
        $message = ContactMessage::factory()->create(['name' => 'http://win.example', 'message' => 'Claim your prize at http://win.example']);
        (new MessageReceivedConfirmation($message))
            ->assertDontSeeInHtml('win.example')
            ->assertDontSeeInText('win.example')
            ->assertSeeInHtml('Thanks. Your message is on its way.');

        $quote = QuoteRequest::factory()->create(['suburb' => 'Visit evil.example', 'priorities' => 'Buy at evil.example']);
        (new QuoteReceivedConfirmation($quote))->assertDontSeeInHtml('evil.example')->assertDontSeeInText('evil.example');

        $application = JobApplication::factory()->create(['cv_path' => 'applications/x.pdf', 'cv_name' => 'evil.example.pdf']);
        (new ApplicationReceivedConfirmation($application))->assertDontSeeInHtml('evil.example')->assertSeeInHtml('Attached');
    }

    public function test_one_address_gets_at_most_three_confirmations_a_day(): void
    {
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);

        foreach (range(1, 4) as $attempt) {
            $this->post('/contact', ['name' => 'Ana', 'email' => 'Victim@Example.com', 'topic' => 'Feedback', 'message' => "Message {$attempt}"])->assertSessionHasNoErrors();
        }

        $this->assertSame(4, ContactMessage::count());
        Mail::assertQueued(MessageReceivedConfirmation::class, 3);
    }

    public function test_every_email_drops_its_job_when_the_record_was_deleted_before_sending(): void
    {
        $quote = QuoteRequest::factory()->create();
        $message = ContactMessage::factory()->create();
        $application = JobApplication::factory()->create();

        foreach ([
            new QuoteRequested($quote), new QuoteReceivedConfirmation($quote),
            new ContactMessageReceived($message), new MessageReceivedConfirmation($message),
            new JobApplicationReceived($application), new ApplicationReceivedConfirmation($application),
        ] as $mail) {
            $this->assertTrue($mail->deleteWhenMissingModels, $mail::class);
        }
    }
}
