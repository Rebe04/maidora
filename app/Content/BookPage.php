<?php

namespace App\Content;

/**
 * Book online (/book): the booking wizard's words. The steps themselves (where, home,
 * when, details, review) are fixed; the owner edits the heading, the thank-you texts,
 * what visitors see when their suburb isn't covered, a reassuring line per step and the
 * trust panel beside the price. Only reachable while online booking
 * is switched on. Mirrored by `BookContent` in `resources/js/types/content.ts` and
 * `page-fields/book.ts`.
 */
class BookPage extends PageSchema
{
    public const KEY = 'book';

    public const TITLE = 'Book online';

    public const PATH = '/book';

    /** The trust panel beside the wizard can be switched off. */
    public const HIDEABLE = ['trust'];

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
                'intro' => 'Tell us about your home and the days and time that suit you, and we’ll call to arrange the rest. It takes about two minutes.',
            ],
            'success' => [
                'pending_title' => 'Thanks, your request is in.',
                'pending_body' => 'We’ll call you, usually within one business day, to agree the day, the time and your cleaner. Then we’ll confirm your booking by email. Nothing is booked or charged until then.',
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
            // One reassuring line under each step's heading, and the help line beside the steps.
            'guide' => [
                'where_note' => 'See your price before giving any personal details.',
                'home_note' => 'Your price updates as you choose. Nothing is charged online.',
                'when_note' => 'Tell us what suits you: the days, an arrival time and when to start.',
                'details_note' => 'We only use your details for this booking. Your address and access notes are shared with our team only.',
                'help_label' => 'Need help? Call',
            ],
            // Beside the wizard, under the price.
            'trust' => [
                'visible' => true,
                'title' => 'Why Adelaide households book with Maidora',
                'items' => [
                    'Fully trained and vetted cleaners',
                    'Fully insured for your peace of mind',
                    'Over 10 years of cleaning experience',
                    'No lock-in contracts',
                    'Pay your cleaner on the day: nothing is charged online',
                ],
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

            'content.guide.where_note' => ['nullable', 'string', 'max:160'],
            'content.guide.home_note' => ['nullable', 'string', 'max:160'],
            'content.guide.when_note' => ['nullable', 'string', 'max:160'],
            'content.guide.details_note' => ['nullable', 'string', 'max:160'],
            'content.guide.help_label' => ['nullable', 'string', 'max:40'],

            'content.trust.visible' => ['required', 'boolean'],
            'content.trust.title' => $text(80),
            'content.trust.items' => $draft ? ['nullable', 'array', 'max:6'] : ['required', 'array', 'min:1', 'max:6'],
            'content.trust.items.*' => $text(90),
        ];
    }
}
