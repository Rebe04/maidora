<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Models\Concerns\HasNotes;
use Database\Factories\QuoteRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteRequest extends Model
{
    /** @use HasFactory<QuoteRequestFactory> */
    use HasFactory, HasNotes;

    /** The quote form's frequency choices. */
    public const FREQUENCIES = ['weekly' => 'Weekly', 'fortnightly' => 'Fortnightly', 'once' => 'One-off'];

    /** The `utm_*` parameters kept from the page a request was sent from. */
    public const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    /** The quote form's "Not sure yet" choice; any other value is a service slug. */
    public const UNSURE = 'unsure';

    protected $fillable = [
        'service',
        'frequency',
        'suburb',
        'bedrooms',
        'bathrooms',
        'preferred_date',
        'priorities',
        'name',
        'email',
        'phone',
        'status',
        'estimated_value',
        'assigned_to',
        'booking_id',
        'source_url',
        'utm',
    ];

    protected $attributes = [
        'status' => 'new',
    ];

    protected function casts(): array
    {
        return [
            'preferred_date' => 'date',
            'status' => QuoteStatus::class,
            'status_changed_at' => 'datetime',
            'utm' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // When a lead reached its current status (e.g. "won this month" on the dashboard).
        static::saving(function (QuoteRequest $quote) {
            if (! $quote->exists || $quote->isDirty('status')) {
                $quote->status_changed_at = now();
            }
        });
    }

    /** "Fortnightly", or null when the service doesn't repeat. */
    public function frequencyLabel(): ?string
    {
        return $this->frequency === null ? null : (self::FREQUENCIES[$this->frequency] ?? $this->frequency);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * The booking made from this request ("Create booking" in the admin).
     *
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * The `utm_*` parameters of a URL (the referer of the quote form), or null without any.
     *
     * @return array<string, string>|null
     */
    public static function utmFrom(?string $url): ?array
    {
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
        $utm = array_filter(
            array_intersect_key($query, array_flip(self::UTM_KEYS)),
            fn ($value) => is_string($value) && $value !== '',
        );

        return $utm === [] ? null : array_map(fn (string $value) => mb_substr($value, 0, 150), $utm);
    }

    /**
     * @param  array<string, string>|null  $titles  Service titles keyed by slug, to avoid a query per row in lists.
     */
    public function serviceLabel(?array $titles = null): string
    {
        if ($this->service === self::UNSURE) {
            return 'Not sure yet';
        }

        $title = $titles === null
            ? Service::query()->where('slug', $this->service)->value('title')
            : ($titles[$this->service] ?? null);

        return $title ?? $this->service;
    }
}
