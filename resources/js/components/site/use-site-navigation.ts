import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';
import { pathOf } from './site-nav';

/**
 * Pages and home sections the owner has taken off the website, and where quote
 * buttons lead meanwhile. Shared on every request (`PageRepository::navigation()`).
 */
export interface SiteNavigation {
    hiddenPages: string[];
    hiddenSections: string[];
    /** The quote form while it is on the home page; otherwise online booking, or Contact. */
    quote: 'form' | 'book' | 'contact';
}

const EVERYTHING_SHOWN: SiteNavigation = { hiddenPages: [], hiddenSections: [], quote: 'form' };

/** Public paths of the pages the owner can hide, by page key (`PageSchema::CAN_HIDE`). */
const PAGE_KEYS: Record<string, string> = {
    '/services': 'services',
    '/prices': 'prices',
    '/about': 'about',
    '/careers': 'careers',
    '/contact': 'contact',
    '/blog': 'blog',
};

/** Home section ids that links point at (`/#faqs`), by section key. */
const SECTION_KEYS: Record<string, string> = {
    quote: 'quote',
    'why-maidora': 'why',
    'how-it-works': 'steps',
    'service-areas': 'areas',
    faqs: 'faqs',
    'whats-included': 'scope',
    reviews: 'reviews',
};

export function useSiteNavigation(): SiteNavigation {
    return usePage<{ site?: SiteNavigation }>().props.site ?? EVERYTHING_SHOWN;
}

/** Whether a link's target is on the website: its page isn't hidden, nor the home section it jumps to. */
export function useIsShown(): (href: string) => boolean {
    const { hiddenPages, hiddenSections } = useSiteNavigation();

    return useCallback(
        (href: string) => {
            const path = pathOf(href);
            const page = PAGE_KEYS[path] ?? (path.startsWith('/blog/') ? 'blog' : undefined);
            if (page && hiddenPages.includes(page)) return false;

            const hash = href.split('#')[1];
            const section = hash && (path === '' || path === '/') ? SECTION_KEYS[hash] : undefined;

            return !(section && hiddenSections.includes(section));
        },
        [hiddenPages, hiddenSections],
    );
}

/**
 * Where a "Get a quote" button leads. `formHref` is used while the quote form is on
 * the site: `#quote` on pages that show it, `/#quote` on the others. Inside online
 * booking pass `fromBooking`, so a hidden form sends people to Contact, not back to booking.
 */
export function useQuoteHref(formHref = '#quote', { fromBooking = false }: { fromBooking?: boolean } = {}): string {
    const { quote } = useSiteNavigation();

    if (quote === 'form') return formHref;

    return quote === 'book' && !fromBooking ? '/book' : '/contact';
}

/** Whether quote buttons still lead to the quote form (so they may preselect a service in it). */
export function useQuoteFormShown(): boolean {
    return useSiteNavigation().quote === 'form';
}
