<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the team: a new message from the Contact page, with a link to it in the admin. */
class ContactMessageReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Deleted from the admin before the queue sent it: drop the job instead of failing. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
            subject: "New message: {$this->contactMessage->topic}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.html.contact-message',
            text: 'mail.contact-message',
            with: ['adminUrl' => route('admin.messages.show', $this->contactMessage)],
        );
    }
}
