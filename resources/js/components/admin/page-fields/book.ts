import { area, list, text, type PageSectionConfig } from './types';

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
        description: 'What visitors read once they’ve sent their request. Online bookings are requests your team arranges by phone.',
        fields: [
            text('pending_title', 'Request sent: title', 100),
            area('pending_body', 'Request sent: text', 300),
            text('confirmed_title', 'Booked: title', 100, 'Not shown at the moment: every online booking is a request.'),
            area('confirmed_body', 'Booked: text', 300, 'Not shown at the moment: every online booking is a request.'),
        ],
    },
    {
        key: 'unavailable',
        label: 'Suburb not covered',
        description: 'Shown when a visitor’s suburb isn’t one you clean (Service areas), with links to the quote form and Contact.',
        fields: [text('title', 'Title', 80), area('body', 'Text', 250)],
    },
    {
        key: 'guide',
        label: 'Step notes',
        description: 'A short reassuring line under each step’s heading. Leave one empty to show nothing there.',
        fields: [
            text('where_note', 'Step 1 (where and what)', 160),
            text('home_note', 'Step 2 (your home)', 160),
            text('when_note', 'Step 3 (days and time)', 160),
            text('details_note', 'Step 4 (your details)', 160),
            text('help_label', 'Help line before the phone number', 40, 'Shown beside the steps with the phone from Business details.'),
        ],
    },
    {
        key: 'trust',
        label: 'Trust panel',
        description: 'The short list beside the price, so visitors feel safe booking.',
        fields: [text('title', 'Title', 80), list('items', 'Points', 6, 90, 'Add point')],
    },
    {
        key: 'review',
        label: 'Last step',
        description: 'A note above the booking terms (the terms themselves are in Online booking settings).',
        fields: [area('note', 'Note', 300)],
    },
];
