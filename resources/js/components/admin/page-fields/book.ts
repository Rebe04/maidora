import { area, text, type PageSectionConfig } from './types';

/** The Book online page editor's sections. Mirrors `App\Content\BookPage::rules()`. */
export const BOOK_SECTIONS: PageSectionConfig[] = [
    {
        key: 'hero',
        label: 'Hero',
        description: 'The top of the Book online page. The booking steps themselves are fixed.',
        fields: [
            text('eyebrow', 'Small heading', 40),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            area('intro', 'Introduction', 400),
        ],
    },
    {
        key: 'success',
        label: 'After booking',
        description:
            'What visitors read once they’ve booked: a request while bookings need your confirmation, a booking when they’re confirmed straight away.',
        fields: [
            text('pending_title', 'Request sent: title', 100),
            area('pending_body', 'Request sent: text', 300),
            text('confirmed_title', 'Booked: title', 100),
            area('confirmed_body', 'Booked: text', 300),
        ],
    },
    {
        key: 'unavailable',
        label: 'Suburb not covered',
        description: 'Shown when a visitor’s suburb isn’t one you clean (Service areas), with links to the quote form and Contact.',
        fields: [text('title', 'Title', 80), area('body', 'Text', 250)],
    },
    {
        key: 'review',
        label: 'Last step',
        description: 'A note above the booking terms (the terms themselves are in Online booking settings).',
        fields: [area('note', 'Note', 300)],
    },
];
