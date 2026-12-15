import { area, eyebrow, image, list, text, type PageSectionConfig } from './types';

/** The Join Our Team page editor's sections. Mirrors `App\Content\CareersPage::rules()`. */
export const CAREERS_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Hero',
        description: 'The top of the Join Our Team page.',
        fields: [
            text('eyebrow', 'Small heading', 40),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            area('intro', 'Introduction', 400),
            text('cta', 'Button', 40, 'Scrolls down to the application form.'),
            image('image', 'Photo', 'Optional: a photo of your team at work.'),
        ],
    },
    {
        key: 'why',
        label: 'Why work with us',
        description: 'Cards on what makes Maidora a good place to work.',
        anchor: 'why-work-with-us',
        fields: [
            eyebrow,
            text('title', 'Title', 100),
            {
                key: 'items',
                label: 'Reasons',
                type: 'repeater',
                max: 6,
                addLabel: 'Add reason',
                itemFields: [text('title', 'Title', 60), area('body', 'Text', 250)],
            },
        ],
    },
    {
        key: 'requirements',
        label: 'What we look for',
        description: 'What the role needs. Applicants answer the licence, car and police check questions in the form.',
        anchor: 'requirements',
        fields: [
            eyebrow,
            text('title', 'Title', 100),
            list('items', 'Requirements', 10, 150, 'Add requirement'),
            text('note', 'Note', 200, 'Optional, shown under the list.'),
        ],
    },
    {
        key: 'form',
        label: 'Application form',
        description: 'Applications are saved and emailed to the address in Business details, with a secure link to the CV.',
        anchor: 'apply',
        fields: [
            text('title', 'Title', 80),
            area('intro', 'Introduction', 250),
            text('submit', 'Send button', 40),
            area(
                'collection_notice',
                'Collection notice',
                500,
                'Tells applicants how you use and keep their details (required by Australian privacy law).',
            ),
            text('success_title', 'Thank-you title', 100),
            area('success_body', 'Thank-you text', 300),
        ],
    },
];
