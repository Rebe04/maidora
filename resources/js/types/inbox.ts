/** Shapes of the admin inboxes (quotes, messages, applications), as the inbox controllers send them. */

export interface Option {
    value: string;
    label: string;
}

export interface TeamMember {
    id: number;
    name: string;
}

export interface Note {
    id: number;
    body: string;
    /** A booking's note shown to its cleaner on "My jobs" (or written by them). */
    forCrew: boolean;
    author: string | null;
    userId: number | null;
    createdAt: string;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

/** Rows per status, plus `all`. */
export type StatusCounts = Record<string, number>;

export type QuoteStatus = 'new' | 'contacted' | 'quoted' | 'won' | 'lost' | 'spam';
export type MessageStatus = 'new' | 'replied' | 'archived';
export type ApplicationStatus = 'new' | 'reviewing' | 'interview' | 'hired' | 'declined';

export interface QuoteRow {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    suburb: string;
    service: string;
    status: QuoteStatus;
    /** In cents. */
    estimatedValue: number | null;
    assignee: string | null;
    preferredDate: string | null;
    notesCount: number;
    createdAt: string;
}

export interface QuoteDetail extends QuoteRow {
    frequency: string | null;
    bedrooms: string | null;
    bathrooms: string | null;
    priorities: string | null;
    assignedTo: number | null;
    statusChangedAt: string | null;
    sourceUrl: string | null;
    utm: Record<string, string> | null;
    /** The booking made from it, if any. */
    bookingId: number | null;
}

export interface BoardColumn {
    status: QuoteStatus;
    label: string;
    total: number;
    items: QuoteRow[];
}

export interface MessageRow {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    topic: string;
    excerpt: string;
    status: MessageStatus;
    notesCount: number;
    createdAt: string;
}

export interface MessageDetail extends MessageRow {
    message: string;
    sourceUrl: string | null;
}

export interface ApplicationRow {
    id: number;
    name: string;
    email: string;
    phone: string;
    suburb: string;
    status: ApplicationStatus;
    hasCar: boolean;
    hasCv: boolean;
    notesCount: number;
    createdAt: string;
}

export interface ApplicationDetail extends ApplicationRow {
    availability: Record<string, string[]>;
    experience: string | null;
    rightToWork: boolean;
    hasLicence: boolean;
    policeCheck: string;
    cv: { name: string; url: string } | null;
    deletesOn: string;
    sourceUrl: string | null;
}
