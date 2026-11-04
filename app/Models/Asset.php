<?php

namespace App\Models;

use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One image in the media library. The file itself is a Spatie media item in
 * the single-file `file` collection; services and pages point at the asset,
 * so a file can be replaced without touching where it is used.
 */
class Asset extends Model implements HasMedia
{
    use InteractsWithMedia;

    /** Relations counted for "where is this image used". */
    public const USAGE_COUNTS = ['services', 'beforeServices', 'afterServices', 'pages', 'contentPages', 'posts', 'contentPosts'];

    protected $fillable = ['title', 'alt', 'focal_x', 'focal_y', 'width', 'height', 'uploaded_by'];

    protected $attributes = ['focal_x' => 50, 'focal_y' => 50];

    protected function casts(): array
    {
        return [
            'focal_x' => 'integer',
            'focal_y' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => DB::afterCommit(fn () => ContentCache::flush()));
        static::deleted(fn () => DB::afterCommit(fn () => ContentCache::flush()));
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('file')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Admin grids need the thumbnail right away; the large WebP set can queue.
        $this->addMediaConversion('thumb')->format('webp')->fit(Fit::Max, 480, 480)->nonQueued();
        $this->addMediaConversion('web')->format('webp')->fit(Fit::Max, 2400, 2400)->withResponsiveImages();
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'image_asset_id');
    }

    public function beforeServices(): HasMany
    {
        return $this->hasMany(Service::class, 'before_image_id');
    }

    public function afterServices(): HasMany
    {
        return $this->hasMany(Service::class, 'after_image_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'og_image_id');
    }

    /** Pages whose sections show this image (see `Page::syncContentAssets()`). */
    public function contentPages(): BelongsToMany
    {
        return $this->belongsToMany(Page::class);
    }

    /** Blog posts using this image as their cover. */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'cover_image_id');
    }

    /** Blog posts showing this image inside their text (see `Post::booted()`). */
    public function contentPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class);
    }

    public static function fromUpload(UploadedFile $file, ?User $by): self
    {
        [$width, $height] = getimagesize($file->getRealPath());

        // One transaction, so a failed file copy leaves no orphan row behind.
        return DB::transaction(function () use ($file, $by, $width, $height) {
            $asset = static::create([
                'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'width' => $width,
                'height' => $height,
                'uploaded_by' => $by?->id,
            ]);
            $asset->addMedia($file)->toMediaCollection('file');

            return $asset;
        });
    }

    public function replaceFile(UploadedFile $file): void
    {
        [$width, $height] = getimagesize($file->getRealPath());

        $this->addMedia($file)->toMediaCollection('file'); // singleFile() drops the old one
        $this->update(['width' => $width, 'height' => $height]);
    }

    /** @return array{id: int, url: string, srcset: ?string, placeholder: ?string, width: int, height: int, alt: string, focal: array{x: int, y: int}} */
    public function toImage(): array
    {
        $media = $this->getFirstMedia('file');
        $ready = $media?->hasGeneratedConversion('web') ?? false;

        return [
            'id' => $this->id,
            'url' => $ready ? $media->getUrl('web') : (string) $media?->getUrl(),
            'srcset' => $ready ? self::withoutTinyPlaceholder($media->getSrcset('web')) : null,
            // The small thumbnail, blurred behind the photo while it loads.
            'placeholder' => $media?->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : null,
            'width' => $this->width,
            'height' => $this->height,
            'alt' => (string) $this->alt,
            'focal' => ['x' => $this->focal_x, 'y' => $this->focal_y],
        ];
    }

    /**
     * Media Library appends a base64 SVG preview (`data:… 32w`) to every srcset.
     * The site blurs its own thumbnail instead, and each preview weighs ~2 KB in
     * both the HTML and the page props, so it is dropped.
     */
    private static function withoutTinyPlaceholder(string $srcset): ?string
    {
        // The data URI holds a comma itself (`base64,…`), so match it whole rather than split.
        $srcset = trim((string) preg_replace('/(^|,)\s*data:\S+\s+\d+w\s*(?=,|$)/', '', $srcset), " \t\n\r,");

        return $srcset === '' ? null : $srcset;
    }

    /** @return array<string, mixed> */
    public function toLibraryItem(): array
    {
        $media = $this->getFirstMedia('file');

        return [
            ...$this->toImage(),
            'title' => $this->title,
            'thumb' => $media?->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : (string) $media?->getUrl(),
            'usageCount' => $this->usageCount(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }

    /** Uses `withCount(self::USAGE_COUNTS)` when the list query loaded it, to avoid queries per asset. */
    public function usageCount(): int
    {
        return ($this->services_count ?? $this->services()->count())
            + ($this->before_services_count ?? $this->beforeServices()->count())
            + ($this->after_services_count ?? $this->afterServices()->count())
            + ($this->pages_count ?? $this->pages()->count())
            + ($this->content_pages_count ?? $this->contentPages()->count())
            + ($this->posts_count ?? $this->posts()->count())
            + ($this->content_posts_count ?? $this->contentPosts()->count());
    }

    /** @return list<array{label: string, href: string}> */
    public function usages(): array
    {
        $services = $this->services()->get(['id', 'title'])
            ->map(fn (Service $service) => ['label' => "Service: {$service->title}", 'href' => "/admin/services/{$service->id}/edit"]);
        $pairs = $this->beforeServices()->get(['id', 'title'])->map(fn (Service $service) => ['service' => $service, 'side' => 'before'])
            ->concat($this->afterServices()->get(['id', 'title'])->map(fn (Service $service) => ['service' => $service, 'side' => 'after']))
            ->map(fn (array $use) => ['label' => "Service: {$use['service']->title} ({$use['side']} photo)", 'href' => "/admin/services/{$use['service']->id}/edit"]);
        $pages = $this->pages()->get(['id', 'key', 'title'])
            ->map(fn (Page $page) => ['label' => "{$page->title} page (social image)", 'href' => "/admin/pages/{$page->key}"]);
        $sections = $this->contentPages()->get(['pages.id', 'pages.key', 'pages.title'])
            ->map(fn (Page $page) => ['label' => "{$page->title} page", 'href' => "/admin/pages/{$page->key}"]);

        $posts = $this->posts()->get(['id', 'title'])
            ->map(fn (Post $post) => ['label' => "Blog: {$post->title} (cover)", 'href' => "/admin/blog/{$post->id}/edit"]);
        $inPosts = $this->contentPosts()->get(['posts.id', 'posts.title'])
            ->map(fn (Post $post) => ['label' => "Blog: {$post->title}", 'href' => "/admin/blog/{$post->id}/edit"]);

        return [...$services, ...$pairs, ...$pages, ...$sections, ...$posts, ...$inPosts];
    }
}
