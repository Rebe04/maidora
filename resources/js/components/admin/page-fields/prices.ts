import { area, eyebrow, text, type PageSectionConfig } from './types';

/** The Prices page editor's sections. Mirrors `App\Content\PricesPage::rules()`. Amounts are set in Prices. */
export const PRICES_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Hero',
        description: 'The top of the Prices page.',
        fields: [
            text('eyebrow', 'Small heading', 40),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            area('intro', 'Introduction', 400),
        ],
    },
    {
        key: 'estimator',
        label: 'Estimator',
        description: 'Shown while prices are switched on in Prices.',
        anchor: 'estimator',
        fields: [
            eyebrow,
            text('title', 'Title', 80),
            area('intro', 'Introduction', 250),
            text('service_label', 'Service label', 30),
            text('hours_label', 'Hours label', 30),
            text('frequency_label', 'Frequency label', 30),
            text('result_label', 'Result label', 40),
            text('saving_label', 'Discount note', 80, 'Shown when a weekly or fortnightly discount applies.'),
            text('cta', 'Button', 40, 'Carries the choices into the quote form.'),
            area('note', 'Note under the price', 250),
        ],
    },
    {
        key: 'table',
        label: 'Hourly rates',
        description: 'Each service’s price for its minimum hours and how it is charged. Shown while prices are switched on.',
        anchor: 'starting-prices',
        fields: [text('title', 'Title', 80), area('intro', 'Introduction', 250), text('price_label', 'Price label', 20)],
    },
    {
        key: 'hidden',
        label: 'While prices are hidden',
        description: 'Replaces the estimator and the hourly rates until prices are switched on.',
        anchor: 'estimator',
        fields: [text('title', 'Title', 80), area('body', 'Text', 300), text('cta', 'Button', 40)],
    },
    {
        key: 'factors',
        label: 'What affects the price',
        description: 'Cards explaining how a quote is worked out.',
        anchor: 'price-factors',
        fields: [
            eyebrow,
            text('title', 'Title', 80),
            {
                key: 'items',
                label: 'Factors',
                type: 'repeater',
                max: 6,
                addLabel: 'Add factor',
                itemFields: [text('title', 'Title', 60), area('body', 'Text', 250)],
            },
        ],
    },
    {
        key: 'extras',
        label: 'Extras',
        description: 'The extras themselves are set in Prices.',
        anchor: 'extras',
        fields: [
            text('title', 'Title', 80),
            area('intro', 'Introduction', 200),
            text('ask_label', 'Text instead of a price', 40, 'Used while prices are hidden.'),
        ],
    },
    {
        key: 'disclaimer',
        label: 'Price note',
        description: 'The small print under the prices.',
        anchor: 'extras',
        fields: [area('text', 'Text', 400, 'Say whether prices include GST once you know.')],
    },
    {
        key: 'faqs',
        label: 'FAQs',
        description: 'Questions marked “Show on the Prices page” in FAQs. The section hides when there are none.',
        anchor: 'faqs',
        fields: [eyebrow, text('title', 'Title', 100), area('intro', 'Introduction', 250), text('link', 'Link text', 60)],
    },
];
