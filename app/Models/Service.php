<?php

namespace App\Models;

use App\Enums\ServiceIcon;
use App\Support\ContentCache;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'title', 'short_title', 'heading', 'tag', 'summary', 'cta', 'highlights', 'checklist', 'icon', 'asks_frequency', 'image_asset_id', 'before_image_id', 'after_image_id',
        'hourly_rate', 'min_minutes', 'price_from', 'booking_fee',
        'seo_title', 'meta_description', 'sort_order', 'is_published',
        'is_bookable', 'duration_base', 'duration_per_bedroom', 'duration_per_bathroom',
    ];

    protected function casts(): array
    {
        return [
            'highlights' => 'array',
            'checklist' => 'array',
            'icon' => ServiceIcon::class,
            'asks_frequency' => 'boolean',
            // Cents per cleaner-hour, the minimum booked (minutes), the price for that minimum
            // (null: minimum × rate) and the fee on each new booking; see App\Content\PriceEstimator.
            'hourly_rate' => 'integer',
            'min_minutes' => 'integer',
            'price_from' => 'integer',
            'booking_fee' => 'integer',
            'is_published' => 'boolean',
            // Online booking: whether it can be booked, and the time a home usually takes, which
            // suggests how many hours to book (see App\Bookings\BookingQuote).
            'is_bookable' => 'boolean',
            'duration_base' => 'integer',
            'duration_per_bedroom' => 'integer',
            'duration_per_bathroom' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // After the row is saved, so a failed update (e.g. a duplicate slug) leaves redirects untouched.
        static::updated(function (Service $service) {
            if ($service->wasChanged('slug')) {
                Redirect::record('/'.$service->getOriginal('slug'), '/'.$service->slug);
            }
        });
        // After commit, so a concurrent request can't re-cache the old rows under the new version.
        static::saved(fn () => DB::afterCommit(fn () => ContentCache::flush()));
        static::deleted(fn () => DB::afterCommit(fn () => ContentCache::flush()));
    }

    public function faqs(): BelongsToMany
    {
        return $this->belongsToMany(Faq::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'image_asset_id');
    }

    public function beforeImage(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'before_image_id');
    }

    public function afterImage(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'after_image_id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function path(): string
    {
        return '/'.$this->slug;
    }

    /**
     * The shape the public React pages expect (camelCase, SEO fallbacks applied).
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'path' => $this->path(),
            'title' => $this->title,
            'shortTitle' => $this->short_title,
            'heading' => $this->heading,
            'tag' => $this->tag,
            'summary' => $this->summary,
            'cta' => $this->cta,
            'icon' => $this->icon->value,
            'asksFrequency' => $this->asks_frequency,
            // Shown with "Book online" while online booking is on.
            'bookable' => (bool) $this->is_bookable,
            'highlights' => $this->highlights,
            'image' => $this->image?->toImage(),
            // Only a complete pair is shown (real photos of a Maidora clean).
            'beforeAfter' => $this->beforeImage && $this->afterImage
                ? ['before' => $this->beforeImage->toImage(), 'after' => $this->afterImage->toImage()]
                : null,
            'seoTitle' => $this->seo_title ?: "{$this->heading} | Maidora Cleaning Services",
            'metaDescription' => $this->meta_description ?: Str::limit($this->summary, 155),
            'faqs' => $this->faqs->where('is_published', true)->values()->map(fn (Faq $faq) => $faq->toPublicArray())->all(),
        ];
    }
}
