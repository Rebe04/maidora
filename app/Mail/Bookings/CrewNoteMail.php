<?php

namespace App\Mail\Bookings;

use App\Models\Booking;
use App\Models\Note;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the team: a cleaner left a note on one of their jobs, from "My jobs". */
class CrewNoteMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Booking $booking, public Note $note, public string $cleaner) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Note from {$this->cleaner} on {$this->booking->reference}",
        );
    }

    public function content(): Content
    {
        $booking = $this->booking;

        return new Content(
            view: 'mail.html.booking-team',
            text: 'mail.booking-team',
            with: [
                'headline' => "{$this->cleaner} left a note",
                'intro' => 'Reply in the booking\'s notes with "The cleaner sees this" ticked, and they\'ll see it in their jobs app.',
                'rows' => [
                    'Note' => $this->note->body,
                    'Booking' => $booking->reference,
                    'Customer' => $booking->customer->name,
                    'Day' => $booking->starts_at->format('l j F Y'),
                    'Arrival' => $booking->arrivalLabel(),
                    'Assigned to' => $booking->crew?->name ?? 'Not assigned yet',
                    'Suburb' => $booking->address->suburb,
                ],
                'adminUrl' => route('admin.bookings.show', $booking),
            ],
        );
    }
}
