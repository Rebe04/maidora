<?php

namespace App\Content;

/**
 * The Prices page (hourly rates + estimator, Fase 7H). The amounts come from
 * each service's rate and Prices in the admin; this schema holds the words
 * around them, including the version shown while prices are hidden. Mirrored by `PricesContent` in
 * `resources/js/types/content.ts` and `page-fields/prices.ts`.
 */
class PricesPage extends PageSchema
{
    public const KEY = 'prices';

    public const TITLE = 'Prices';

    public const CAN_HIDE = true;

    public const PATH = '/prices';

    public const SEO_DEFAULTS = [
        'title' => 'House Cleaning Prices Adelaide | Maidora Cleaning Services',
        'description' => 'See hourly prices for regular, once-off, move-in/move-out and event cleaning in Adelaide, work out the price of your clean and book online or request a quote.',
    ];

    public const PENDING = ['The extras and the time each one adds (enter them in Prices)'];

    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Prices',
                'title' => 'Clear Prices,',
                'title_emphasis' => 'By the Hour',
                'intro' => 'Every Maidora clean is charged by the hour, so you pay for the time your home needs. Choose your hours below and see your price straight away.',
            ],
            'estimator' => [
                'eyebrow' => 'Estimator',
                'title' => 'Price Your Clean',
                'intro' => 'Choose a service, how often and how many hours to see your price.',
                'service_label' => 'Service',
                'hours_label' => 'How many hours',
                'frequency_label' => 'How often',
                'result_label' => 'Your price',
                'saving_label' => 'Includes your recurring discount',
                'cta' => 'Get a Quote',
                'note' => 'Charged per cleaner-hour: two cleaners for one hour count as two hours. Not sure how long you need? We suggest the hours for your home when you book.',
            ],
            'table' => [
                'title' => 'Hourly Rates',
                'intro' => 'The price of each service for its minimum hours. Every half hour after that is charged at the hourly rate.',
                'price_label' => 'From',
            ],
            'factors' => [
                'eyebrow' => 'How pricing works',
                'title' => 'What Affects the Price',
                'items' => [
                    ['title' => 'How long your clean takes', 'body' => 'You book cleaner-hours. The size of your home shapes how many you need, and we suggest them from your bedrooms and bathrooms.'],
                    ['title' => 'How often we visit', 'body' => 'Regular weekly or fortnightly visits keep homes easier to maintain, so they usually cost less per clean.'],
                    ['title' => 'Condition and priorities', 'body' => 'A first clean or a home that needs extra attention can take longer, so book a little more time and tell us what matters most.'],
                    ['title' => 'Extras', 'body' => 'Add-ons like inside the oven add their time to your clean, charged at the same hourly rate.'],
                ],
            ],
            'extras' => [
                'title' => 'Extras You Can Add',
                'intro' => 'Each extra adds its time to your clean, charged at your service’s hourly rate.',
                'ask_label' => 'Ask in your quote',
            ],
            'hidden' => [
                'title' => 'A Price That Fits Your Home',
                'body' => 'Rather than a one-size price list, we prepare a tailored quote around your home, your priorities and how often you’d like us to visit.',
                'cta' => 'Request a Tailored Quote',
            ],
            'disclaimer' => [
                'text' => 'Prices are in Australian dollars and include GST. The price of an online booking is fixed for the hours you book.',
            ],
            'faqs' => [
                'eyebrow' => 'Pricing questions',
                'title' => 'Questions About Prices',
                'intro' => 'Can’t see your question? Ask it in your quote request and we’ll answer it with your quote.',
                'link' => 'Ask in your quote request',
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

            'content.estimator.eyebrow' => $text(40),
            'content.estimator.title' => $text(80),
            'content.estimator.intro' => $text(250),
            'content.estimator.service_label' => $text(30),
            'content.estimator.hours_label' => $text(30),
            'content.estimator.frequency_label' => $text(30),
            'content.estimator.result_label' => $text(40),
            'content.estimator.saving_label' => $text(80),
            'content.estimator.cta' => $text(40),
            'content.estimator.note' => $text(250),

            'content.table.title' => $text(80),
            'content.table.intro' => $text(250),
            'content.table.price_label' => $text(20),

            'content.factors.eyebrow' => $text(40),
            'content.factors.title' => $text(80),
            'content.factors.items' => $list(6),
            'content.factors.items.*' => ['array'],
            'content.factors.items.*.title' => $text(60),
            'content.factors.items.*.body' => $text(250),

            'content.extras.title' => $text(80),
            'content.extras.intro' => $text(200),
            'content.extras.ask_label' => $text(40),

            'content.hidden.title' => $text(80),
            'content.hidden.body' => $text(300),
            'content.hidden.cta' => $text(40),

            'content.disclaimer.text' => $text(400),

            'content.faqs.eyebrow' => $text(40),
            'content.faqs.title' => $text(100),
            'content.faqs.intro' => $text(250),
            'content.faqs.link' => $text(60),
        ];
    }
}
