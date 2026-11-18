/**
 * Lets CTAs anywhere on the page talk to the quote form (preselect a service,
 * focus the suburb field) without threading state through every section.
 */

/** A service slug, or `'unsure'`. */
export type QuoteServiceChoice = string;

const SELECT_SERVICE = 'maidora:select-service';
const FOCUS_SUBURB = 'maidora:focus-suburb';

export function selectQuoteService(service: QuoteServiceChoice) {
    window.dispatchEvent(new CustomEvent<QuoteServiceChoice>(SELECT_SERVICE, { detail: service }));
}

/** Focuses the form's suburb field, optionally filling it in (the suburb checker passes the match). */
export function focusQuoteSuburb(suburb?: string) {
    window.dispatchEvent(new CustomEvent<string | undefined>(FOCUS_SUBURB, { detail: suburb }));
}

/** The query key that carries a service choice to another page's quote form. */
const SERVICE_PARAM = 'service';

/**
 * The event is lost when the form is on another page, so a link there carries the
 * choice in its URL instead (`/#quote` → `/?service=unsure#quote`).
 */
export function withQuoteService(href: string, service: QuoteServiceChoice): string {
    // Only the quote form reads the choice (not online booking or Contact, where buttons go while it is hidden).
    if (!href.startsWith('/') || !href.endsWith('#quote')) return href;
    const [path, hash] = href.split('#');
    const separator = path.includes('?') ? '&' : '?';

    return `${path}${separator}${SERVICE_PARAM}=${encodeURIComponent(service)}${hash === undefined ? '' : `#${hash}`}`;
}

/** The service choice a link put in this page's URL (see `withQuoteService`). */
export function quoteServiceFromUrl(): QuoteServiceChoice | null {
    return new URLSearchParams(window.location.search).get(SERVICE_PARAM);
}

export function onQuoteServiceSelected(callback: (service: QuoteServiceChoice) => void): () => void {
    const listener = (event: Event) => callback((event as CustomEvent<QuoteServiceChoice>).detail);
    window.addEventListener(SELECT_SERVICE, listener);

    return () => window.removeEventListener(SELECT_SERVICE, listener);
}

/** Choices to carry into the quote form (the Prices estimator), using the form's own values. */
export interface QuotePrefill {
    service: QuoteServiceChoice;
    frequency: string;
}

const PREFILL = 'maidora:prefill-quote';

export function prefillQuote(prefill: QuotePrefill) {
    window.dispatchEvent(new CustomEvent<QuotePrefill>(PREFILL, { detail: prefill }));
}

export function onQuotePrefill(callback: (prefill: QuotePrefill) => void): () => void {
    const listener = (event: Event) => callback((event as CustomEvent<QuotePrefill>).detail);
    window.addEventListener(PREFILL, listener);

    return () => window.removeEventListener(PREFILL, listener);
}

export function onQuoteSuburbFocus(callback: (suburb?: string) => void): () => void {
    const listener = (event: Event) => callback((event as CustomEvent<string | undefined>).detail);
    window.addEventListener(FOCUS_SUBURB, listener);

    return () => window.removeEventListener(FOCUS_SUBURB, listener);
}
