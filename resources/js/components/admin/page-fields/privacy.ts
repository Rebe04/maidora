import { area, eyebrow, richText, text, type PageSectionConfig } from './types';

/** The Privacy Policy editor's sections. Mirrors `App\Content\PrivacyPage::rules()`. */
export const PRIVACY_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Introduction',
        description: 'The heading at the top of the page. “Last updated” is added automatically when you publish.',
        fields: [eyebrow, text('title', 'Title', 80), area('intro', 'Introduction', 400)],
    },
    {
        key: 'body',
        label: 'Policy',
        description: 'The policy itself. Headings become the “On this page” links.',
        anchor: 'policy',
        fields: [richText('text', 'Policy text', 30000, 'Have it checked by your adviser before relying on it.')],
    },
    {
        key: 'contact',
        label: 'Contact note',
        description: 'The card after the policy; your email and phone come from Business details.',
        anchor: 'privacy-contact',
        fields: [text('title', 'Title', 80), area('body', 'Text', 300)],
    },
];
