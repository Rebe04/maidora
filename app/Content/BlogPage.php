<?php

namespace App\Content;

/**
 * The blog's own copy: the index hero and empty state, plus the text around
 * every article (the quote card a post can embed, "keep reading", sharing).
 * Posts themselves live in `posts`. Mirrored by `BlogContent` in
 * `resources/js/types/content.ts` and `page-fields/blog.ts`.
 */
class BlogPage extends PageSchema
{
    public const KEY = 'blog';

    public const TITLE = 'Blog';

    public const CAN_HIDE = true;

    public const PATH = '/blog';

    public const SEO_DEFAULTS = [
        'title' => 'Cleaning Tips & News | Maidora Blog',
        'description' => 'Practical cleaning tips, home care guides and news from Maidora Cleaning Services in Adelaide.',
    ];

    public const PENDING = ['3–5 topics for your first articles'];

    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'The Maidora Blog',
                'title' => 'Tips for a',
                'title_emphasis' => 'Calmer, Cleaner Home',
                'intro' => 'Practical cleaning advice, room-by-room guides and a little behind the scenes from our Adelaide team.',
            ],
            'list' => [
                'all_label' => 'All articles',
                'featured_label' => 'Featured',
                'empty_title' => 'Our first articles are on their way',
                'empty_body' => 'We’re writing practical guides for Adelaide homes. In the meantime, ask us anything.',
                'empty_cta' => 'Contact Us',
            ],
            'post' => [
                'cta_title' => 'Want your home to feel like this?',
                'cta_body' => 'Tell us about your home and we’ll send a tailored quote, usually within one business day.',
                'cta_button' => 'Get a Tailored Quote',
                'related_title' => 'Keep Reading',
                'share_label' => 'Share this article',
            ],
        ];
    }

    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];

        return [
            'content.hero.eyebrow' => $text(40),
            'content.hero.title' => $text(80),
            'content.hero.title_emphasis' => $text(60),
            'content.hero.intro' => $text(400),

            'content.list.all_label' => $text(30),
            'content.list.featured_label' => $text(30),
            'content.list.empty_title' => $text(100),
            'content.list.empty_body' => $text(250),
            'content.list.empty_cta' => $text(40),

            'content.post.cta_title' => $text(80),
            'content.post.cta_body' => $text(200),
            'content.post.cta_button' => $text(40),
            'content.post.related_title' => $text(60),
            'content.post.share_label' => $text(40),
        ];
    }
}
