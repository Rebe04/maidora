<?php

namespace Database\Seeders;

use App\Content\HomePage;
use App\Models\Asset;
use App\Models\Page;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Imports the launch client logos (`database/seeders/clients/{slug}.png`, from the
 * owner's other business) into the media library and fills the home page's
 * "Client logos" section with them. Runs once (remembered in settings), and only
 * fills a section that has no logo images yet, so it never undoes the owner's edits.
 */
class ClientLogoSeeder extends Seeder
{
    public const DONE_SETTING = 'system.seeded_client_logos';

    /** The folder holding the logo files; tests point it at a fixture. */
    public static string $folder = __DIR__.'/clients';

    public function run(): void
    {
        if (Settings::get(self::DONE_SETTING)) {
            return;
        }

        DB::transaction(function () {
            $logos = [];
            foreach (HomePage::CLIENT_LOGOS as $slug => $name) {
                $file = static::$folder."/{$slug}.png";
                if (! is_file($file)) {
                    continue;
                }
                $asset = Asset::query()->firstWhere('title', $this->title($name)) ?? $this->import($name, $file);
                $logos[] = ['name' => $name, 'url' => '', 'image' => $asset->id];
            }

            $page = Page::home();
            $page->content = $this->fill($page->content, $logos);
            if ($page->draft_content !== null) {
                $page->draft_content = $this->fill($page->draft_content, $logos);
            }
            $page->save();

            Settings::set([self::DONE_SETTING => true]);
        });
    }

    /**
     * The content with the logos placed, unless its client section already shows an image.
     *
     * @param  array<string, mixed>  $content
     * @param  list<array{name: string, url: string, image: int}>  $logos
     * @return array<string, mixed>
     */
    private function fill(array $content, array $logos): array
    {
        $current = HomePage::hydrate($content)['clients'];
        $hasImage = collect($current['logos'])->contains(fn (array $logo) => $logo['image'] !== null);

        if ($logos === [] || $hasImage) {
            return $content;
        }

        $content['clients'] = [...$current, 'logos' => $logos];

        return $content;
    }

    private function title(string $name): string
    {
        return "Client logo: {$name}";
    }

    private function import(string $name, string $file): Asset
    {
        [$width, $height] = getimagesize($file);
        $asset = Asset::create([
            'title' => $this->title($name),
            'alt' => "{$name} logo",
            'focal_x' => 50,
            'focal_y' => 50,
            'width' => $width,
            'height' => $height,
        ]);
        $asset->addMedia($file)->preservingOriginal()->toMediaCollection('file');

        return $asset;
    }
}
