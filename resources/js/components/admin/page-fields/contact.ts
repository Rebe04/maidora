import { area, list, text, type PageSectionConfig } from './types';

/** The Contact page editor's sections. Mirrors `App\Content\ContactPage::rules()`. */
export const CONTACT_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Hero',
        description: 'The top of the Contact page.',
        fields: [
            text('eyebrow', 'Small heading', 40),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            area('intro', 'Introduction', 400),
        ],
    },
    {
        key: 'form',
        label: 'Message form',
        description: 'Messages are saved and emailed to the address in Business details.',
        anchor: 'contact-form',
        fields: [
            text('title', 'Title', 80),
            list('topics', 'Topics', 8, 80, 'Add topic', 'What visitors choose their message is about.'),
            text('submit', 'Send button', 40),
            text('privacy_note', 'Privacy note', 200),
            text('success_title', 'Thank-you title', 100),
            area('success_body', 'Thank-you text', 250),
        ],
    },
    {
        key: 'details',
        label: 'Contact details',
        description: 'Your email and phone come from Business details.',
        anchor: 'contact-details',
        fields: [
            text('title', 'Title', 80),
            text('hours', 'Opening hours', 120),
            text('area_title', 'Service area title', 40),
            area('area_body', 'Service area text', 200),
        ],
    },
    {
        key: 'quote',
        label: '“Looking for a price?” card',
        description: 'Sends visitors who want a price to the quote form.',
        anchor: 'contact-details',
        fields: [text('title', 'Title', 80), area('body', 'Text', 250), text('cta', 'Button', 40)],
    },
];
