<?php

namespace App\Mail;

use App\Models\QuoteRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the team: a new quote request, with a link to it in the admin. */
class QuoteRequested extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Deleted from the admin before the queue sent it: drop the job instead of failing. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public QuoteRequest $quote) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->quote->email, $this->quote->name)],
            subject: "New quote request: {$this->quote->serviceLabel()} in {$this->quote->suburb}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.html.quote-requested',
            text: 'mail.quote-requested',
            with: [
                'adminUrl' => route('admin.quotes.show', $this->quote),
                'frequency' => $this->quote->frequencyLabel(),
            ],
        );
    }
}
