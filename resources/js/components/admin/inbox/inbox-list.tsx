import { Sparkle } from '@/components/site/ui';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { type Paginated, type StatusCounts } from '@/types/inbox';
import { Link, router } from '@inertiajs/react';
import { Download, Search } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';

/**
 * Filter state for an inbox: each change visits the list again with the new query,
 * keeping scroll and form state. Empty values are left out of the URL.
 */
export function useInboxFilters<T extends { [K in keyof T]: string | null | undefined }>(routeName: string, filters: T) {
    // The latest filters, so a debounced search started before a tab change keeps that change.
    const latest = useRef(filters);
    latest.current = filters;

    const visit = (next: Partial<T>) => {
        router.get(route(routeName), cleanQuery({ ...latest.current, ...next }), { preserveState: true, preserveScroll: true, replace: true });
    };

    return { visit, exportHref: (exportRoute: string) => route(exportRoute, cleanQuery(filters)) };
}

/** Filter values as URL query parameters, leaving out the empty ones. */
export function cleanQuery(values: object): Record<string, string> {
    return Object.fromEntries(Object.entries(values).filter((entry): entry is [string, string] => typeof entry[1] === 'string' && entry[1] !== ''));
}

/** Status tabs with their counts. `null` is "All". */
export function StatusTabs({
    statuses,
    counts,
    active,
    onChange,
}: {
    statuses: { value: string; label: string }[];
    counts: StatusCounts;
    active: string | null;
    onChange: (status: string | null) => void;
}) {
    const tabs = [{ value: null as string | null, label: 'All' }, ...statuses];

    return (
        <nav
            aria-label="Filter by status"
            className="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 [scrollbar-width:none] lg:flex-wrap lg:overflow-visible"
        >
            {tabs.map((tab) => {
                const selected = active === tab.value;

                return (
                    <button
                        key={tab.label}
                        type="button"
                        aria-pressed={selected}
                        onClick={() => onChange(tab.value)}
                        className={cn(
                            'inline-flex h-9 shrink-0 cursor-pointer items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap transition-colors',
                            selected ? 'bg-teal-deep text-white' : 'text-ink hover:bg-paper',
                        )}
                    >
                        {tab.label}
                        <span className={cn('text-xs tabular-nums', selected ? 'text-white/80' : 'text-ink-soft')}>
                            {counts[tab.value ?? 'all'] ?? 0}
                        </span>
                    </button>
                );
            })}
        </nav>
    );
}

/** A search box that applies the term once the owner pauses typing. */
export function SearchBox({ value, onSearch, placeholder }: { value: string; onSearch: (term: string) => void; placeholder: string }) {
    const [term, setTerm] = useState(value);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const timer = window.setTimeout(() => onSearch(term), 350);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [term]);

    return (
        <label className="relative w-full sm:w-auto">
            <span className="sr-only">{placeholder}</span>
            <Search aria-hidden="true" className="text-ink-soft pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
            <Input
                type="search"
                value={term}
                onChange={(event) => setTerm(event.target.value)}
                placeholder={placeholder}
                className="h-10 w-full pl-9 sm:w-64"
            />
        </label>
    );
}

/** Downloads the rows that match the current filters (a plain link: it's a file, not a page). */
export function ExportLink({ href }: { href: string }) {
    return (
        <a
            href={href}
            className="border-line text-ink hover:border-teal/60 inline-flex h-10 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition-colors"
        >
            <Download aria-hidden="true" className="size-4" />
            Export CSV
        </a>
    );
}

export function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.last_page <= 1) return null;

    return (
        <nav aria-label="Pages" className="mt-6 flex items-center justify-between text-sm">
            {page.prev_page_url ? (
                <Link href={page.prev_page_url} className="text-teal-deep font-semibold hover:underline">
                    ← Newer
                </Link>
            ) : (
                <span />
            )}
            <span className="text-ink-soft">
                Page {page.current_page} of {page.last_page}
            </span>
            {page.next_page_url ? (
                <Link href={page.next_page_url} className="text-teal-deep font-semibold hover:underline">
                    Older →
                </Link>
            ) : (
                <span />
            )}
        </nav>
    );
}

export function EmptyInbox({ title, children }: { title: string; children?: ReactNode }) {
    return (
        <div className="border-line bg-paper mt-6 flex flex-col items-center rounded-[1.5rem] border px-6 py-16 text-center">
            <Sparkle className="text-teal size-8" />
            <h2 className="font-display text-ink mt-4 text-2xl">{title}</h2>
            {children && <p className="text-ink-soft mt-2 max-w-sm text-sm">{children}</p>}
        </div>
    );
}

/** A count of internal notes, shown on rows and cards that have any. */
export function NotesCount({ count }: { count: number }) {
    if (count === 0) return null;

    return (
        <span className="text-ink-soft text-xs">
            {count} {count === 1 ? 'note' : 'notes'}
        </span>
    );
}
