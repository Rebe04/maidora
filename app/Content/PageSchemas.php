<?php

namespace App\Content;

use InvalidArgumentException;

/** Every page the owner can edit from Pages, by key, in admin order. */
final class PageSchemas
{
    /** @var list<class-string<PageSchema>> */
    private const SCHEMAS = [
        HomePage::class,
        ServicesPage::class,
        PricesPage::class,
        AboutPage::class,
        CareersPage::class,
        ContactPage::class,
        BookPage::class,
        BlogPage::class,
        PrivacyPage::class,
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_map(fn (string $schema) => $schema::KEY, self::SCHEMAS);
    }

    /** @return list<class-string<PageSchema>> */
    public static function all(): array
    {
        return self::SCHEMAS;
    }

    /** @return class-string<PageSchema> */
    public static function for(string $key): string
    {
        foreach (self::SCHEMAS as $schema) {
            if ($schema::KEY === $key) {
                return $schema;
            }
        }

        throw new InvalidArgumentException("Unknown page [{$key}].");
    }
}
