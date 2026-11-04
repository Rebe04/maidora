<?php

namespace App\Mail;

use App\Models\ContactMessage;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the visitor: "your message is on its way", with a copy of it. */
class MessageReceivedConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public ContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        $business = Settings::business();

        return new Envelope(
            replyTo: $business['email'] ? [new Address($business['email'], $business['name'])] : [],
            subject: 'We’ve received your message',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.html.message-confirmation',
            text: 'mail.message-confirmation',
            with: [
                'firstName' => QuoteReceivedConfirmation::firstName($this->contactMessage->name),
                'businessName' => Settings::business()['name'],
            ],
        );
    }
}
