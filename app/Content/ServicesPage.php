<?php

namespace App\Content;

use App\Rules\AssetHasAltText;

/**
 * The services index (/services): an editorial hero, a large card per
 * published service (photo, tag, summary, "from $X" when prices are public)
 * and a "not sure?" card. The quote form and final call to action are the
 * home page's shared blocks. Mirrored by `ServicesContent` in
 * `resources/js/types/content.ts` and `page-fields/services.ts`.
 */
class ServicesPage extends PageSchema
{
    public const KEY = 'services';

    public const TITLE = 'Services';

    public const CAN_HIDE = true;

    public const PATH = '/services';

    public const SEO_DEFAULTS = [
        'title' => 'Cleaning Services Adelaide | Maidora Cleaning Services',
        'description' => 'Regular, once-off, move-in/move-out and event cleaning across Adelaide. Compare Maidora’s home cleaning services and request a tailored quote.',
    ];

    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Our services',
                'title' => 'Home Cleaning Services',
                'title_emphasis' => 'for Every Kind of Week',
                'intro' => 'Whether you want a fortnightly reset, a one-time deep clean, a fresh start in a new home or a tidy-up after a celebration, Maidora shapes each clean around your home and your priorities.',
                'primary_cta' => 'Get a Tailored Quote',
                'secondary_cta' => 'See All Services',
                'image' => null,
            ],
            'list' => [
                'eyebrow' => 'Choose your clean',
                'title' => 'Find the Right Clean for Your Home',
                'intro' => 'Every service starts with a conversation about your home, so the scope is clear before we arrive.',
                'card_cta' => 'Explore',
                'price_label' => 'From',
                'price_note' => 'For the minimum hours, then charged by the hour.',
            ],
            'help' => [
                'title' => 'Not Sure Which Service You Need?',
                'body' => 'Tell us about your home and what you would like cleaned. We’ll recommend the right service and prepare a tailored quote.',
                'cta' => 'Help Me Choose',
            ],
        ];
    }

    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];
        $image = ['nullable', 'integer', 'exists:assets,id', ...($draft ? [] : [new AssetHasAltText])];

        return [
            'content.hero.eyebrow' => $text(40),
            'content.hero.title' => $text(80),
            'content.hero.title_emphasis' => $text(60),
            'content.hero.intro' => $text(400),
            'content.hero.primary_cta' => $text(40),
            'content.hero.secondary_cta' => $text(40),
            'content.hero.image' => $image,

            'content.list.eyebrow' => $text(40),
            'content.list.title' => $text(100),
            'content.list.intro' => $text(300),
            'content.list.card_cta' => $text(30),
            'content.list.price_label' => $text(20),
            'content.list.price_note' => $text(120),

            'content.help.title' => $text(80),
            'content.help.body' => $text(250),
            'content.help.cta' => $text(40),
        ];
    }
}
