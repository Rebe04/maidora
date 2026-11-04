<?php

namespace App\Support;

use App\Content\PageSchemas;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Public content is cached forever under a version number; any content save
 * bumps the version, so every page sees fresh content on its next request.
 * The key also carries a signature of the page schemas, so a deploy that adds
 * a section (or changes a default) never serves content cached in the old shape.
 */
class ContentCache
{
    private const VERSION_KEY = 'content:version';

    private static ?string $schemaSignature = null;

    public static function remember(string $key, Closure $callback): mixed
    {
        return Cache::rememberForever('content:'.self::schemaSignature().':'.self::version().':'.$key, $callback);
    }

    /** Changes whenever a page schema's defaults (and so its shape) change in code. */
    private static function schemaSignature(): string
    {
        return self::$schemaSignature ??= substr(md5((string) json_encode(array_map(
            fn (string $schema) => [$schema, $schema::defaults()],
            PageSchemas::all(),
        ))), 0, 10);
    }

    public static function flush(): void
    {
        Cache::add(self::VERSION_KEY, 0);
        Cache::increment(self::VERSION_KEY);
    }

    private static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 0);
    }
}
