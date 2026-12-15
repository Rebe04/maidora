import { ABOUT_ICONS } from '@/types/content';
import { area, eyebrow, image, list, text, type PageSectionConfig } from './types';

/** The About page editor's sections. Mirrors `App\Content\AboutPage::rules()`. */
export const ABOUT_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Hero',
        description: 'The top of the About page.',
        fields: [
            text('eyebrow', 'Small heading', 40),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            area('intro', 'Introduction', 400),
            image('image', 'Photo', 'A portrait photo of you, your team or a home you care for.'),
        ],
    },
    {
        key: 'story',
        label: 'Our story',
        description: 'How Maidora began, in your words.',
        anchor: 'story',
        fields: [
            eyebrow,
            text('title', 'Title', 100),
            list('paragraphs', 'Paragraphs', 4, 500, 'Add paragraph'),
            text('signature', 'Signed by', 60, 'e.g. your name, or “The Maidora team”.'),
            image('image', 'Photo', 'Shown in an arched frame beside the story.'),
        ],
    },
    {
        key: 'values',
        label: 'Values',
        description: 'What Maidora stands for: three or four cards.',
        anchor: 'values',
        fields: [
            eyebrow,
            text('title', 'Title', 100),
            {
                key: 'items',
                label: 'Values',
                type: 'repeater',
                max: 4,
                addLabel: 'Add value',
                itemFields: [
                    { key: 'icon', label: 'Icon', type: 'select', options: ABOUT_ICONS },
                    text('title', 'Title', 60),
                    area('body', 'Text', 250),
                ],
            },
        ],
    },
    {
        key: 'how',
        label: 'How we work',
        description: 'The numbered band on dark teal.',
        anchor: 'how-we-work',
        fields: [
            eyebrow,
            text('title', 'Title', 100),
            {
                key: 'steps',
                label: 'Steps',
                type: 'repeater',
                max: 5,
                addLabel: 'Add step',
                itemFields: [text('title', 'Title', 60), area('body', 'Text', 200)],
            },
        ],
    },
    {
        key: 'gallery',
        label: 'Photo band',
        description: 'Photos that drift slowly across the page. Real photos of your work look best.',
        anchor: 'gallery',
        fields: [
            eyebrow,
            text('title', 'Title', 100),
            {
                key: 'photos',
                label: 'Photos',
                type: 'repeater',
                max: 12,
                addLabel: 'Add photo',
                itemFields: [image('image', 'Photo')],
            },
        ],
    },
    {
        key: 'areas',
        label: 'Where we clean',
        description: 'The button opens the suburb checker on the home page.',
        anchor: 'about-areas',
        fields: [eyebrow, text('title', 'Title', 100), area('body', 'Text', 300), text('cta', 'Button', 40)],
    },
    {
        key: 'links',
        label: 'Join Our Team & Contact',
        description: 'The two cards at the end of the page.',
        anchor: 'about-links',
        fields: [
            text('careers_title', 'Join Our Team title', 60),
            area('careers_body', 'Join Our Team text', 200),
            text('careers_cta', 'Join Our Team button', 40),
            text('contact_title', 'Contact title', 60),
            area('contact_body', 'Contact text', 200),
            text('contact_cta', 'Contact button', 40),
        ],
    },
];
