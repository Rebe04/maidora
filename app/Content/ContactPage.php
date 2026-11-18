<?php

namespace App\Content;

/**
 * Contact Us (/contact): a message form with editable topics, the business
 * contact details (from Business details) and a nudge towards the quote form
 * for visitors who really want a price. Mirrored by `ContactContent` in
 * `resources/js/types/content.ts` and `page-fields/contact.ts`.
 */
class ContactPage extends PageSchema
{
    public const KEY = 'contact';

    public const TITLE = 'Contact';

    public const CAN_HIDE = true;

    public const PATH = '/contact';

    public const SEO_DEFAULTS = [
        'title' => 'Contact Maidora | House Cleaning Adelaide',
        'description' => 'Get in touch with Maidora Cleaning Services in Adelaide. Send us a message, or request a tailored quote for your home.',
    ];

    public const PENDING = ['Your opening hours'];

    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Contact',
                'title' => 'We’d Love to',
                'title_emphasis' => 'Hear From You',
                'intro' => 'Questions, feedback or something about an existing clean: send us a message and we’ll get back to you, usually within one business day.',
            ],
            'form' => [
                'title' => 'Send Us a Message',
                'topics' => ['A general question', 'An existing booking', 'Feedback', 'Working with Maidora', 'Something else'],
                'submit' => 'Send Message',
                // The page adds a link to the privacy policy after this note.
                'privacy_note' => 'We only use your details to reply to your message.',
                'success_title' => 'Thanks, your message is on its way.',
                'success_body' => 'We’ll reply to the email you gave us, usually within one business day.',
            ],
            'details' => [
                'title' => 'Other Ways to Reach Us',
                'hours' => 'Monday to Friday, 8am – 5pm',
                'area_title' => 'Service area',
                'area_body' => 'Homes across Adelaide’s northern, eastern, southern and western suburbs.',
            ],
            'quote' => [
                'title' => 'Looking for a Price?',
                'body' => 'Our quote form asks the right questions about your home, so you get a tailored quote faster.',
                'cta' => 'Request a Quote',
            ],
        ];
    }

    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];
        $list = fn (int $max) => $draft ? ['nullable', 'array', "max:{$max}"] : ['required', 'array', 'min:1', "max:{$max}"];

        return [
            'content.hero.eyebrow' => $text(40),
            'content.hero.title' => $text(80),
            'content.hero.title_emphasis' => $text(60),
            'content.hero.intro' => $text(400),

            'content.form.title' => $text(80),
            'content.form.topics' => $list(8),
            'content.form.topics.*' => [...$text(80), 'distinct'],
            'content.form.submit' => $text(40),
            'content.form.privacy_note' => $text(200),
            'content.form.success_title' => $text(100),
            'content.form.success_body' => $text(250),

            'content.details.title' => $text(80),
            'content.details.hours' => $text(120),
            'content.details.area_title' => $text(40),
            'content.details.area_body' => $text(200),

            'content.quote.title' => $text(80),
            'content.quote.body' => $text(250),
            'content.quote.cta' => $text(40),
        ];
    }
}
