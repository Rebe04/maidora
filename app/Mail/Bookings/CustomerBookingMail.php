<?php

namespace App\Mail\Bookings;

use App\Bookings\Ics;
use App\Enums\BookingStatus;
use App\Mail\QuoteReceivedConfirmation;
use App\Models\Booking;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An email to the customer about their booking: the booking's details, a way to manage it and,
 * for the ones that change their calendar, a calendar file. Only structured fields are repeated.
 */
abstract class CustomerBookingMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Deleted from the admin before the queue sent it: drop the job instead of failing. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Booking $booking) {}

    abstract protected function subjectLine(): string;

    /** The big heading; `$firstName` is null unless the name looks like one. */
    abstract protected function headline(?string $firstName): string;

    abstract protected function introText(): string;

    /** A paragraph after the details. */
    protected function note(): ?string
    {
        return null;
    }

    /** Whether a calendar file goes with it (an invite, an update, or a cancellation). */
    protected function attachesCalendar(): bool
    {
        return false;
    }

    /** @return array{url: string, label: string}|null */
    protected function action(): ?array
    {
        $url = $this->booking->status->holdsSlot() ? $this->booking->manageUrl() : null;

        return $url ? ['url' => $url, 'label' => 'Manage your booking'] : null;
    }

    /**
     * A website request not arranged yet shows what the customer asked for, never the
     * placeholder day it waits on.
     *
     * @return array<string, string|null>
     */
    protected function rows(): array
    {
        $booking = $this->booking;
        $when = $booking->hasPlaceholderTime()
            ? $booking->preferenceRows()
            : ['Day' => $booking->starts_at->format('l j F Y'), 'Arrival' => $booking->arrivalLabel()];

        return [
            'Booking' => $booking->reference,
            'Service' => $booking->service_title,
            'Home' => $booking->homeLabel(),
            ...$when,
            'Address' => $booking->address->oneLine(),
            'How often' => $booking->frequency->label(),
            'Extras' => implode(', ', array_column($booking->extras ?? [], 'name')) ?: null,
            'Price' => self::price($booking),
        ];
    }

    public function envelope(): Envelope
    {
        $business = Settings::business();

        return new Envelope(
            // Replies reach the business, not a no-reply address.
            replyTo: $business['email'] ? [new Address($business['email'], $business['name'])] : [],
            subject: $this->subjectLine(),
        );
    }

    public function content(): Content
    {
        $business = Settings::business();

        return new Content(
            view: 'mail.html.booking',
            text: 'mail.booking',
            with: [
                'headline' => $this->headline(QuoteReceivedConfirmation::firstName($this->booking->customer->name)),
                'intro' => $this->introText(),
                'rows' => $this->rows(),
                'note' => $this->note(),
                'action' => $this->action(),
                'phone' => $business['phone'],
                'businessName' => $business['name'],
            ],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if (! $this->attachesCalendar()) {
            return [];
        }
        $booking = $this->booking;
        $method = Ics::isCancellation($booking) ? 'CANCEL' : 'REQUEST';

        return [
            Attachment::fromData(fn () => Ics::for($booking), "maidora-{$booking->reference}.ics")
                ->withMime("text/calendar; charset=utf-8; method={$method}"),
        ];
    }

    /** "$199.00", or "$105.00 (includes the $25.00 booking fee)" until the final price is set. */
    public static function price(Booking $booking): ?string
    {
        if ($booking->price_final !== null) {
            return '$'.number_format($booking->price_final / 100, 2);
        }
        if ($booking->price_estimate === null) {
            return null;
        }

        return '$'.number_format($booking->price_estimate / 100, 2)
            .($booking->booking_fee > 0 ? ' (includes the $'.number_format($booking->booking_fee / 100, 2).' booking fee)' : '');
    }

    protected function isConfirmed(): bool
    {
        return $this->booking->status === BookingStatus::Confirmed;
    }
}
