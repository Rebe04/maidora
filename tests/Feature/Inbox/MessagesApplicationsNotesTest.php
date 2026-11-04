<?php

namespace Tests\Feature\Inbox;

use App\Enums\ApplicationStatus;
use App\Enums\MessageStatus;
use App\Models\ContactMessage;
use App\Models\JobApplication;
use App\Models\Note;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MessagesApplicationsNotesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_only_the_team_sees_messages_and_applications(): void
    {
        $urls = ['/admin/messages', '/admin/applications', '/admin/messages/export', '/admin/applications/export'];

        // Guests first: `actingAs` keeps the user signed in for later requests.
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $outsider = User::factory()->create(['role' => null]);
        $editor = $this->editor();

        foreach ($urls as $url) {
            $this->actingAs($outsider)->get($url)->assertForbidden();
            $this->actingAs($editor)->get($url)->assertOk();
        }
    }

    public function test_messages_are_listed_filtered_and_marked(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'Ana Smith', 'message' => "Can you\n\nclean my oven?"]);
        ContactMessage::factory()->create(['name' => 'Ben Jones', 'status' => MessageStatus::Archived]);
        $editor = $this->editor();

        $this->actingAs($editor)->get('/admin/messages?status=new')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/messages/index')
                ->has('messages.data', 1)
                ->where('messages.data.0.excerpt', 'Can you clean my oven?')
                ->where('counts.all', 2)
                ->where('counts.archived', 1));
        $this->actingAs($editor)->get('/admin/messages?search=oven')
            ->assertInertia(fn (Assert $page) => $page->has('messages.data', 1));

        $this->actingAs($editor)->get("/admin/messages/{$message->id}")
            ->assertInertia(fn (Assert $page) => $page->component('admin/messages/show')->where('message.message', "Can you\n\nclean my oven?"));

        $this->actingAs($editor)->patch("/admin/messages/{$message->id}", ['status' => 'replied'])->assertSessionHas('success', 'Marked as Replied.');
        $this->assertSame(MessageStatus::Replied, $message->fresh()->status);
        $this->actingAs($editor)->patch("/admin/messages/{$message->id}", ['status' => 'won'])->assertSessionHasErrors('status');
    }

    public function test_an_application_page_links_its_cv_through_a_short_signed_url(): void
    {
        Storage::fake(JobApplication::CV_DISK);
        $path = UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')->store('applications', JobApplication::CV_DISK);
        $application = JobApplication::factory()->create(['cv_path' => $path, 'cv_name' => 'Ana Smith CV.pdf', 'availability' => ['wed' => ['pm'], 'mon' => ['am']]]);
        $editor = $this->editor();

        $page = $this->actingAs($editor)->get("/admin/applications/{$application->id}")->viewData('page')['props'];

        $this->assertSame('Ana Smith CV.pdf', $page['application']['cv']['name']);
        $this->assertSame(['mon' => ['am'], 'wed' => ['pm']], $page['application']['availability']);
        $this->assertSame($application->created_at->addMonths(12)->toDateString(), $page['application']['deletesOn']);
        $this->actingAs($editor)->get($page['application']['cv']['url'])->assertOk()->assertDownload('Ana Smith CV.pdf');

        $this->travel(31)->minutes();
        $this->actingAs($editor)->get($page['application']['cv']['url'])->assertForbidden();
    }

    public function test_applications_move_through_the_hiring_steps_and_deleting_one_removes_its_cv(): void
    {
        Storage::fake(JobApplication::CV_DISK);
        $path = UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')->store('applications', JobApplication::CV_DISK);
        $application = JobApplication::factory()->create(['cv_path' => $path]);

        $this->actingAs($this->editor())->patch("/admin/applications/{$application->id}", ['status' => 'interview'])->assertSessionHasNoErrors();
        $this->assertSame(ApplicationStatus::Interview, $application->fresh()->status);

        $this->actingAs($this->editor())->delete("/admin/applications/{$application->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/applications/{$application->id}")->assertRedirect('/admin/applications');
        $this->assertModelMissing($application);
        Storage::disk(JobApplication::CV_DISK)->assertMissing($path);
    }

    public function test_the_application_export_has_no_cv_links(): void
    {
        JobApplication::factory()->create(['name' => '@SUM(A1)', 'cv_path' => 'applications/x.pdf']);

        $csv = $this->actingAs($this->editor())->get('/admin/applications/export')->streamedContent();

        $this->assertStringContainsString("'@SUM(A1)", $csv);
        $this->assertStringNotContainsString('applications/x.pdf', $csv);
        $this->assertStringContainsString('Monday: morning; Wednesday: morning, afternoon', $csv);
    }

    public function test_the_team_adds_notes_to_any_inbox_item(): void
    {
        $editor = $this->editor();
        $quote = QuoteRequest::factory()->create();
        $message = ContactMessage::factory()->create();
        $application = JobApplication::factory()->create();

        $this->actingAs($editor)->post("/admin/quotes/{$quote->id}/notes", ['body' => '  Rang, will call back.  '])->assertSessionHas('success');
        $this->actingAs($editor)->post("/admin/messages/{$message->id}/notes", ['body' => 'Replied.']);
        $this->actingAs($editor)->post("/admin/applications/{$application->id}/notes", ['body' => 'Good fit.']);

        $this->assertSame('Rang, will call back.', $quote->notes()->sole()->body);
        $this->assertSame($editor->id, $quote->notes()->sole()->user_id);
        $this->assertSame(1, $message->notes()->count());
        $this->assertSame(1, $application->notes()->count());

        $this->actingAs($editor)->post("/admin/quotes/{$quote->id}/notes", ['body' => ''])->assertSessionHasErrors('body');
        $this->actingAs($editor)->post('/admin/quotes/999/notes', ['body' => 'x'])->assertNotFound();
        $this->actingAs($editor)->post("/admin/users/{$quote->id}/notes", ['body' => 'x'])->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => null]))->post("/admin/quotes/{$quote->id}/notes", ['body' => 'x'])->assertForbidden();
    }

    public function test_only_the_author_or_the_owner_deletes_a_note(): void
    {
        $author = $this->editor();
        $note = QuoteRequest::factory()->create()->notes()->create(['body' => 'Mine.', 'user_id' => $author->id]);

        $this->actingAs($this->editor())->delete("/admin/notes/{$note->id}")->assertForbidden();
        $this->actingAs($author)->delete("/admin/notes/{$note->id}")->assertSessionHas('success');
        $this->assertModelMissing($note);

        $other = QuoteRequest::factory()->create()->notes()->create(['body' => 'Theirs.', 'user_id' => $author->id]);
        $this->actingAs($this->owner())->delete("/admin/notes/{$other->id}");
        $this->assertSame(0, Note::count());
    }
}
