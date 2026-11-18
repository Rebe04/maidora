import { type SiteImageData } from './media';

/** Rooms of the "Room by Room" floor plan. Mirrors `App\Content\HomePage::ROOMS`. */
export const ROOMS = [
    { value: 'kitchen', label: 'Kitchen' },
    { value: 'bathroom', label: 'Bathrooms' },
    { value: 'living', label: 'Bedrooms & living' },
    { value: 'floors', label: 'Floors' },
    { value: 'whole', label: 'Whole home' },
] as const;

export type RoomKey = (typeof ROOMS)[number]['value'];

/** Image fields hold a media-library asset id; the page's `images` prop resolves them. */
export type ImageId = number | null;

/** A mark on rich text. Mirrors the whitelist in `App\Support\RichText`. */
export type RichTextMark = { type: 'bold' } | { type: 'italic' } | { type: 'link'; attrs: { href: string } };

/** A node of a rich-text document (the editor's JSON, sanitised on the server). */
export type RichTextNode =
    | { type: 'text'; text: string; marks?: RichTextMark[] }
    | { type: 'paragraph' | 'bulletList' | 'listItem' | 'blockquote'; content: RichTextNode[] }
    | { type: 'heading'; attrs: { level: 2 | 3 }; content: RichTextNode[] }
    | { type: 'orderedList'; attrs?: { start: number }; content: RichTextNode[] }
    | { type: 'horizontalRule' | 'hardBreak' }
    /** Blog: a library image (resolved through the page's `images`) and the quote call to action. */
    | { type: 'image'; attrs: { assetId: number; caption?: string } }
    | { type: 'quoteCta' };

/** Long-form content: Privacy and blog posts. A `type` (not an interface) so it fits Inertia form data. */
export type RichTextDoc = {
    type: 'doc';
    content: RichTextNode[];
};

/** Library images a page's content uses, keyed by asset id. */
export type ContentImages = Record<number, SiteImageData>;

/** A customer review on the home page. `rating` is a star count from `HomePage::RATINGS`. */
export interface Review {
    name: string;
    location: string;
    service: string;
    rating: string;
    text: string;
}

/**
 * Editable home page content. Mirrors `App\Content\HomePage::defaults()` and the
 * editor's field config (`components/admin/page-fields/home.ts`); change all three together.
 */
export interface HomeContent {
    hero: {
        eyebrow: string;
        title: string;
        title_emphasis: string;
        tagline: string;
        intro: string;
        primary_cta: string;
        secondary_cta: string;
        badges: string[];
        image: ImageId;
    };
    /** Shown after the hero; hidden on its own while there are no reviews. */
    reviews: { visible: boolean; eyebrow: string; title: string; intro: string; link: string; items: Review[] };
    /** Hidden on its own while no logo has an image. */
    clients: { visible: boolean; eyebrow: string; title: string; intro: string; logos: { name: string; url: string; image: ImageId }[] };
    ticker: { visible: boolean; items: string[] };
    approach: {
        visible: boolean;
        eyebrow: string;
        title: string;
        quote: string;
        body: string;
        not_list: string[];
        promise: string;
        cta: string;
        image: ImageId;
    };
    services: { eyebrow: string; title: string; intro: string; help_title: string; help_body: string; help_cta: string };
    scope: {
        visible: boolean;
        eyebrow: string;
        title: string;
        service_title: string;
        intro: string;
        promise: string;
        cta: string;
        card_title: string;
        card_note: string;
        tasks: { task: string; area: string; room: RoomKey }[];
        extra_task: string;
        extra_label: string;
    };
    why: { visible: boolean; eyebrow: string; title: string; cta: string; image: ImageId; reasons: { title: string; body: string }[] };
    steps: { visible: boolean; eyebrow: string; title: string; cta: string; steps: { title: string; body: string; image: ImageId }[] };
    areas: { visible: boolean; eyebrow: string; title: string; paragraphs: string[]; note: string; cta: string; map_caption: string };
    quote: {
        visible: boolean;
        eyebrow: string;
        title: string;
        intro: string;
        next_steps: string[];
        privacy_note: string;
        success_title: string;
        success_body: string;
    };
    faqs: { visible: boolean; eyebrow: string; title: string; intro: string; link: string };
    blog: { visible: boolean; eyebrow: string; title: string; cta: string };
    final_cta: {
        visible: boolean;
        kicker: string;
        title: string;
        body: string;
        primary_cta: string;
        secondary_cta: string;
        items: string[];
        image: ImageId;
    };
}

/** Home sections that service pages reuse (`PageRepository::SHARED_BLOCKS`). */
export type SharedBlocks = Pick<HomeContent, 'ticker' | 'scope' | 'steps' | 'quote' | 'faqs' | 'final_cta'>;

