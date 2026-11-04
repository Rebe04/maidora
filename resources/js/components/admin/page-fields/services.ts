import { area, eyebrow, image, text, type PageSectionConfig } from './types';

/** The services index editor's sections. Mirrors `App\Content\ServicesPage::rules()`. */
export const SERVICES_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Hero',
        description: 'The top of the services page.',
        fields: [
            text('eyebrow', 'Small heading', 40),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            area('intro', 'Introduction', 400),
            text('primary_cta', 'Main button', 40, 'Opens the quote form.'),
            text('secondary_cta', 'Second button', 40, 'Scrolls to the service cards.'),
            image('image', 'Photo', 'Optional. A portrait or square photo shown beside the headline.'),
        ],
    },
    {
        key: 'list',
        label: 'Service cards',
        description: 'The cards come from Services (photo, summary, “Ideal for”); edit the words around them here.',
        anchor: 'all-services',
        fields: [
            eyebrow,
            text('title', 'Title', 100),
            area('intro', 'Introduction', 300),
            text('card_cta', 'Card link text', 30, 'Followed by the service’s short name, e.g. “Explore Regular Cleaning”.'),
            text('price_label', 'Price label', 20, 'Shown before the price, e.g. “From”. Prices only show when they are switched on in Prices.'),
            text('price_note', 'Price note', 120),
        ],
    },
    {
        key: 'help',
        label: '“Not sure?” card',
        description: 'For visitors who don’t know which service they need. The button opens the quote form.',
        anchor: 'services-help',
        fields: [text('title', 'Title', 80), area('body', 'Text', 250), text('cta', 'Button', 40)],
    },
];
