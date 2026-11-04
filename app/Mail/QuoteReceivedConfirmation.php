<?php

namespace App\Mail;

use App\Models\QuoteRequest;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the visitor: "we've received your quote request", with a copy of what they sent. */
class QuoteReceivedConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public QuoteRequest $quote) {}

    public function envelope(): Envelope
    {
        $business = Settings::business();

        return new Envelope(
            // Replies reach the business, not a no-reply address.
            replyTo: $business['email'] ? [new Address($business['email'], $business['name'])] : [],
            subject: 'We’ve received your quote request',
        );
    }

    public function content(): Content
    {
        $business = Settings::business();

        return new Content(
            view: 'mail.html.quote-confirmation',
            text: 'mail.quote-confirmation',
            with: [
                'firstName' => self::firstName($this->quote->name),
                'frequency' => $this->quote->frequencyLabel(),
                'phone' => $business['phone'],
                'businessName' => $business['name'],
            ],
        );
    }

    /**
     * "Ana" from "Ana Smith", for a friendlier greeting; null unless it looks like a name
     * (the address may be someone else's, so a link or other text never reaches them).
     */
    public static function firstName(string $name): ?string
    {
        $first = strtok(trim($name), ' ');

        return is_string($first) && preg_match('/^[\p{L}][\p{L}\'’-]{0,29}$/u', $first) ? $first : null;
    }
}