/** Services index content. Mirrors `App\Content\ServicesPage::defaults()` and `page-fields/services.ts`. */
export interface ServicesContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; intro: string; primary_cta: string; secondary_cta: string; image: ImageId };
    list: { eyebrow: string; title: string; intro: string; card_cta: string; price_label: string; price_note: string };
    help: { title: string; body: string; cta: string };
}

/** Prices page content. Mirrors `App\Content\PricesPage::defaults()` and `page-fields/prices.ts`. */
export interface PricesContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; intro: string };
    estimator: {
        eyebrow: string;
        title: string;
        intro: string;
        service_label: string;
        hours_label: string;
        frequency_label: string;
        result_label: string;
        saving_label: string;
        cta: string;
        note: string;
    };
    table: { title: string; intro: string; price_label: string };
    factors: { eyebrow: string; title: string; items: { title: string; body: string }[] };
    extras: { title: string; intro: string; ask_label: string };
    hidden: { title: string; body: string; cta: string };
    disclaimer: { text: string };
    faqs: { eyebrow: string; title: string; intro: string; link: string };
}

/** Value-card icons. Mirrors `App\Content\AboutPage::ICONS`. */
export const ABOUT_ICONS = [
    { value: 'heart', label: 'Heart' },
    { value: 'shield', label: 'Shield' },
    { value: 'sparkles', label: 'Sparkles' },
    { value: 'clock', label: 'Clock' },
    { value: 'leaf', label: 'Leaf' },
    { value: 'home', label: 'Home' },
] as const;

export type AboutIcon = (typeof ABOUT_ICONS)[number]['value'];

/** About page content. Mirrors `App\Content\AboutPage::defaults()` and `page-fields/about.ts`. */
export interface AboutContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; intro: string; image: ImageId };
    story: { eyebrow: string; title: string; paragraphs: string[]; signature: string; image: ImageId };
    values: { eyebrow: string; title: string; items: { icon: AboutIcon; title: string; body: string }[] };
    how: { eyebrow: string; title: string; steps: { title: string; body: string }[] };
    gallery: { eyebrow: string; title: string; photos: { image: ImageId }[] };
    areas: { eyebrow: string; title: string; body: string; cta: string };
    links: { careers_title: string; careers_body: string; careers_cta: string; contact_title: string; contact_body: string; contact_cta: string };
}

/** Careers page content. Mirrors `App\Content\CareersPage::defaults()` and `page-fields/careers.ts`. */
export interface CareersContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; intro: string; cta: string; image: ImageId };
    why: { eyebrow: string; title: string; items: { title: string; body: string }[] };
    requirements: { eyebrow: string; title: string; items: string[]; note: string };
    form: { title: string; intro: string; submit: string; collection_notice: string; success_title: string; success_body: string };
}

/** The blog's own copy. Mirrors `App\Content\BlogPage::defaults()` and `page-fields/blog.ts`. */
export interface BlogContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; intro: string };
    list: { all_label: string; featured_label: string; empty_title: string; empty_body: string; empty_cta: string };
    post: { cta_title: string; cta_body: string; cta_button: string; related_title: string; share_label: string };
}

/** Contact page content. Mirrors `App\Content\ContactPage::defaults()` and `page-fields/contact.ts`. */
export interface ContactContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; intro: string };
    form: { title: string; topics: string[]; submit: string; privacy_note: string; success_title: string; success_body: string };
    details: { title: string; hours: string; area_title: string; area_body: string };
    quote: { title: string; body: string; cta: string };
}

/** Book online page content. Mirrors `App\Content\BookPage::defaults()` and `page-fields/book.ts`. */
export interface BookContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; intro: string };
    success: { pending_title: string; pending_body: string; confirmed_title: string; confirmed_body: string };
    unavailable: { title: string; body: string };
    review: { note: string };
    /** A line under each step's heading (empty: none) and the label before the phone number. */
    guide: { where_note: string; home_note: string; when_note: string; details_note: string; help_label: string };
    trust: { visible: boolean; title: string; items: string[] };
}

/** Home sections another page reuses, with the images they show (`PublicPages::sharedBlocks()`). */
export interface SharedBlockProps {
    blocks: SharedBlocks;
    blockImages: ContentImages;
}

/** Privacy Policy content. Mirrors `App\Content\PrivacyPage::defaults()` and `page-fields/privacy.ts`. */
export interface PrivacyContent {
    hero: { eyebrow: string; title: string; intro: string };
    body: { text: RichTextDoc };
    contact: { title: string; body: string };
}

/** Looks up an image field's asset; null when unset or deleted. */
export function imageFor(images: ContentImages, id: ImageId): SiteImageData | null {
    return id === null ? null : (images[id] ?? null);
}

export interface PageSeo {
    title: string;
    description: string;
    image: SiteImageData | null;
}
