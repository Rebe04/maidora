<?php

namespace Database\Seeders;

use App\Content\PageSchemas;
use App\Models\Asset;
use App\Models\Page;
use App\Models\Service;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Imports the curated launch photos into the media library and places them in
 * the design, filling only empty image slots. Each manifest photo is handled
 * once (remembered in settings), so re-running it in production never brings
 * back a photo the owner removed, swapped or renamed; photos added to the
 * manifest later are still picked up.
 */
class PhotoSeeder extends Seeder
{
    /** The manifest to import; tests point it at a fixture. */
    public static string $manifest = __DIR__.'/photos/photos.php';

    public const DONE_SETTING = 'system.seeded_photos';

    public function run(): void
    {
        $manifest = require static::$manifest;

        // A typo in a page key fails here, before anything is imported or placed.
        foreach ($manifest as $photo) {
            foreach (array_keys($photo['pages'] ?? []) as $key) {
                PageSchemas::for($key);
            }
        }

        DB::transaction(fn () => $this->place($manifest));
    }

    /** @param  list<array<string, mixed>>  $manifest */
    private function place(array $manifest): void
    {
        $folder = dirname(static::$manifest);
        $done = Settings::get(self::DONE_SETTING, []);
        /** @var array<string, Page> $pages */
        $pages = [];

        foreach ($manifest as $photo) {
            // Each placement is handled once: "file|page:about:hero.image", "file|service:slug".
            // (Older runs recorded the bare file name for its home and service placements.)
            $fresh = fn (string $target) => ! in_array("{$photo['file']}|{$target}", $done, true)
                && ! (in_array($photo['file'], $done, true) && (str_starts_with($target, 'page:home:') || str_starts_with($target, 'service:')));

            $placements = [];
            foreach (['home' => $photo['home'] ?? [], ...($photo['pages'] ?? [])] as $key => $paths) {
                foreach ($paths as $path) {
                    if ($fresh("page:{$key}:{$path}")) {
                        $placements[] = ['page' => $key, 'path' => $path];
                    }
                }
            }
            $slugs = array_values(array_filter($photo['services'] ?? [], fn (string $slug) => $fresh("service:{$slug}")));

            $done = [
                ...$done,
                ...array_map(fn (array $place) => "{$photo['file']}|page:{$place['page']}:{$place['path']}", $placements),
                ...array_map(fn (string $slug) => "{$photo['file']}|service:{$slug}", $slugs),
            ];

            $services = Service::query()->whereIn('slug', $slugs)->whereNull('image_asset_id')->get();
            $empty = array_filter($placements, function (array $place) use (&$pages) {
                $page = $pages[$place['page']] ??= Page::forKey($place['page']);

                return $this->isEmptySlot($page->content, $place['path'])
                    || ($page->draft_content !== null && $this->isEmptySlot($page->draft_content, $place['path']));
            });

            if ($empty === [] && $services->isEmpty()) {
                continue;
            }

            $asset = Asset::query()->firstWhere('title', $photo['title']) ?? $this->import($photo, "{$folder}/{$photo['file']}");

            foreach ($empty as $place) {
                $page = $pages[$place['page']];
                $content = $page->content;
                $draft = $page->draft_content;
                if ($this->isEmptySlot($content, $place['path'])) {
                    Arr::set($content, $place['path'], $asset->id);
                }
                if ($draft !== null && $this->isEmptySlot($draft, $place['path'])) {
                    Arr::set($draft, $place['path'], $asset->id);
                }
                $page->content = $content;
                $page->draft_content = $draft;
            }
            $services->each(fn (Service $service) => $service->update(['image_asset_id' => $asset->id]));
        }

        foreach ($pages as $page) {
            $page->save();
        }
        Settings::set([self::DONE_SETTING => array_values(array_unique($done))]);
    }

    /**
     * A slot is empty when it holds no image. List items (`steps.steps.2.image`)
     * must already exist, so a short list never grows a blank item.
     *
     * @param  array<string, mixed>  $content
     */
    private function isEmptySlot(array $content, string $path): bool
    {
        $parent = Str::beforeLast($path, '.');

        return Arr::get($content, $path) === null && (! str_contains($parent, '.') || Arr::has($content, $parent));
    }

    /** @param  array{title: string, alt: string, focal: array{0: int, 1: int}}  $photo */
    private function import(array $photo, string $file): Asset
    {
        [$width, $height] = getimagesize($file);

        return DB::transaction(function () use ($photo, $file, $width, $height) {
            $asset = Asset::create([
                'title' => $photo['title'],
                'alt' => $photo['alt'],
                'focal_x' => $photo['focal'][0],
                'focal_y' => $photo['focal'][1],
                'width' => $width,
                'height' => $height,
            ]);
            $asset->addMedia($file)->preservingOriginal()->toMediaCollection('file');

            return $asset;
        });
    }
}
