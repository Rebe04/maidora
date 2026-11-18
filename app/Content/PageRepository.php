<?php

namespace App\Content;

use App\Models\Asset;
use App\Models\Page;
use App\Support\ContentCache;
use Illuminate\Support\Arr;

class PageRepository
{
    /** Home sections that service pages reuse, so they are edited once. */
    public const SHARED_BLOCKS = ['ticker', 'scope', 'steps', 'quote', 'faqs', 'final_cta'];

    /**
     * A page's published content, hydrated over its schema's defaults.
     *
     * @return array<string, array<string, mixed>>
     */
    public function content(string $key): array
    {
        return ContentCache::remember("page:{$key}", fn () => PageSchemas::for($key)::hydrate($this->find($key)?->content));
    }

    /**
     * What the editor and the preview show: the draft if there is one.
     *
     * @return array<string, array<string, mixed>>
     */
    public function draft(string $key): array
    {
        $page = $this->find($key);

        return PageSchemas::for($key)::hydrate($page?->draft_content ?? $page?->content);
    }

    /** @return array{title: string, description: string, image: array<string, mixed>|null} */
    public function seo(string $key): array
    {
        return ContentCache::remember("page:{$key}:seo", function () use ($key) {
            $page = $this->find($key);
            $defaults = PageSchemas::for($key)::SEO_DEFAULTS;

            return [
                'title' => $page?->seo_title ?: $defaults['title'],
                'description' => $page?->meta_description ?: $defaults['description'],
                'image' => $page?->ogImage?->toImage(),
            ];
        });
    }

    /**
     * The library images a page's published content shows, keyed by asset id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function images(string $key): array
    {
        return ContentCache::remember("page:{$key}:images", fn () => $this->imagesFor(PageSchema::assetIds($this->content($key))));
    }

    /** When the page was last published (Privacy shows it as "Last updated"). */
    public function publishedAt(string $key): ?string
    {
        return ContentCache::remember("page:{$key}:published", fn () => $this->find($key)?->published_at?->toIso8601String());
    }

    /**
     * Pages the owner has taken off the website (only those whose schema allows it).
     *
     * @return list<string>
     */
    public function hiddenPages(): array
    {
        return ContentCache::remember('pages:hidden', function () {
            $hideable = array_map(fn (string $schema) => $schema::KEY, array_filter(PageSchemas::all(), fn (string $schema) => $schema::CAN_HIDE));

            return Page::query()->where('is_hidden', true)->whereIn('key', $hideable)->orderBy('key')->pluck('key')->all();
        });
    }

    public function isHidden(string $key): bool
    {
        return in_array($key, $this->hiddenPages(), true);
    }

    /**
     * Home sections the owner has switched off.
     *
     * @return list<string>
     */
    public function hiddenHomeSections(): array
    {
        $home = $this->home();

        return array_values(array_filter(HomePage::HIDEABLE, fn (string $section) => ! ($home[$section]['visible'] ?? true)));
    }

    /**
     * What the public header, footer and buttons need to skip hidden pages and
     * sections. `quote` is where "Get a quote" buttons lead: the quote form,
     * online booking or Contact, the first one that is on the website.
     *
     * @return array{hiddenPages: list<string>, hiddenSections: list<string>, quote: 'form'|'book'|'contact'}
     */
    public function navigation(bool $bookingsEnabled): array
    {
        $sections = $this->hiddenHomeSections();

        return [
            'hiddenPages' => $this->hiddenPages(),
            'hiddenSections' => $sections,
            'quote' => match (true) {
                ! in_array('quote', $sections, true) => 'form',
                $bookingsEnabled => 'book',
                ! $this->isHidden(ContactPage::KEY) => 'contact',
                default => 'form',
            },
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function home(): array
    {
        return $this->content(HomePage::KEY);
    }

    /** @return array<string, array<string, mixed>> */
    public function homeDraft(): array
    {
        return $this->draft(HomePage::KEY);
    }

    /** @return array{title: string, description: string, image: array<string, mixed>|null} */
    public function homeSeo(): array
    {
        return $this->seo(HomePage::KEY);
    }

    /**
     * The home's images. Service pages reuse them for the shared blocks.
     *
     * @return array<int, array<string, mixed>>
     */
    public function homeImages(): array
    {
        return $this->images(HomePage::KEY);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public function imagesFor(array $ids): array
    {
        return Asset::query()->with('media')->whereKey($ids)->get()
            ->mapWithKeys(fn (Asset $asset) => [$asset->id => $asset->toImage()])
            ->all();
    }

    /** @return array<string, array<string, mixed>> */
    public function sharedBlocks(): array
    {
        return Arr::only($this->home(), self::SHARED_BLOCKS);
    }

    private function find(string $key): ?Page
    {
        return Page::query()->where('key', $key)->first();
    }
}
