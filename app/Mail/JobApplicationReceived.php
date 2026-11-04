<?php

namespace App\Mail;

use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** To the team: a new job application, with links to it and its CV in the admin. */
class JobApplicationReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** How long the CV link in the email keeps working. */
    public const CV_LINK_DAYS = 14;

    /** Deleted (or pruned) before the queue sent it: drop the job instead of failing. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public JobApplication $application) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->application->email, $this->application->name)],
            subject: "New job application: {$this->application->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.html.job-application',
            text: 'mail.job-application',
            with: [
                // The CV is never attached: the link needs a staff login and expires.
                'cvUrl' => $this->application->cv_path
                    ? URL::temporarySignedRoute('admin.applications.cv', now()->addDays(self::CV_LINK_DAYS), $this->application)
                    : null,
                'cvLinkDays' => self::CV_LINK_DAYS,
                'adminUrl' => route('admin.applications.show', $this->application),
                'policeCheck' => JobApplication::POLICE_CHECK[$this->application->police_check] ?? $this->application->police_check,
            ],
        );
    }
}
