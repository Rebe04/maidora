<?php

namespace App\Models;

use App\Enums\BookingFrequency;
use App\Enums\SeriesStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A regular clean: the same home, team, day and arrival window every one, two or four weeks. */
class BookingSeries extends Model
{
    protected $table = 'booking_series';

    protected $fillable = [
        'customer_id', 'address_id', 'service_id', 'service_title', 'frequency', 'weekday', 'window_key', 'start_time', 'crew_id',
        'bedrooms', 'bathrooms', 'extras', 'price', 'duration_minutes', 'starts_on', 'ends_on', 'status', 'generated_until',
    ];

    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'frequency' => BookingFrequency::class,
            'status' => SeriesStatus::class,
            'weekday' => 'integer',
            'extras' => 'array',
            'price' => 'integer',
            'duration_minutes' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'generated_until' => 'immutable_date',
        ];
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

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'series_id');
    }
}
