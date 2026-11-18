<?php

namespace App\Models;

use App\Content\HomePage;
use App\Content\PageSchema;
use App\Content\PageSchemas;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * An editable page: `content` is what the website shows, `draft_content` holds
 * unpublished edits, and every publish is kept as a revision to roll back to.
 */
class Page extends Model
{
    public const MAX_REVISIONS = 30;

    protected $fillable = ['key', 'title', 'content', 'draft_content', 'seo_title', 'meta_description', 'og_image_id', 'is_hidden', 'published_at', 'updated_by'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'draft_content' => 'array',
            'published_at' => 'datetime',
            'is_hidden' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Draft autosaves don't touch the public site, so only published changes invalidate the cache.
        static::created(fn () => DB::afterCommit(fn () => ContentCache::flush()));
        static::updated(function (Page $page) {
            if ($page->wasChanged(['content', 'seo_title', 'meta_description', 'og_image_id', 'is_hidden'])) {
                DB::afterCommit(fn () => ContentCache::flush());
            }
        });
        static::saved(function (Page $page) {
            if ($page->wasRecentlyCreated || $page->wasChanged(['content', 'draft_content'])) {
                $page->syncContentAssets();
            }
        });
    }

    /** The page for a registered key, created with its schema's defaults the first time. */
    public static function forKey(string $key): self
    {
        $schema = PageSchemas::for($key);

        return static::firstOrCreate(['key' => $key], [
            'title' => $schema::TITLE,
            'content' => $schema::defaults(),
            'published_at' => now(),
        ]);
    }

    public static function home(): self
    {
        return static::forKey(HomePage::KEY);
    }

    /** @return class-string<PageSchema> */
    public function schema(): string
    {
        return PageSchemas::for($this->key);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The image shown when the page is shared on social media. */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'og_image_id');
    }

    /** Library images placed in the page's sections, live or in the draft. */
    public function contentAssets(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class);
    }

    public function syncContentAssets(): void
    {
        $ids = [...PageSchema::assetIds($this->content), ...PageSchema::assetIds($this->draft_content)];

        $this->contentAssets()->sync(Asset::query()->whereKey($ids)->pluck('id')->all());
    }

    /** @param  array<string, mixed>  $content */
    public function saveDraft(array $content, User $by): void
    {
        $this->update(['draft_content' => $content, 'updated_by' => $by->id]);
    }

    public function discardDraft(): void
    {
        $this->update(['draft_content' => null]);
    }

    public function publish(User $by): void
    {
        if ($this->draft_content === null) {
            return;
        }

        DB::transaction(function () use ($by) {
            // Re-publishing what is already live adds no history entry.
            if ($this->draft_content != $this->content) {
                $this->revisions()->create(['content' => $this->draft_content, 'user_id' => $by->id]);
            }
            $this->update(['content' => $this->draft_content, 'draft_content' => null, 'published_at' => now(), 'updated_by' => $by->id]);

            $stale = $this->revisions()->orderByDesc('id')->pluck('id')->slice(self::MAX_REVISIONS);
            PageRevision::query()->whereIn('id', $stale)->delete();
        });
    }

    /** Loads a revision into the draft, minus images deleted since it was published. */
    public function restore(PageRevision $revision, User $by): void
    {
        $this->saveDraft(PageSchema::withoutMissingImages($revision->content), $by);
    }
}
