<?php

namespace App\Mail\Bookings;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the team: a booking made, moved or cancelled by the customer, with a link to it in the admin. */
class TeamBookingMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public bool $deleteWhenMissingModels = true;

    /**
     * @param  'requested'|'booked'|'rescheduled'|'cancelled'  $kind
     */
    public function __construct(public Booking $booking, public string $kind, public ?CarbonImmutable $previousStart = null) {}

    public function envelope(): Envelope
    {
        $booking = $this->booking;
        // A website request's day is a placeholder: the days that suit the customer instead.
        $when = $booking->hasPlaceholderTime()
            ? $booking->preferredDaysLabel().', '.$booking->preferredWindowLabel()
            : $booking->starts_at->format('D j M');

        return new Envelope(
            replyTo: [new Address($booking->customer->email, $booking->customer->name)],
            subject: match ($this->kind) {
                'requested' => "New booking request: {$booking->service_title} in {$booking->address->suburb}, {$when}",
                'booked' => "New booking: {$booking->service_title} in {$booking->address->suburb}, {$when}",
                'rescheduled' => "{$booking->reference} moved by the customer to {$when}",
                default => "{$booking->reference} cancelled by the customer",
            },
        );
    }

    public function content(): Content
    {
        $booking = $this->booking;
        $when = $booking->hasPlaceholderTime()
            ? $booking->preferenceRows()
            : ['Day' => $booking->starts_at->format('l j F Y'), 'Arrival' => $booking->arrivalLabel()];

        return new Content(
            view: 'mail.html.booking-team',
            text: 'mail.booking-team',
            with: [
                'headline' => match ($this->kind) {
                    'requested' => 'A new booking request',
                    'booked' => 'A new booking',
                    'rescheduled' => 'A customer moved their booking',
                    default => 'A customer cancelled their booking',
                },
                'intro' => match ($this->kind) {
                    'requested' => $booking->hasPlaceholderTime()
                        ? 'Call the customer to agree the day, the time and the cleaner, then move it there and confirm it in the admin.'
                        : 'Confirm or decline it in the admin.',
                    'booked' => 'It was confirmed straight away.',
                    'rescheduled' => 'It was on '.$this->previousStart?->setTimezone(config('app.timezone'))->format('l j F, g:i a').'.',
                    default => $booking->cancel_reason ? 'Their reason is below.' : 'Its time is free again.',
                },
                'rows' => [
                    'Booking' => $booking->reference,
                    'Customer' => $booking->customer->name,
                    'Email' => $booking->customer->email,
                    'Phone' => $booking->customer->phone,
                    'Service' => $booking->service_title,
                    'Home' => $booking->homeLabel(),
                    ...$when,
                    'Assigned to' => $booking->crew?->name ?? 'Not assigned yet',
                    'Suburb' => $booking->address->suburb,
                    'How often' => $booking->frequency->label(),
                    'Extras' => implode(', ', array_column($booking->extras ?? [], 'name')) ?: null,
                    'Price' => CustomerBookingMail::price($booking),
                    'Notes' => $booking->customer_notes,
                    'Reason' => $this->kind === 'cancelled' ? $booking->cancel_reason : null,
                ],
                'adminUrl' => route('admin.bookings.show', $booking),
            ],
        );
    }
}
