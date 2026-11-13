<?php

namespace App\Mail\Bookings;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** To the team each morning: the day's cleans, and what's waiting for them. Access details stay in the admin. */
class DailyJobsDigest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{time: string, customer: string, suburb: string, service: string, team: string, pending: bool}>  $jobs
     */
    public function __construct(
        public CarbonImmutable $day,
        public array $jobs,
        public int $pending,
        public int $attention,
    ) {}

    /** The day's cleans as the digest lists them. */
    public static function for(CarbonImmutable $day): self
    {
        /** @var Collection<int, Booking> $bookings */
        $bookings = Booking::query()->holdingSlot()
            ->where('starts_at', '>=', $day->startOfDay())->where('starts_at', '<', $day->startOfDay()->addDay())
            ->with(['customer:id,name', 'address:id,suburb', 'crew:id,name'])
            ->orderBy('starts_at')->orderBy('id')
            ->get();

        return new self(
            $day,
            $bookings->map(fn (Booking $booking) => [
                'time' => $booking->starts_at->format('g:i a'),
                'customer' => $booking->customer->name,
                'suburb' => $booking->address->suburb,
                'service' => $booking->service_title,
                'team' => $booking->crew?->name ?? 'Not assigned yet',
                'pending' => $booking->status->value === 'pending',
            ])->values()->all(),
            Booking::query()->where('status', 'pending')->count(),
            Booking::query()->holdingSlot()->where('needs_attention', true)->count(),
        );
    }

    public function isEmpty(): bool
    {
        return $this->jobs === [] && $this->pending === 0 && $this->attention === 0;
    }

    public function envelope(): Envelope
    {
        $count = count($this->jobs);

        return new Envelope(subject: "Today’s cleans: {$count} ".($count === 1 ? 'job' : 'jobs').' · '.$this->day->format('D j M'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.html.daily-jobs',
            text: 'mail.daily-jobs',
            with: [
                'heading' => $this->day->format('l j F'),
                'runSheetUrl' => route('admin.bookings.run-sheet', ['date' => $this->day->toDateString()]),
                'pendingUrl' => route('admin.bookings.index', ['tab' => 'pending']),
                'attentionUrl' => route('admin.bookings.index', ['tab' => 'attention']),
            ],
        );
    }
}
