import { area, text, type PageSectionConfig } from './types';

/** The Blog page editor's sections. Mirrors `App\Content\BlogPage::rules()`. Posts are edited in Blog. */
export const BLOG_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Hero',
        description: 'The top of the blog’s main page.',
        fields: [
            text('eyebrow', 'Small heading', 40),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            area('intro', 'Introduction', 400),
        ],
    },
    {
        key: 'list',
        label: 'Article list',
        description: 'Labels of the list, and what shows before the first article is published.',
        anchor: 'articles',
        fields: [
            text('all_label', '“All” filter', 30),
            text('featured_label', 'Featured label', 30),
            text('empty_title', 'No articles yet: title', 100),
            area('empty_body', 'No articles yet: text', 250),
            text('empty_cta', 'No articles yet: button', 40, 'Goes to the Contact page.'),
        ],
    },
    {
        key: 'post',
        label: 'Around each article',
        description: 'The quote card an article can include, and the end of every article.',
        fields: [
            text('cta_title', 'Quote card title', 80),
            area('cta_body', 'Quote card text', 200),
            text('cta_button', 'Quote card button', 40),
            text('related_title', '“Keep reading” title', 60),
            text('share_label', 'Share label', 40),
        ],
    },
];
