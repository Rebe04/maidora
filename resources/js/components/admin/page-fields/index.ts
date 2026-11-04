import { ABOUT_SECTIONS } from './about';
import { BLOG_SECTIONS } from './blog';
import { BOOK_SECTIONS } from './book';
import { CAREERS_SECTIONS } from './careers';
import { CONTACT_SECTIONS } from './contact';
import { HOME_SECTIONS } from './home';
import { PRICES_SECTIONS } from './prices';
import { PRIVACY_SECTIONS } from './privacy';
import { SERVICES_SECTIONS } from './services';
import { type PageSectionConfig } from './types';

/** Each editable page's sections, by page key (`App\Content\PageSchemas`). */
export const PAGE_SECTIONS: Record<string, PageSectionConfig[]> = {
    home: HOME_SECTIONS,
    services: SERVICES_SECTIONS,
    prices: PRICES_SECTIONS,
    about: ABOUT_SECTIONS,
    careers: CAREERS_SECTIONS,
    contact: CONTACT_SECTIONS,
    book: BOOK_SECTIONS,
    blog: BLOG_SECTIONS,
    privacy: PRIVACY_SECTIONS,
};
