<?php

namespace App\Mail;

use App\Models\JobApplication;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the applicant: "we've received your application", and how long it is kept. */
class ApplicationReceivedConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public JobApplication $application) {}

    public function envelope(): Envelope
    {
        $business = Settings::business();

        return new Envelope(
            replyTo: $business['email'] ? [new Address($business['email'], $business['name'])] : [],
            subject: 'We’ve received your application',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.html.application-confirmation',
            text: 'mail.application-confirmation',
            with: [
                'firstName' => QuoteReceivedConfirmation::firstName($this->application->name),
                'retentionMonths' => JobApplication::retentionMonths(),
                'businessName' => Settings::business()['name'],
            ],
        );
    }
}
