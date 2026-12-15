<?php

namespace App\Models;

use Database\Factories\CrewFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A team that does cleans together, with its own weekly hours. A cleaner who works alone is a solo crew: the admin shows them as the person. */
class Crew extends Model
{
    /** @use HasFactory<CrewFactory> */
    use HasFactory;

    /** Calendar colours the admin offers (keys of the brand palette in the admin's CSS). */
    public const COLORS = ['teal', 'amber', 'rose', 'sky', 'violet', 'lime', 'orange', 'slate'];

    protected $fillable = ['name', 'color', 'members', 'phone', 'address', 'is_active', 'solo', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'solo' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Cleaners who see this team's jobs on "My jobs". */
    public function cleaners(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps()->orderBy('users.name');
    }

    /** @return HasMany<CrewHour, $this> */
    public function hours(): HasMany
    {
        return $this->hasMany(CrewHour::class)->orderBy('weekday');
    }

    /** @return HasMany<TimeOff, $this> */
    public function timeOff(): HasMany
    {
        return $this->hasMany(TimeOff::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
