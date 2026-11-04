<?php

namespace App\Models;

use App\Support\RichText;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * A blog post. "Scheduled" isn't stored: it is a published post whose
 * `published_at` is still ahead, so it goes live on time without a job.
 */
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    /** Words per minute for the reading time. */
    private const READING_SPEED = 220;

    protected $fillable = [
        'slug', 'title', 'excerpt', 'body', 'cover_image_id', 'category_id', 'author_id',
        'status', 'published_at', 'is_featured', 'seo_title', 'meta_description',
    ];

    protected $attributes = [
        'status' => self::DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'body' => 'array',
            'published_at' => 'datetime',
            'is_featured' => 'boolean',
            'reading_minutes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            $post->body = RichText::sanitize($post->body);
            $post->reading_minutes = self::readingMinutes($post->body);
        });
        // A live page wins over an old redirect to the same address.
        static::created(fn (Post $post) => Redirect::query()->where('from_path', $post->path())->delete());
        // Old addresses pointing here would end in a 404 after one hop.
        static::deleted(fn (Post $post) => Redirect::query()->where('to_path', $post->path())->delete());
        // After the row is saved, so a failed update (e.g. a duplicate slug) leaves redirects untouched.
        static::updated(function (Post $post) {
            if ($post->wasChanged('slug')) {
                Redirect::record(self::pathFor($post->getOriginal('slug')), $post->path());
            }
        });
        static::saved(function (Post $post) {
            if ($post->wasRecentlyCreated || $post->wasChanged('body')) {
                $post->contentAssets()->sync(Asset::query()->whereKey(RichText::assetIds($post->body))->pluck('id')->all());
            }
        });
    }

    /**
     * Minutes to read a body at 220 words per minute (at least 1). Words are runs of
     * letters or digits in any script, so "niño" counts once.
     *
     * @param  array<string, mixed>  $body
     */
    public static function readingMinutes(array $body): int
    {
        $words = preg_match_all('/[\p{L}\p{N}]+(?:[\'’-][\p{L}\p{N}]+)*/u', RichText::plainText($body)) ?: 0;

        return max(1, (int) ceil($words / self::READING_SPEED));
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'cover_image_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Library images shown inside the body. */
    public function contentAssets(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class);
    }

    /** On the website now. */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', self::PUBLISHED)->where('published_at', '<=', now());
    }

    public function scopeScheduled(Builder $query): void
    {
        $query->where('status', self::PUBLISHED)->where('published_at', '>', now());
    }

    public function scopeDrafts(Builder $query): void
    {
        $query->where('status', self::DRAFT);
    }

    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc('published_at')->orderByDesc('id');
    }

    /** `draft`, `scheduled` or `published`, as the admin shows it. */
    public function state(): string
    {
        if ($this->status !== self::PUBLISHED || $this->published_at === null) {
            return self::DRAFT;
        }

        return $this->published_at->isFuture() ? 'scheduled' : self::PUBLISHED;
    }

    public function isLive(): bool
    {
        return $this->state() === self::PUBLISHED;
    }

    public static function pathFor(string $slug): string
    {
        return '/blog/'.$slug;
    }

    public function path(): string
    {
        return self::pathFor($this->slug);
    }

    /**
     * What a list of posts shows.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'path' => $this->path(),
            'title' => $this->title,
            'excerpt' => $this->excerpt ?? '',
            'cover' => $this->cover?->toImage(),
            'category' => $this->category?->toLink(),
            'publishedAt' => $this->published_at?->toIso8601String(),
            'readingMinutes' => $this->reading_minutes,
            'isFeatured' => $this->is_featured,
        ];
    }

    /**
     * The article page's data: the card plus the body, the images it shows and SEO fallbacks.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            ...$this->toCard(),
            'body' => $this->body,
            'images' => $this->contentAssets->mapWithKeys(fn (Asset $asset) => [$asset->id => $asset->toImage()])->all(),
            'author' => $this->author?->name,
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'seoTitle' => $this->seo_title ?: Str::limit($this->title, 52, '').' | Maidora Blog',
            'metaDescription' => $this->meta_description ?: Str::limit($this->excerpt ?: RichText::plainText($this->body), 155),
        ];
    }
}
