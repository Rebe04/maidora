<?php

namespace App\Content;

use App\Rules\AssetHasAltText;
use Illuminate\Validation\Rule;

/**
 * About Us (/about): the story, values, how Maidora works, a photo marquee
 * (E18), service areas and links on to Join Our Team and Contact. Mirrored by
 * `AboutContent` in `resources/js/types/content.ts` and `page-fields/about.ts`.
 */
class AboutPage extends PageSchema
{
    public const KEY = 'about';

    public const TITLE = 'About';

    public const CAN_HIDE = true;

    public const PATH = '/about';

    public const SEO_DEFAULTS = [
        'title' => 'About Maidora | House Cleaning in Adelaide',
        'description' => 'Meet Maidora Cleaning Services: a local Adelaide team cleaning homes with care, clear communication and attention to what matters to you.',
    ];

    public const PENDING = ['Your story, values and photos of you or your team'];

    /** Icons a value card can use (they map to icons in `about.tsx`). */
    public const ICONS = ['heart', 'shield', 'sparkles', 'clock', 'leaf', 'home'];

    public static function defaults(): array
    {
        $photo = ['image' => null];

        return [
            'hero' => [
                'eyebrow' => 'About Maidora',
                'title' => 'Cleaning With Care,',
                'title_emphasis' => 'Made in Adelaide',
                'intro' => 'Maidora began with a simple idea: a clean home should give you time back, without the guesswork. We clean homes across Adelaide the way we’d want our own looked after.',
                'image' => null,
            ],
            'story' => [
                'eyebrow' => 'Our story',
                'title' => 'Why We Started Maidora',
                'paragraphs' => [
                    'Too many families told us the same thing: finding a cleaner they could rely on felt harder than it should. Unclear prices, changing faces and jobs half done.',
                    'So we built Maidora around clear communication. We agree the scope before every clean, we turn up when we say we will, and we take care of the details you notice.',
                    'Today we help households right across Adelaide, from regular fortnightly visits to one-off deep cleans and moving days.',
                ],
                'signature' => 'The Maidora team',
                'image' => null,
            ],
            'values' => [
                'eyebrow' => 'What we value',
                'title' => 'The Way We Work',
                'items' => [
                    ['icon' => 'heart', 'title' => 'Care in the details', 'body' => 'We treat every home with respect and notice the little things that make it feel properly clean.'],
                    ['icon' => 'shield', 'title' => 'Trust and reliability', 'body' => 'Clear scope, honest communication and a team you can count on, visit after visit.'],
                    ['icon' => 'clock', 'title' => 'Respect for your time', 'body' => 'We arrive when agreed and work efficiently, so you can get on with your day.'],
                    ['icon' => 'leaf', 'title' => 'A healthier home', 'body' => 'Thoughtful products and methods that leave your home fresh, not overpowering.'],
                ],
            ],
            'how' => [
                'eyebrow' => 'How we work',
                'title' => 'Clear From Start to Finish',
                'steps' => [
                    ['title' => 'We listen', 'body' => 'You tell us about your home, your routine and the rooms that matter most.'],
                    ['title' => 'We agree the scope', 'body' => 'Before the first clean, you know exactly what will be done.'],
                    ['title' => 'We clean with care', 'body' => 'A consistent approach, checked against the agreed scope every time.'],
                    ['title' => 'We stay in touch', 'body' => 'Questions or changes? We adjust your plan so it keeps fitting your life.'],
                ],
            ],
            'gallery' => [
                'eyebrow' => 'Homes we care for',
                'title' => 'Fresh, Calm, Lived-In Homes',
                'photos' => array_fill(0, 6, $photo),
            ],
            'areas' => [
                'eyebrow' => 'Where we clean',
                'title' => 'Across Adelaide’s Suburbs',
                'body' => 'We clean homes throughout Adelaide’s northern, eastern, southern and western suburbs. Check whether we currently visit yours.',
                'cta' => 'Check My Suburb',
            ],
            'links' => [
                'careers_title' => 'Join Our Team',
                'careers_body' => 'Reliable, detail-minded and kind? We’d love to hear from you.',
                'careers_cta' => 'Apply to Join',
                'contact_title' => 'Get in Touch',
                'contact_body' => 'A question that isn’t about a quote? Send us a message.',
                'contact_cta' => 'Contact Us',
            ],
        ];
    }

    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];
        $list = fn (int $max) => $draft ? ['nullable', 'array', "max:{$max}"] : ['required', 'array', 'min:1', "max:{$max}"];
        $image = ['nullable', 'integer', 'exists:assets,id', ...($draft ? [] : [new AssetHasAltText])];

        return [
            'content.hero.eyebrow' => $text(40),
            'content.hero.title' => $text(80),
            'content.hero.title_emphasis' => $text(60),
            'content.hero.intro' => $text(400),
            'content.hero.image' => $image,

            'content.story.eyebrow' => $text(40),
            'content.story.title' => $text(100),
            'content.story.paragraphs' => $list(4),
            'content.story.paragraphs.*' => $text(500),
            'content.story.signature' => $text(60),
            'content.story.image' => $image,

            'content.values.eyebrow' => $text(40),
            'content.values.title' => $text(100),
            'content.values.items' => $list(4),
            'content.values.items.*' => ['array'],
            'content.values.items.*.icon' => [$draft ? 'nullable' : 'required', Rule::in(self::ICONS)],
            'content.values.items.*.title' => $text(60),
            'content.values.items.*.body' => $text(250),

            'content.how.eyebrow' => $text(40),
            'content.how.title' => $text(100),
            'content.how.steps' => $list(5),
            'content.how.steps.*' => ['array'],
            'content.how.steps.*.title' => $text(60),
            'content.how.steps.*.body' => $text(200),

            'content.gallery.eyebrow' => $text(40),
            'content.gallery.title' => $text(100),
            'content.gallery.photos' => ['nullable', 'array', 'max:12'],
            'content.gallery.photos.*' => ['array'],
            'content.gallery.photos.*.image' => $image,

            'content.areas.eyebrow' => $text(40),
            'content.areas.title' => $text(100),
            'content.areas.body' => $text(300),
            'content.areas.cta' => $text(40),

            'content.links.careers_title' => $text(60),
            'content.links.careers_body' => $text(200),
            'content.links.careers_cta' => $text(40),
            'content.links.contact_title' => $text(60),
            'content.links.contact_body' => $text(200),
            'content.links.contact_cta' => $text(40),
        ];
    }

    /** A value card whose icon isn't one we draw falls back to the sparkle. */
    protected static function afterHydrate(array $content): array
    {
        $content['values']['items'] = array_map(fn (array $item) => [
            ...$item,
            'icon' => in_array($item['icon'], self::ICONS, true) ? $item['icon'] : 'sparkles',
        ], $content['values']['items']);

        return $content;
    }
}
