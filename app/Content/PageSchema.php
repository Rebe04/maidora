<?php

namespace App\Content;

use App\Models\Asset;
use App\Support\RichText;

/**
 * The editable schema of one page (D1: structured fields per section).
 *
 * Each page subclass declares its sections and defaults, the validation rules
 * for drafts and for publishing, and which sections the owner may hide. The
 * hydration below lays stored content over those defaults so the React side
 * can trust the shape. Mirrored per page in `resources/js/types/content.ts`
 * and `resources/js/components/admin/page-fields/{key}.ts`.
 */
abstract class PageSchema
{
    public const KEY = '';

    /** The page's name in the admin. */
    public const TITLE = '';

    /** Public path of the page (for the admin's links and the SEO preview). */
    public const PATH = '/';

    /** @var array{title: string, description: string} */
    public const SEO_DEFAULTS = ['title' => '', 'description' => ''];

    /** @var list<string> Sections the owner may hide (each has a `visible` flag). */
    public const HIDEABLE = [];

    /** @var list<string> What still waits on the client (shown in the admin, never on the site). */
    public const PENDING = [];

    /** Whether the owner may take the whole page off the website (it then 404s and leaves the menus). */
    public const CAN_HIDE = false;

    /**
     * The item shape of lists whose default is empty (`section.field` => item),
     * so saved items keep their fields instead of being read as plain text.
     *
     * @var array<string, array<string, mixed>>
     */
    public const ITEM_SHAPES = [];

    /**
     * @return array<string, array<string, mixed>>
     */
    abstract public static function defaults(): array;

    /**
     * Drafts may be incomplete; publishing requires every field.
     *
     * @return array<string, array<int, mixed>>
     */
    abstract public static function rules(bool $draft = false): array;

    /**
     * Stored content laid over the defaults, field by field. Unknown keys are
     * dropped, lists are taken whole (an emptied list stays empty), list items
     * are coerced to the default item's shape, strings are never null and
     * image fields (null by default) hold an asset id or null.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, array<string, mixed>>
     */
    public static function hydrate(?array $stored): array
    {
        $content = [];

        foreach (static::defaults() as $section => $fields) {
            $saved = is_array($stored[$section] ?? null) ? $stored[$section] : [];

            foreach ($fields as $field => $default) {
                $shape = static::ITEM_SHAPES["{$section}.{$field}"] ?? null;
                $content[$section][$field] = array_key_exists($field, $saved)
                    ? static::hydrateValue($saved[$field], $default === [] && $shape !== null ? [$shape] : $default)
                    : $default;
            }
        }

        return static::afterHydrate($content);
    }

    /**
     * Page-specific clean-up after hydration (e.g. fixing a value that must
     * come from a fixed set).
     *
     * @param  array<string, array<string, mixed>>  $content
     * @return array<string, array<string, mixed>>
     */
    protected static function afterHydrate(array $content): array
    {
        return $content;
    }

    protected static function hydrateValue(mixed $value, mixed $default): mixed
    {
        return match (true) {
            $default === null => self::imageId($value),
            is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            // A default shaped like an editor document marks a rich-text field.
            is_array($default) && ($default['type'] ?? null) === 'doc' => RichText::sanitize($value),
            is_array($default) => self::hydrateList($value, $default),
            default => self::text($value),
        };
    }

    /**
     * @param  array<int, mixed>  $default
     * @return list<mixed>
     */
    private static function hydrateList(mixed $value, array $default): array
    {
        if (! is_array($value)) {
            return [];
        }

        $shape = isset($default[0]) && is_array($default[0]) ? $default[0] : null;

        return array_values(array_map(function (mixed $item) use ($shape) {
            if ($shape === null) {
                return self::text($item);
            }

            $item = is_array($item) ? $item : [];
            $hydrated = [];
            foreach ($shape as $key => $sample) {
                $hydrated[$key] = $sample === null ? self::imageId($item[$key] ?? null) : self::text($item[$key] ?? null);
            }

            return $hydrated;
        }, $value));
    }

    private static function imageId(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Every library image id the content uses (its `image` fields, at any depth).
     *
     * @param  array<string, mixed>|null  $content
     * @return list<int>
     */
    public static function assetIds(?array $content): array
    {
        $ids = [];
        $content ??= [];
        array_walk_recursive($content, function (mixed $value, string|int $key) use (&$ids) {
            if ($key === 'image' && is_numeric($value)) {
                $ids[] = (int) $value;
            }
        });

        return array_values(array_unique($ids));
    }

    /**
     * Clears image fields that point at images deleted since the content was
     * saved (an old revision being restored, for instance).
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function withoutMissingImages(array $content): array
    {
        $existing = Asset::query()->whereKey(self::assetIds($content))->pluck('id')->all();

        array_walk_recursive($content, function (mixed &$value, string|int $key) use ($existing) {
            if ($key === 'image' && $value !== null && ! in_array((int) $value, $existing, true)) {
                $value = null;
            }
        });

        return $content;
    }
}
