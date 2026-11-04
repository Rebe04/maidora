<?php

namespace App\Models;

use App\Enums\Region;
use App\Support\ContentCache;
use Database\Factories\ServiceAreaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ServiceArea extends Model
{
    /** @use HasFactory<ServiceAreaFactory> */
    use HasFactory;

    protected $fillable = ['suburb', 'postcode', 'region', 'is_serviced'];

    protected function casts(): array
    {
        return [
            'region' => Region::class,
            'is_serviced' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // After commit, so a concurrent request can't re-cache the old rows under the new version.
        static::saved(fn () => DB::afterCommit(fn () => ContentCache::flush()));
        static::deleted(fn () => DB::afterCommit(fn () => ContentCache::flush()));
    }
}
