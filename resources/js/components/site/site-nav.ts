/** The public site's navigation, shared by the header and the footer (plan §6.1). */
export interface NavLink {
    label: string;
    href: string;
    /** A short line under the label in the About menu. */
    description?: string;
}

export const SERVICES_INDEX: NavLink = { label: 'Services', href: '/services' };
export const PRICES: NavLink = { label: 'Prices', href: '/prices' };
export const BLOG: NavLink = { label: 'Blog', href: '/blog' };
/** The jobs page (still at /careers): in the main bar, not under About. */
export const JOIN: NavLink = { label: 'Join Our Team', href: '/careers' };

const ABOUT_US: NavLink = { label: 'About Us', href: '/about', description: 'Our story and how we work' };
const CONTACT: NavLink = { label: 'Contact', href: '/contact', description: 'Questions and feedback' };

/** The About ▾ menu. */
export const ABOUT_LINKS: NavLink[] = [ABOUT_US, CONTACT];

/** Footer: the company pages. */
export const COMPANY_LINKS: NavLink[] = [
    ...[ABOUT_US, JOIN, CONTACT].map(({ label, href }) => ({ label, href })),
    PRICES,
    BLOG,
    { label: 'Privacy Policy', href: '/privacy-policy' },
];

/** Footer: sections of the home page. */
export const EXPLORE_LINKS: NavLink[] = [
    { label: 'Why Maidora', href: '/#why-maidora' },
    { label: 'How It Works', href: '/#how-it-works' },
    { label: 'Service Areas', href: '/#service-areas' },
    { label: 'FAQs', href: '/#faqs' },
];

/** The path of a page URL, without query or hash. */
export const pathOf = (url: string) => url.split(/[?#]/)[0];

/** Whether `href` is the page at `url` (or, for a section index, one of its children). */
export function isCurrent(url: string, href: string) {
    return pathOf(url) === href;
}
