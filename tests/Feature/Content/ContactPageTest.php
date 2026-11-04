<?php

namespace Tests\Feature\Content;

use App\Mail\ContactMessageReceived;
use App\Mail\MessageReceivedConfirmation;
use App\Models\ContactMessage;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContactPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function message(array $overrides = []): array
    {
        return [
            'name' => 'Sam Taylor',
            'email' => 'sam@example.com',
            'phone' => '0400 000 000',
            'topic' => 'Feedback',
            'message' => 'The team did a lovely job last week.',
            ...$overrides,
        ];
    }

    public function test_contact_page_renders_with_its_topics_and_the_business_contact(): void
    {
        $this->get('/contact')
            ->assertOk()
            ->assertSee('<title inertia>Contact Maidora | House Cleaning Adelaide</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('contact')
                ->has('content.form.topics', 5)
                ->has('contact')
                ->has('services'));
    }

    public function test_a_message_is_saved_and_emailed_to_the_notification_address(): void
    {
        Mail::fake();
        config(['maidora.quote_recipient' => 'hello@example.com']);

        $this->from('/contact')
            ->post('/contact', $this->message())
            ->assertRedirect('/contact')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'sam@example.com',
            'topic' => 'Feedback',
            'status' => 'new',
            'source_url' => '/contact',
        ]);

        Mail::assertQueued(ContactMessageReceived::class, fn (ContactMessageReceived $mail) => $mail->hasTo('hello@example.com')
            && $mail->hasReplyTo('sam@example.com')
            && $mail->contactMessage->topic === 'Feedback');
    }

    public function test_the_email_lists_the_message(): void
    {
        Mail::fake();
        $this->post('/contact', $this->message());

        $mail = new ContactMessageReceived(ContactMessage::sole());

        $mail->assertSeeInText('Sam Taylor');
        $mail->assertSeeInText('The team did a lovely job last week.');
        $mail->assertHasSubject('New message: Feedback');
    }

    public function test_the_plain_text_email_keeps_apostrophes_and_ampersands(): void
    {
        Mail::fake();
        $this->post('/contact', $this->message(['name' => "Pat O'Brien", 'message' => "Can we move Tom & Jerry's clean to <Friday>?"]));

        $mail = new ContactMessageReceived(ContactMessage::sole());

        $mail->assertSeeInText("Pat O'Brien");
        $mail->assertSeeInText("Can we move Tom & Jerry's clean to <Friday>?");
        $mail->assertDontSeeInText('&amp;');
        $mail->assertDontSeeInText('&#039;');
    }

    public function test_without_a_notification_address_the_message_is_still_saved(): void
    {
        Mail::fake();
        config(['maidora.quote_recipient' => null]);

        $this->post('/contact', $this->message())->assertSessionHasNoErrors();

        $this->assertDatabaseCount('contact_messages', 1);
        // Nobody on the team to tell; the sender still gets their confirmation.
        Mail::assertNotQueued(ContactMessageReceived::class);
        Mail::assertQueued(MessageReceivedConfirmation::class);
    }

    public function test_the_topic_must_be_one_the_published_page_offers(): void
    {
        Mail::fake();
        $this->post('/contact', $this->message(['topic' => 'Free cleaning please']))->assertSessionHasErrors('topic');

        $page = Page::forKey('contact');
        $content = $page->content;
        $content['form']['topics'] = ['Bookings', 'Other'];
        $page->update(['content' => $content]);

        $this->post('/contact', $this->message(['topic' => 'Feedback']))->assertSessionHasErrors('topic');
        $this->post('/contact', $this->message(['topic' => 'Bookings']))->assertSessionHasNoErrors();
    }

    public function test_required_fields_are_validated(): void
    {
        $this->post('/contact', [])->assertSessionHasErrors(['name', 'email', 'topic', 'message']);
        $this->post('/contact', $this->message(['email' => 'not-an-email', 'message' => str_repeat('a', 3001)]))
            ->assertSessionHasErrors(['email', 'message']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_honeypot_blocks_bots(): void
    {
        Mail::fake();

        $this->post('/contact', $this->message(['website' => 'https://spam.example']))->assertSessionHasErrors('website');

        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_sending_is_rate_limited(): void
    {
        Mail::fake();

        foreach (range(1, 5) as $attempt) {
            $this->post('/contact', $this->message())->assertRedirect();
        }

        $this->post('/contact', $this->message())->assertTooManyRequests();
        $this->assertDatabaseCount('contact_messages', 5);
    }

    public function test_the_editor_opens_and_publishing_requires_a_topic(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->get('/admin/pages/contact')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'contact')
            ->has('pending', 1));

        $this->actingAs($editor)->get('/admin/pages/contact/preview')->assertInertia(fn (Assert $page) => $page
            ->component('contact')
            ->where('preview', true));

        $content = Page::forKey('contact')->content;
        $content['form']['topics'] = [];

        $this->actingAs($editor)->post('/admin/pages/contact/publish', ['content' => $content])->assertSessionHasErrors('content.form.topics');
        // A draft may be half-finished.
        $this->actingAs($editor)->put('/admin/pages/contact/draft', ['content' => $content])->assertSessionHasNoErrors();
    }

    public function test_topics_must_be_distinct_and_at_most_eight(): void
    {
        $editor = $this->editor();
        $content = Page::forKey('contact')->content;

        $content['form']['topics'] = ['Bookings', 'Bookings'];
        $this->actingAs($editor)->post('/admin/pages/contact/publish', ['content' => $content])->assertSessionHasErrors('content.form.topics.1');

        $content['form']['topics'] = array_map(fn (int $n) => "Topic {$n}", range(1, 9));
        $this->actingAs($editor)->post('/admin/pages/contact/publish', ['content' => $content])->assertSessionHasErrors('content.form.topics');

        $content['form']['topics'] = [str_repeat('a', 81)];
        $this->actingAs($editor)->post('/admin/pages/contact/publish', ['content' => $content])->assertSessionHasErrors('content.form.topics.0');
    }
}
