<?php

namespace App\Models;

use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** An add-on (inside the oven, windows…), shown on the Prices page and charged by its time at the service's hourly rate. */
class PriceExtra extends Model
{
    protected $fillable = ['name', 'description', 'duration_minutes', 'unit', 'sort_order', 'is_published'];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            // Extra time for the crew when booked online.
            'duration_minutes' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => DB::afterCommit(fn () => ContentCache::flush()));
        static::deleted(fn () => DB::afterCommit(fn () => ContentCache::flush()));
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array{name: string, description: string|null, unit: string|null, minutes: int}
     */
    public function toPublicArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'unit' => $this->unit,
            'minutes' => $this->duration_minutes,
        ];
    }
}
