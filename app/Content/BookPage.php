<?php

namespace App\Content;

/**
 * Book online (/book): the booking wizard's words. The steps themselves (where, home,
 * when, details, review) are fixed; the owner edits the heading, the thank-you texts and
 * what visitors see when their suburb isn't covered. Only reachable while online booking
 * is switched on. Mirrored by `BookContent` in `resources/js/types/content.ts` and
 * `page-fields/book.ts`.
 */
class BookPage extends PageSchema
{
    public const KEY = 'book';

    public const TITLE = 'Book online';

    public const PATH = '/book';

    public const SEO_DEFAULTS = [
        'title' => 'Book a Clean Online | Maidora Cleaning Services Adelaide',
        'description' => 'Choose your clean and how many hours you need, see your price and pick an arrival time that suits you. Book a Maidora clean online in a few minutes.',
    ];

    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Book online',
                'title' => 'Book Your',
                'title_emphasis' => 'Clean',
                'intro' => 'Tell us about your home, pick a day and an arrival time, and we’ll take it from there. It takes about two minutes.',
            ],
            'success' => [
                'pending_title' => 'Thanks, your request is in.',
                'pending_body' => 'We’ll check our teams’ schedule and confirm your booking by email, usually within one business day. The time you chose is held for you meanwhile.',
                'confirmed_title' => 'You’re booked in.',
                'confirmed_body' => 'We’ve emailed you the details with a calendar invite. You can move or cancel your booking from the link in that email.',
            ],
            'unavailable' => [
                'title' => 'We don’t clean there yet',
                'body' => 'Request a quote and we’ll let you know if we can help, or get in touch.',
            ],
            'review' => [
                'note' => 'Nothing is charged now: you pay your cleaner on the day. Your price is fixed for the hours you book.',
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

            'content.success.pending_title' => $text(100),
            'content.success.pending_body' => $text(300),
            'content.success.confirmed_title' => $text(100),
            'content.success.confirmed_body' => $text(300),

            'content.unavailable.title' => $text(80),
            'content.unavailable.body' => $text(250),

            'content.review.note' => $text(300),
        ];
    }
}
