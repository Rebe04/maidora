<?php

namespace Tests\Feature\Content;

use App\Enums\ApplicationStatus;
use App\Mail\ApplicationReceivedConfirmation;
use App\Mail\JobApplicationReceived;
use App\Models\JobApplication;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CareersPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function application(array $overrides = []): array
    {
        return [
            'name' => 'Alex Nguyen',
            'email' => 'alex@example.com',
            'phone' => '0400 111 222',
            'suburb' => 'Prospect',
            'availability' => ['tue' => ['pm', 'am'], 'mon' => ['am']],
            'experience' => 'Two years cleaning holiday rentals.',
            'right_to_work' => '1',
            'has_licence' => '1',
            'has_car' => '0',
            'police_check' => 'willing',
            ...$overrides,
        ];
    }

    private function storedApplication(bool $withCv = true): JobApplication
    {
        Storage::fake('local');
        Mail::fake();

        $this->post('/careers', $this->application($withCv ? ['cv' => UploadedFile::fake()->create('Alex CV.pdf', 200, 'application/pdf')] : []));

        return JobApplication::sole();
    }

    public function test_careers_page_renders(): void
    {
        $this->get('/careers')
            ->assertOk()
            ->assertSee('<title inertia>Cleaning Jobs in Adelaide | Join Our Team at Maidora</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('careers')
                ->has('content.why.items', 4)
                ->has('content.requirements.items', 5)
                ->where('content.hero.image', null));
    }

    public function test_the_rename_updates_old_default_wording_but_not_the_owners_own(): void
    {
        $careers = Page::forKey('careers');
        $careers->update([
            'title' => 'Careers',
            'seo_title' => 'Cleaning Jobs in Adelaide | Careers at Maidora',
            'content' => array_replace_recursive($careers->content, ['hero' => ['eyebrow' => 'Careers']]),
        ]);
        $about = Page::forKey('about');
        $about->update(['content' => array_replace_recursive($about->content, ['links' => ['careers_cta' => 'Work with us']])]);

        $migration = require database_path('migrations/2026_12_14_000002_rename_careers_to_join_our_team.php');
        $migration->up();

        $careers->refresh();
        $this->assertSame(['Join Our Team', 'Cleaning Jobs in Adelaide | Join Our Team at Maidora', 'Join Our Team'], [$careers->content['hero']['eyebrow'], $careers->seo_title, $careers->title]);
        $this->assertSame('Work with us', $about->refresh()->content['links']['careers_cta']);
    }

    public function test_an_application_with_a_cv_is_saved_privately_and_emailed(): void
    {
        Storage::fake('local');
        Mail::fake();
        config(['maidora.quote_recipient' => 'jobs@example.com']);

        $this->from('/careers')
            ->post('/careers', $this->application(['cv' => UploadedFile::fake()->create('Alex CV.pdf', 200, 'application/pdf')]))
            ->assertRedirect('/careers')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $application = JobApplication::sole();

        $this->assertSame(['mon' => ['am'], 'tue' => ['am', 'pm']], $application->availability);
        $this->assertTrue($application->right_to_work);
        $this->assertFalse($application->has_car);
        $this->assertSame('willing', $application->police_check);
        $this->assertSame('Alex CV.pdf', $application->cv_name);
        $this->assertStringStartsWith('applications/', $application->cv_path);
        $this->assertStringNotContainsString('Alex', $application->cv_path);
        Storage::disk('local')->assertExists($application->cv_path);

        Mail::assertQueued(JobApplicationReceived::class, fn (JobApplicationReceived $mail) => $mail->hasTo('jobs@example.com')
            && $mail->hasReplyTo('alex@example.com')
            && $mail->application->is($application));
    }

    public function test_the_email_lists_the_application_and_links_to_the_cv(): void
    {
        $application = $this->storedApplication();
        $mail = new JobApplicationReceived($application);

        $mail->assertSeeInText('Alex Nguyen');
        $mail->assertSeeInText('Monday: morning');
        $mail->assertSeeInText('Tuesday: morning, afternoon');
        $mail->assertSeeInText('Willing to get one');
        $mail->assertSeeInText("/admin/applications/{$application->id}/cv?expires=");
        $mail->assertHasSubject('New job application: Alex Nguyen');
    }

    public function test_the_cv_is_optional(): void
    {
        $application = $this->storedApplication(withCv: false);

        $this->assertNull($application->cv_path);
        (new JobApplicationReceived($application))->assertSeeInText('CV: not attached');
    }

    public function test_cv_type_and_size_are_validated(): void
    {
        Storage::fake('local');

        $this->post('/careers', $this->application(['cv' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload')]))->assertSessionHasErrors('cv');
        $this->post('/careers', $this->application(['cv' => UploadedFile::fake()->create('cv.pdf', 5121, 'application/pdf')]))->assertSessionHasErrors('cv');
        $this->post('/careers', $this->application(['cv' => UploadedFile::fake()->create('cv.docx', 300, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('job_applications', 1);
    }

    public function test_availability_needs_known_days_and_slots_and_at_least_one_time(): void
    {
        // More attempts than the throttle allows; the limit has its own test.
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->post('/careers', $this->application(['availability' => []]))->assertSessionHasErrors('availability');
        $this->post('/careers', $this->application(['availability' => ['mon' => []]]))->assertSessionHasErrors('availability');
        $this->post('/careers', $this->application(['availability' => ['funday' => ['am']]]))->assertSessionHasErrors('availability');
        $this->post('/careers', $this->application(['availability' => ['mon' => ['night']]]))->assertSessionHasErrors('availability.mon.0');

        $this->assertDatabaseCount('job_applications', 0);
    }

    public function test_required_answers_are_validated(): void
    {
        $this->post('/careers', [])->assertSessionHasErrors(['name', 'email', 'phone', 'suburb', 'availability', 'right_to_work', 'has_licence', 'has_car', 'police_check']);
        $this->post('/careers', $this->application(['police_check' => 'maybe', 'right_to_work' => 'perhaps']))->assertSessionHasErrors(['police_check', 'right_to_work']);
    }

    public function test_honeypot_blocks_bots(): void
    {
        Mail::fake();

        $this->post('/careers', $this->application(['website' => 'https://spam.example']))->assertSessionHasErrors('website');

        $this->assertDatabaseCount('job_applications', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_applying_is_rate_limited(): void
    {
        Mail::fake();

        foreach (range(1, 3) as $attempt) {
            $this->post('/careers', $this->application())->assertRedirect();
        }

        $this->post('/careers', $this->application())->assertTooManyRequests();
        $this->assertDatabaseCount('job_applications', 3);
    }

    public function test_the_cv_downloads_only_for_staff_with_a_valid_signed_link(): void
    {
        $application = $this->storedApplication();
        $signed = URL::temporarySignedRoute('admin.applications.cv', now()->addDays(14), $application);
        $unsigned = route('admin.applications.cv', $application);

        $this->get($signed)->assertRedirect(route('login'));
        $this->actingAs($this->editor())->get($unsigned)->assertForbidden();
        $this->actingAs($this->editor())->get($signed)->assertOk()->assertDownload('Alex CV.pdf');

        $this->travel(15)->days();
        $this->actingAs($this->editor())->get($signed)->assertForbidden();
    }

    public function test_deleting_an_application_deletes_its_cv(): void
    {
        $application = $this->storedApplication();
        $path = $application->cv_path;

        $application->delete();

        Storage::disk('local')->assertMissing($path);
    }

    public function test_forged_nested_availability_is_a_validation_error_not_a_crash(): void
    {
        $this->post('/careers', $this->application(['availability' => ['mon' => [['am']]]]))->assertSessionHasErrors();

        $this->assertDatabaseCount('job_applications', 0);
    }

    public function test_the_cv_downloads_with_the_extension_of_its_content(): void
    {
        Storage::fake('local');
        Mail::fake();

        $this->post('/careers', $this->application(['cv' => UploadedFile::fake()->create("cv\r\n.pdf.exe", 50, 'application/pdf')]))->assertSessionHasNoErrors();

        $application = JobApplication::sole();
        $this->assertSame('cv .pdf.pdf', $application->cv_name);
        $this->assertStringEndsWith('.pdf', $application->cv_path);
    }

    public function test_control_characters_and_unexpected_fields_are_ignored(): void
    {
        Mail::fake();

        $this->post('/careers', $this->application([
            'name' => "Alex\r\nBcc: someone@example.com",
            'status' => 'hired',
            'cv_path' => '../../.env',
        ]))->assertSessionHasNoErrors();

        $application = JobApplication::sole();
        $this->assertSame('Alex Bcc: someone@example.com', $application->name);
        $this->assertSame(ApplicationStatus::New, $application->status);
        $this->assertNull($application->cv_path);
    }

    public function test_without_a_notification_address_the_application_is_still_saved(): void
    {
        Mail::fake();
        config(['maidora.quote_recipient' => null]);

        $this->post('/careers', $this->application())->assertSessionHasNoErrors();

        $this->assertDatabaseCount('job_applications', 1);
        // Nobody on the team to tell; the sender still gets their confirmation.
        Mail::assertNotQueued(JobApplicationReceived::class);
        Mail::assertQueued(ApplicationReceivedConfirmation::class);
    }

    public function test_applications_and_their_cvs_are_pruned_after_the_retention_period(): void
    {
        $old = $this->storedApplication();
        $this->travel(JobApplication::retentionMonths())->months();
        $this->travel(1)->days();
        $this->post('/careers', $this->application());

        $this->artisan('model:prune', ['--model' => [JobApplication::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        Storage::disk('local')->assertMissing($old->cv_path);
        $this->assertDatabaseCount('job_applications', 1);
    }

    public function test_the_editor_opens_with_the_pending_notes(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->get('/admin/pages/careers')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/edit')
            ->where('pageKey', 'careers')
            ->has('pending', 2));

        $this->actingAs($editor)->get('/admin/pages/careers/preview')->assertInertia(fn (Assert $page) => $page
            ->component('careers')
            ->where('preview', true));
    }
}
