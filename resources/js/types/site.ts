import { type SiteImageData } from './media';

/** Mirrors `App\Enums\ServiceIcon`. */
export type ServiceIconName =
    | 'repeat'
    | 'calendar-check'
    | 'key-round'
    | 'party-popper'
    | 'sparkles'
    | 'house'
    | 'building-2'
    | 'leaf'
    | 'sofa'
    | 'shower-head';

export interface Service {
    id: number;
    slug: string;
    path: string;
    title: string;
    shortTitle: string;
    heading: string;
    tag: string;
    summary: string;
    cta: string;
    icon: ServiceIconName;
    /** Recurring services ask "how often?" in the quote form. */
    asksFrequency: boolean;
    /** Can be booked online (shown only while online booking is on). */
    bookable: boolean;
    /** Card, menu and page hero photo; also the social sharing image. */
    image: SiteImageData | null;
    /** Real before/after photos; null until both are set (the slider stays hidden). */
    beforeAfter: { before: SiteImageData; after: SiteImageData } | null;
    seoTitle: string;
    metaDescription: string;
    highlights: string[];
}

/** A suburb Maidora cleans (`App\Content\ServiceAreaRepository::forChecker()`). */
export interface ServiceAreaOption {
    suburb: string;
    postcode: string;
    region: 'north' | 'east' | 'south' | 'west' | 'central';
}

/** What the public pages know about prices (`App\Content\PriceRepository::public()`). */
export interface PublicPrices {
    /** False until the owner switches prices on: then `services` is empty. */
    visible: boolean;
    /** Percent off recurring visits. */
    discounts: { weekly: number; fortnightly: number };
    /**
     * By service slug, in cents without the booking fee: `from` is the lowest price for the minimum hours,
     * `rateCard` how the service is charged, and `table` is keyed `minutes|frequency`.
     */
    services: Record<string, { from: number; rateCard: string; table: Record<string, number> }>;
    /** `minutes` is the time each extra adds. */
    extras: { name: string; description: string | null; unit: string | null; minutes: number }[];
}

export interface Faq {
    question: string;
    answer: string;
}

export interface Contact {
    email?: string;
    phone?: string;
    /** The office address on one line (`Settings::address()`). */
    address?: string;
}

/** A blog category link (`App\Models\Category::toLink()`). */
export interface CategoryLink {
    id: number;
    name: string;
    slug: string;
    path: string;
}

/** A post in a list (`App\Models\Post::toCard()`). */
export interface PostCard {
    id: number;
    slug: string;
    path: string;
    title: string;
    excerpt: string;
    cover: SiteImageData | null;
    category: CategoryLink | null;
    /** ISO 8601; null only in the admin preview of a new draft. */
    publishedAt: string | null;
    readingMinutes: number;
    isFeatured: boolean;
}

/** The article page's post (`App\Models\Post::toPublicArray()`). */
export interface PostArticle extends PostCard {
    body: import('./content').RichTextDoc;
    /** Library images the body shows, by asset id. */
    images: Record<number, SiteImageData>;
    author: string | null;
    updatedAt: string | null;
    seoTitle: string;
    metaDescription: string;
}
