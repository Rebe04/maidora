<?php

namespace App\Models;

use App\Support\ContentCache;
use Database\Factories\FaqFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class Faq extends Model
{
    /** @use HasFactory<FaqFactory> */
    use HasFactory;

    protected $fillable = ['question', 'answer', 'sort_order', 'is_published', 'show_on_home', 'show_on_prices'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'show_on_home' => 'boolean',
            'show_on_prices' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // After commit, so a concurrent request can't re-cache the old rows under the new version.
        static::saved(fn () => DB::afterCommit(fn () => ContentCache::flush()));
        static::deleted(fn () => DB::afterCommit(fn () => ContentCache::flush()));
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->withPivot('sort_order');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** @return array{question: string, answer: string} */
    public function toPublicArray(): array
    {
        return ['question' => $this->question, 'answer' => $this->answer];
    }
}
