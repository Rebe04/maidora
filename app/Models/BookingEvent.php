<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line in a booking's history: created, confirmed, rescheduled, an email sent… */
class BookingEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['type', 'data', 'user_id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** How each status change reads in the history. */
    private const STATUS_PHRASES = [
        'pending' => 'Back to pending',
        'confirmed' => 'Confirmed',
        'declined' => 'Declined',
        'cancelled' => 'Cancelled',
        'completed' => 'Marked as completed',
        'no_show' => 'Marked as a no-show',
    ];

    /** The line shown in the booking's history ("Moved from Tue 3 Nov, 8:00 am to Thu 5 Nov, 10:00 am by the customer"). */
    public function describe(): string
    {
        $data = $this->data ?? [];
        $who = $this->user?->name;
        $byWho = $who ? " by {$who}" : '';
        $by = ($data['by'] ?? null) === 'customer' ? ' by the customer' : $byWho;

        return match ($this->type) {
            'created' => match ($data['source'] ?? null) {
                'online' => 'Booked on the website',
                'quote' => 'Booked from a quote request'.$byWho,
                'series' => 'Created for a regular clean',
                default => 'Added'.($who ? " by {$who}" : ' by the team'),
            },
            'status' => (self::STATUS_PHRASES[$data['to'] ?? ''] ?? 'Status changed').$by.(empty($data['reason']) ? '' : ": {$data['reason']}"),
            'rescheduled' => 'Moved from '.self::moment($data['from'] ?? null).' to '.self::moment($data['to'] ?? null).$by,
            'crew' => ($data['crew'] ?? null) === null ? 'Unassigned'.$byWho : "Assigned to {$data['crew']}".$byWho,
            'override' => 'Booked despite: '.implode(' ', (array) ($data['reasons'] ?? [])),
            'price' => ($data['price'] ?? null) === null ? 'Final price cleared'.$byWho : 'Final price set to $'.number_format($data['price'] / 100, 2).$byWho,
            'hours' => 'Booked for '.self::length((int) ($data['minutes'] ?? 0)).(($data['price'] ?? null) === null ? '' : ' at $'.number_format($data['price'] / 100, 2)).$byWho,
            'email' => 'Email sent: '.($data['kind'] ?? 'update'),
            'day_added' => 'Another day of the week added: '.($data['reference'] ?? 'a new booking').$byWho,
            'day_of' => 'Another day of the week for '.($data['reference'] ?? 'a weekly clean').$byWho,
            'started' => 'Clean started'.$byWho,
            'finished' => 'Clean finished'.$byWho,
            default => ucfirst(str_replace('_', ' ', $this->type)),
        };
    }

    /** "3 h 30 min". */
    private static function length(int $minutes): string
    {
        return trim((intdiv($minutes, 60) > 0 ? intdiv($minutes, 60).' h ' : '').($minutes % 60 > 0 ? ($minutes % 60).' min' : ''));
    }

    private static function moment(?string $iso): string
    {
        return $iso === null ? 'an unknown time' : CarbonImmutable::parse($iso)->setTimezone(config('app.timezone'))->format('D j M, g:i a');
    }
}
