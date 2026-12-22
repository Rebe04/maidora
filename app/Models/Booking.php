<?php

namespace App\Models;

use App\Bookings\Preferences;
use App\Enums\BookingFrequency;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Concerns\HasNotes;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

/**
 * One visit to one home. `starts_at`/`ends_at` are the crew's planned time;
 * the customer is only told the arrival window (`window_label`).
 */
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory, HasNotes;

    /** No 0/O, 1/I/L: references are read out over the phone. */
    private const REFERENCE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $fillable = [
        'reference', 'customer_id', 'address_id', 'series_id', 'service_id', 'service_title', 'bedrooms', 'bathrooms',
        'frequency', 'extras', 'window_key', 'window_label', 'starts_at', 'ends_at', 'crew_id', 'status',
        'price_estimate', 'price_final', 'booking_fee', 'duration_minutes', 'customer_notes', 'source', 'needs_attention',
        'attention_reason', 'edited_individually', 'confirmed_at', 'completed_at', 'cancelled_at', 'cancelled_by',
        'cancel_reason', 'reminder_sent_at', 'source_url', 'utm',
        'preferred_days', 'preferred_window', 'preferred_date', 'visits_per_week', 'placeholder_time',
    ];

    protected $attributes = [
        'status' => 'pending',
        'frequency' => 'once',
        'visits_per_week' => 1,
    ];

    protected function casts(): array
    {
        return [
            'crew_id' => 'integer',
            'status' => BookingStatus::class,
            'frequency' => BookingFrequency::class,
            'source' => BookingSource::class,
            'extras' => 'array',
            'utm' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'price_estimate' => 'integer',
            'price_final' => 'integer',
            // Cents of `price_estimate` that are the booking fee (new bookings only, never a planned visit).
            'booking_fee' => 'integer',
            'duration_minutes' => 'integer',
            'needs_attention' => 'boolean',
            'edited_individually' => 'boolean',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            // What the customer asked for on the website (`["any"]` or ISO weekdays); null for the office's bookings.
            'preferred_days' => 'array',
            'preferred_date' => 'immutable_date',
            'visits_per_week' => 'integer',
            'placeholder_time' => 'boolean',
        ];
    }

    /** A website request: its time is a placeholder until the office agrees one with the customer and confirms it. */
    public function isRequest(): bool
    {
        return $this->preferred_days !== null && $this->status === BookingStatus::Pending;
    }

    /**
     * A website request whose time is still only where it waits, never agreed with the customer:
     * they're shown their preferences instead, and it's marked as a request in the admin.
     */
    public function hasPlaceholderTime(): bool
    {
        return $this->placeholder_time && $this->preferred_days !== null;
    }

    /** "Any day", or "Mon, Wed, Fri". */
    public function preferredDaysLabel(): ?string
    {
        $days = $this->preferred_days;
        if ($days === null) {
            return null;
        }
        if (in_array(Preferences::ANY_DAY, $days, true)) {
            return 'Any day';
        }

        return collect($days)->map(fn ($day) => CarbonImmutable::create(2024, 1, (int) $day)->format('D'))->implode(', ');
    }

    /** The arrival window the customer chose, by its current label ("8–11 am"). */
    public function preferredWindowLabel(): ?string
    {
        if ($this->preferred_window === null) {
            return null;
        }
        $window = collect(Settings::bookings()['windows'])->firstWhere('key', $this->preferred_window);

        return $window['label'] ?? $this->arrivalLabel();
    }

    /** "As soon as possible", or "From Thursday 24 December". */
    public function preferredStartLabel(): ?string
    {
        if ($this->preferred_days === null) {
            return null;
        }

        return $this->preferred_date === null ? 'As soon as possible' : 'From '.$this->preferred_date->format('l j F');
    }

    /**
     * What the customer asked for on the website, for emails and pages; cleans a week only when more than one.
     *
     * @return array<string, string>
     */
    public function preferenceRows(): array
    {
        return array_filter([
            'Days that suit' => $this->preferredDaysLabel(),
            'Arrival' => $this->preferredWindowLabel(),
            'Start' => $this->preferredStartLabel(),
            'Cleans a week' => $this->visits_per_week > 1 ? (string) $this->visits_per_week : null,
        ], fn (?string $value) => $value !== null);
    }

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $booking->reference ??= self::newReference();
        });
    }

    /** "MD-7K3Q9": short enough to read over the phone, unique. */
    public static function newReference(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 5; $i++) {
                $code .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
            $reference = "MD-{$code}";
        } while (self::query()->where('reference', $reference)->exists());

        return $reference;
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Address, $this> */
    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    /** @return BelongsTo<BookingSeries, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(BookingSeries::class, 'series_id');
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Crew, $this> */
    public function crew(): BelongsTo
    {
        return $this->belongsTo(Crew::class);
    }

    /** @return HasMany<BookingEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(BookingEvent::class)->orderBy('id');
    }

    /**
     * The quote request this booking was made from, if any.
     *
     * @return HasOne<QuoteRequest, $this>
     */
    public function quote(): HasOne
    {
        return $this->hasOne(QuoteRequest::class);
    }

    /** Bookings that keep their time blocked (pending or confirmed). */
    public function scopeHoldingSlot(Builder $query): void
    {
        $query->whereIn('status', BookingStatus::holding());
    }

    /** Bookings whose planned time overlaps [$from, $to). */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $from, \DateTimeInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    /**
     * Adds a line to the booking's history.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(string $type, array $data = [], ?int $userId = null): BookingEvent
    {
        return $this->events()->create(['type' => $type, 'data' => $data === [] ? null : $data, 'user_id' => $userId]);
    }

    /** "3 bedrooms · 1 bathroom". */
    public function homeLabel(): string
    {
        $rooms = fn (string $count, string $noun) => $count.' '.($count === '1' ? $noun : "{$noun}s");

        return $rooms((string) $this->bedrooms, 'bedroom').' · '.$rooms((string) $this->bathrooms, 'bathroom');
    }

    /** The arrival time without a verb: "8–10 am", or "10:45 am" for an exact time outside the windows. */
    public function arrivalLabel(): string
    {
        return preg_replace('/^Arriving\s+/i', '', (string) $this->window_label) ?? (string) $this->window_label;
    }

    /** "between 8–10 am", or "at 10:45 am": reads after "arrive". */
    public function arrivalPhrase(): string
    {
        return (str_starts_with((string) $this->window_label, 'Arriving ') ? 'at ' : 'between ').$this->arrivalLabel();
    }

    /**
     * The customer's link to see, move or cancel this booking: signed (the reference alone opens
     * nothing) and good until a week after the visit.
     */
    public function manageUrl(): ?string
    {
        if (! Route::has('bookings.manage')) {
            return null;
        }

        return URL::temporarySignedRoute('bookings.manage', $this->manageExpiry(), ['reference' => $this->reference]);
    }

    /** When the customer's links stop working. */
    public function manageExpiry(): \DateTimeInterface
    {
        return $this->ends_at->addDays(7);
    }
}
