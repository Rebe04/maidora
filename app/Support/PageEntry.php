<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;

/**
 * The Vite entries the root view preloads for an Inertia page.
 *
 * The page's own chunk is preloaded next to `app.tsx` to avoid a request
 * waterfall. Rollup sometimes emits a page without a manifest key of its own
 * (when the page shares a module with a lazily loaded chunk), and `@vite`
 * would then throw a 500. In that case the page is left out here and the
 * app's `import.meta.glob` still loads it.
 *
 * The stylesheet is listed as its own entry so it is a render-blocking
 * `<link>` in dev too: there `app.tsx` only injects it once its module graph
 * has loaded, and the SSR markup would flash unstyled until then. In a build
 * it is the same file as `app.tsx`'s CSS, and `@vite` drops the duplicate.
 */
final class PageEntry
{
    private const STYLES = 'resources/css/app.css';

    /** @var array<string, mixed>|null */
    private static ?array $manifest = null;

    private static ?string $manifestPath = null;

    /** Points at another manifest (tests); null goes back to the build's. */
    public static function useManifest(?string $path): void
    {
        self::$manifestPath = $path;
        self::$manifest = null;
    }

    /** @return list<string> */
    public static function for(string $component): array
    {
        $page = "resources/js/pages/{$component}.tsx";

        if (Vite::isRunningHot() || array_key_exists($page, self::manifest())) {
            return [self::STYLES, 'resources/js/app.tsx', $page];
        }

        return [self::STYLES, 'resources/js/app.tsx'];
    }

    /** @return array<string, mixed> */
    private static function manifest(): array
    {
        if (self::$manifest === null) {
            $path = self::$manifestPath ?? public_path('build/manifest.json');
            $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            self::$manifest = is_array($decoded) ? $decoded : [];
        }

        return self::$manifest;
    }
}
