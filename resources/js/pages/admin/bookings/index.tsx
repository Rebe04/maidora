import { crewColor, formatDayOf, formatTimeOf } from '@/components/admin/bookings/shared';
import { formatMoney } from '@/components/admin/inbox/format';
import { EmptyInbox, ExportLink, Pagination, SearchBox, useInboxFilters } from '@/components/admin/inbox/inbox-list';
import { StatusBadge } from '@/components/admin/inbox/status';
import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type BookingRow, type CrewRef } from '@/types/bookings';
import { type Paginated } from '@/types/inbox';
import { Head, Link } from '@inertiajs/react';
import { CalendarDays, Plus, TriangleAlert } from 'lucide-react';

interface BookingsIndexProps {
    bookings: Paginated<BookingRow>;
    filters: { tab: string; crew: number | 'none' | null; search: string };
    counts: Record<string, number>;
    crews: CrewRef[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bookings', href: '/admin/bookings' }];

const TABS = [
    { value: 'pending', label: 'Pending', empty: 'No booking requests waiting.' },
    { value: 'upcoming', label: 'Upcoming', empty: 'No confirmed bookings coming up.' },
    { value: 'attention', label: 'Needs attention', empty: 'Nothing needs your attention.' },
    { value: 'past', label: 'Past', empty: 'No past bookings yet.' },
    { value: 'cancelled', label: 'Cancelled', empty: 'No cancelled or declined bookings.' },
];

const SELECT = 'border-input bg-paper text-ink h-10 rounded-full border px-4 text-sm';

export default function BookingsIndex({ bookings, filters, counts, crews }: BookingsIndexProps) {
    const query = { tab: filters.tab, crew: filters.crew === null ? '' : String(filters.crew), search: filters.search };
    const { visit, exportHref } = useInboxFilters('admin.bookings.index', query);
    const tab = TABS.find((entry) => entry.value === filters.tab) ?? TABS[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Bookings" />

            <div className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Bookings"
                    title="Bookings"
                    description="Requests to confirm, what’s coming up, and what needs sorting out."
                    actions={
                        <>
                            <Link
                                href={route('admin.bookings.calendar')}
                                className="border-line text-ink hover:border-teal/60 inline-flex h-11 items-center gap-2 rounded-full border px-5 text-sm font-semibold"
                            >
                                <CalendarDays aria-hidden="true" className="size-4" />
                                Calendar
                            </Link>
                            <Button asChild className="h-11 rounded-full px-6">
                                <Link href={route('admin.bookings.create')}>
                                    <Plus />
                                    Add booking
                                </Link>
                            </Button>
                        </>
                    }
                />

                <nav aria-label="Booking lists" className="-mx-1 mt-8 flex gap-1.5 overflow-x-auto px-1 pb-1 [scrollbar-width:none] lg:flex-wrap">
                    {TABS.map((entry) => {
                        const selected = entry.value === filters.tab;

                        return (
                            <button
                                key={entry.value}
                                type="button"
                                aria-pressed={selected}
                                onClick={() => visit({ tab: entry.value })}
                                className={cn(
                                    'inline-flex h-9 shrink-0 cursor-pointer items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap transition-colors',
                                    selected ? 'bg-teal-deep text-white' : 'text-ink hover:bg-paper',
                                )}
                            >
                                {entry.label}
                                <span className={cn('text-xs tabular-nums', selected ? 'text-white/80' : 'text-ink-soft')}>
                                    {counts[entry.value] ?? 0}
                                </span>
                            </button>
                        );
                    })}
                </nav>

                <div className="mt-4 flex flex-wrap items-center gap-2">
                    <SearchBox value={filters.search} onSearch={(search) => visit({ search })} placeholder="Search name, reference, suburb…" />
                    <label className="w-full sm:w-auto">
                        <span className="sr-only">Cleaner or team</span>
                        <select
                            value={query.crew}
                            onChange={(event) => visit({ crew: event.target.value })}
                            className={cn(SELECT, 'w-full sm:w-auto')}
                        >
                            <option value="">All cleaners and teams</option>
                            <option value="none">Not assigned</option>
                            {crews.map((crew) => (
                                <option key={crew.id} value={crew.id}>
                                    {crew.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <span className="hidden flex-1 sm:block" />
                    <ExportLink href={exportHref('admin.bookings.export')} />
                </div>

                {bookings.data.length === 0 ? (
                    <EmptyInbox title={filters.search ? 'No bookings match' : tab.empty}>
                        {filters.search
                            ? 'Try another name, reference or suburb.'
                            : 'New bookings from the website and the ones you add appear here.'}
                    </EmptyInbox>
                ) : (
                    <ul className="border-line bg-paper divide-line mt-6 divide-y rounded-[1.5rem] border">
                        {bookings.data.map((booking) => (
                            <li key={booking.id} className="relative flex flex-wrap items-center gap-x-4 gap-y-2 p-4 sm:flex-nowrap sm:px-5">
                                <div className="w-28 shrink-0">
                                    {booking.isRequest ? (
                                        <>
                                            <p className="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">
                                                Request
                                            </p>
                                            <p className="text-ink-soft mt-0.5 text-xs">Call to arrange</p>
                                        </>
                                    ) : (
                                        <>
                                            <p className="text-ink text-sm font-semibold">{formatDayOf(booking.startsAt)}</p>
                                            <p className="text-ink-soft text-xs">{booking.windowLabel}</p>
                                        </>
                                    )}
                                </div>
                                <div className="min-w-0 flex-1">
                                    <Link
                                        href={route('admin.bookings.show', booking.id)}
                                        className="text-ink hover:text-teal-deep block truncate font-semibold after:absolute after:inset-0"
                                    >
                                        {booking.customerName}
                                    </Link>
                                    <p className="text-ink-soft truncate text-sm">
                                        {booking.service} · {booking.suburb}
                                    </p>
                                    {booking.needsAttention && (
                                        <p className="mt-1 flex items-start gap-1.5 text-xs text-amber-800">
                                            <TriangleAlert aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
                                            <span className="min-w-0 break-words">{booking.attentionReason ?? 'Needs attention'}</span>
                                        </p>
                                    )}
                                </div>
                                <div className="flex shrink-0 items-center gap-3">
                                    <span className="text-ink-soft hidden items-center gap-1.5 text-xs md:inline-flex">
                                        <span
                                            aria-hidden="true"
                                            className={cn('size-2 rounded-full', booking.crew ? crewColor(booking.crew.color).dot : 'bg-ink-soft/30')}
                                        />
                                        {booking.crew ? `${booking.crew.name} · ${formatTimeOf(booking.startsAt)}` : 'Not assigned'}
                                    </span>
                                    {booking.price !== null && (
                                        <span
                                            className="text-ink hidden text-sm tabular-nums sm:inline"
                                            title={booking.priceIsFinal ? 'Final price' : 'Price booked'}
                                        >
                                            {formatMoney(booking.price)}
                                        </span>
                                    )}
                                    <StatusBadge status={booking.status} label={booking.statusLabel} />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination page={bookings} />
            </div>
        </AppLayout>
    );
}
