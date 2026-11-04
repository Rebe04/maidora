import { formatDate, formatMoney, timeAgo } from '@/components/admin/inbox/format';
import {
    cleanQuery,
    EmptyInbox,
    ExportLink,
    NotesCount,
    Pagination,
    SearchBox,
    StatusTabs,
    useInboxFilters,
} from '@/components/admin/inbox/inbox-list';
import { StatusBadge, StatusSelect } from '@/components/admin/inbox/status';
import { PageHeader } from '@/components/admin/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type BoardColumn, type Option, type Paginated, type QuoteRow, type StatusCounts, type TeamMember } from '@/types/inbox';
import {
    DndContext,
    DragOverlay,
    MouseSensor,
    TouchSensor,
    useDraggable,
    useDroppable,
    useSensor,
    useSensors,
    type DragEndEvent,
    type DragStartEvent,
} from '@dnd-kit/core';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, GripVertical, KanbanSquare, List, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Filters {
    status: string | null;
    service: string | null;
    assigned: string | null;
    search: string;
}

interface QuotesIndexProps {
    view: 'list' | 'board';
    filters: Filters;
    counts: StatusCounts;
    services: Option[];
    statuses: Option[];
    team: TeamMember[];
    quotes?: Paginated<QuoteRow>;
    board?: BoardColumn[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Quote requests', href: '/admin/quotes' }];

const selectClass = 'border-input bg-paper text-ink h-10 w-full rounded-full border px-3.5 text-sm sm:w-auto sm:max-w-56';

function Meta({ quote }: { quote: QuoteRow }) {
    return (
        <p className="text-ink-soft mt-0.5 truncate text-sm">
            {quote.service} · {quote.suburb}
        </p>
    );
}

function QuoteListRow({ quote, statusLabel }: { quote: QuoteRow; statusLabel: string }) {
    return (
        <li className="focus-within:ring-teal relative flex items-center gap-3 rounded-xl px-3 py-3.5 focus-within:ring-2 sm:gap-4">
            <div className="min-w-0 flex-1">
                <Link
                    href={route('admin.quotes.show', quote.id)}
                    className="text-ink hover:text-teal-deep font-semibold after:absolute after:inset-0"
                >
                    {quote.name}
                </Link>
                <Meta quote={quote} />
                <p className="text-ink-soft mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                    <span suppressHydrationWarning>{timeAgo(quote.createdAt)}</span>
                    {quote.preferredDate && <span>Wants {formatDate(quote.preferredDate)}</span>}
                    {quote.assignee && <span>→ {quote.assignee}</span>}
                    <NotesCount count={quote.notesCount} />
                </p>
            </div>
            {quote.estimatedValue !== null && (
                <span className="text-ink hidden shrink-0 text-sm font-semibold tabular-nums sm:block">{formatMoney(quote.estimatedValue)}</span>
            )}
            <StatusBadge status={quote.status} label={statusLabel} />
        </li>
    );
}

/** What a card shows; also drawn under the pointer while it is dragged. */
function CardDetails({ quote }: { quote: QuoteRow }) {
    return (
        <div className="text-ink-soft mt-2.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
            {quote.estimatedValue !== null && <span className="text-ink font-semibold">{formatMoney(quote.estimatedValue)}</span>}
            {quote.preferredDate && (
                <span className="inline-flex items-center gap-1">
                    <CalendarDays aria-hidden="true" className="size-3.5" />
                    {formatDate(quote.preferredDate)}
                </span>
            )}
            {quote.assignee && (
                <span className="inline-flex items-center gap-1">
                    <UserRound aria-hidden="true" className="size-3.5" />
                    {quote.assignee}
                </span>
            )}
            <NotesCount count={quote.notesCount} />
        </div>
    );
}

const cardClass = 'border-line bg-paper relative rounded-2xl border p-3.5 shadow-[0_10px_24px_-20px_rgba(15,59,53,0.5)]';

function BoardCard({ quote, statuses }: { quote: QuoteRow; statuses: Option[] }) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, isDragging } = useDraggable({ id: quote.id, data: { status: quote.status } });

    return (
        <li ref={setNodeRef} className={cn(cardClass, isDragging && 'opacity-40')}>
            <div className="flex items-start gap-1">
                {/* Pointer and touch only: the status menu below is the keyboard (and screen reader) way to move a card. */}
                <button
                    ref={setActivatorNodeRef}
                    {...listeners}
                    {...attributes}
                    type="button"
                    tabIndex={-1}
                    aria-hidden="true"
                    className="text-ink-soft hover:text-ink -my-2 -ml-2.5 cursor-grab touch-none rounded-lg p-2.5 active:cursor-grabbing"
                >
                    <GripVertical className="size-4" />
                </button>
                <div className="min-w-0 flex-1">
                    <Link href={route('admin.quotes.show', quote.id)} className="text-ink hover:text-teal-deep block truncate font-semibold">
                        {quote.name}
                    </Link>
                    <Meta quote={quote} />
                </div>
            </div>
            <CardDetails quote={quote} />
            <div className="mt-3 flex items-center justify-between gap-2">
                <span className="text-ink-soft text-xs" suppressHydrationWarning>
                    {timeAgo(quote.createdAt)}
                </span>
                <StatusSelect
                    status={quote.status}
                    statuses={statuses}
                    url={route('admin.quotes.update', quote.id)}
                    label={`Status of ${quote.name}’s request`}
                    className="[&_select]:h-8 [&_select]:text-xs"
                />
            </div>
        </li>
    );
}

function Column({ column, statuses, filters }: { column: BoardColumn; statuses: Option[]; filters: Filters }) {
    const { setNodeRef, isOver } = useDroppable({ id: column.status });

    return (
        <section
            ref={setNodeRef}
            aria-label={`${column.label}: ${column.total}`}
            className={cn(
                'bg-linen/70 flex w-[17.5rem] shrink-0 snap-start flex-col rounded-[1.5rem] p-3 transition-colors',
                isOver && 'bg-mint/70 ring-teal ring-2',
            )}
        >
            <header className="flex items-center justify-between px-1.5 pb-3">
                <StatusBadge status={column.status} label={column.label} />
                <span className="text-ink-soft text-sm tabular-nums">{column.total}</span>
            </header>
            <ul className="flex min-h-24 flex-1 flex-col gap-2.5">
                {column.items.map((quote) => (
                    <BoardCard key={quote.id} quote={quote} statuses={statuses} />
                ))}
            </ul>
            {column.total > column.items.length && (
                <Link
                    href={route('admin.quotes.index', { ...cleanQuery(filters), view: 'list', status: column.status })}
                    className="text-teal-deep mt-3 px-1.5 text-sm font-semibold hover:underline"
                >
                    See all {column.total}
                </Link>
            )}
        </section>
    );
}

function Board({ board, statuses, filters }: { board: BoardColumn[]; statuses: Option[]; filters: Filters }) {
    const [columns, setColumns] = useState(board);
    useEffect(() => setColumns(board), [board]);
    const [dragged, setDragged] = useState<QuoteRow | null>(null);
    const sensors = useSensors(
        useSensor(MouseSensor, { activationConstraint: { distance: 6 } }),
        useSensor(TouchSensor, { activationConstraint: { delay: 200, tolerance: 8 } }),
    );

    const onDragStart = ({ active }: DragStartEvent) => {
        setDragged(columns.flatMap((column) => column.items).find((item) => item.id === active.id) ?? null);
    };

    const onDragEnd = ({ active, over }: DragEndEvent) => {
        setDragged(null);
        const from = active.data.current?.status as string | undefined;
        const to = over?.id as string | undefined;
        if (!from || !to || from === to) return;

        // Move the card at once; the server's answer (a fresh board) confirms it, and any failure puts it back.
        setColumns((current) => {
            const card = current.find((column) => column.status === from)?.items.find((item) => item.id === active.id);
            if (!card) return current;

            return current.map((column) =>
                column.status === from
                    ? { ...column, total: column.total - 1, items: column.items.filter((item) => item.id !== card.id) }
                    : column.status === to
                      ? { ...column, total: column.total + 1, items: [{ ...card, status: column.status }, ...column.items] }
                      : column,
            );
        });
        let saved = false;
        router.patch(
            route('admin.quotes.update', active.id),
            { status: to },
            { preserveScroll: true, preserveState: true, onSuccess: () => (saved = true), onFinish: () => !saved && setColumns(board) },
        );
    };

    return (
        <DndContext id="quotes-board" sensors={sensors} onDragStart={onDragStart} onDragEnd={onDragEnd} onDragCancel={() => setDragged(null)}>
            {/* No snapping while a card is dragged, so auto-scrolling to another column isn't pulled back. */}
            <div className={cn('-mx-4 mt-6 flex gap-3 overflow-x-auto px-4 pb-4 sm:-mx-8 sm:px-8', !dragged && 'snap-x snap-mandatory')}>
                {columns.map((column) => (
                    <Column key={column.status} column={column} statuses={statuses} filters={filters} />
                ))}
            </div>
            <DragOverlay>
                {dragged && (
                    <div className={cn(cardClass, 'w-[16rem] rotate-2 cursor-grabbing shadow-xl')}>
                        <p className="text-ink truncate font-semibold">{dragged.name}</p>
                        <Meta quote={dragged} />
                        <CardDetails quote={dragged} />
                    </div>
                )}
            </DragOverlay>
        </DndContext>
    );
}

export default function QuotesIndex({ view, filters, counts, services, statuses, team, quotes, board }: QuotesIndexProps) {
    const { visit, exportHref } = useInboxFilters('admin.quotes.index', filters);
    const labels = Object.fromEntries(statuses.map((status) => [status.value, status.label]));
    const filtered = Boolean(filters.status || filters.service || filters.assigned || filters.search);

    const switchView = (next: 'list' | 'board') =>
        router.get(route('admin.quotes.index'), { ...cleanQuery(filters), view: next }, { preserveScroll: true, replace: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Quote requests" />

            <div className={cn('mx-auto w-full px-4 py-8 sm:px-8', view === 'board' ? 'max-w-[110rem]' : 'max-w-5xl')}>
                <PageHeader
                    eyebrow="Inbox"
                    title="Quote requests"
                    description="Everyone who asked for a quote on the website. Move each one along as you follow it up."
                    actions={
                        <div role="group" aria-label="View" className="border-line bg-paper inline-flex rounded-full border p-1">
                            {(
                                [
                                    ['list', 'List', List],
                                    ['board', 'Board', KanbanSquare],
                                ] as const
                            ).map(([key, label, Icon]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={view === key}
                                    onClick={() => switchView(key)}
                                    className={cn(
                                        'inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full px-4 text-sm font-semibold transition-colors',
                                        view === key ? 'bg-teal-deep text-white' : 'text-ink hover:bg-linen',
                                    )}
                                >
                                    <Icon aria-hidden="true" className="size-4" />
                                    {label}
                                </button>
                            ))}
                        </div>
                    }
                />

                <div className="mt-8 flex flex-col gap-4">
                    {view === 'list' && (
                        <StatusTabs statuses={statuses} counts={counts} active={filters.status} onChange={(status) => visit({ status })} />
                    )}
                    <div className="flex flex-wrap items-center gap-2">
                        <SearchBox value={filters.search} onSearch={(search) => visit({ search })} placeholder="Search people or suburbs" />
                        <label className="min-w-0 flex-1 sm:flex-none">
                            <span className="sr-only">Service</span>
                            <select
                                value={filters.service ?? ''}
                                onChange={(event) => visit({ service: event.target.value || null })}
                                className={selectClass}
                            >
                                <option value="">All services</option>
                                {services.map((service) => (
                                    <option key={service.value} value={service.value}>
                                        {service.label}
                                    </option>
                                ))}
                                <option value="unsure">Not sure yet</option>
                            </select>
                        </label>
                        <label className="min-w-0 flex-1 sm:flex-none">
                            <span className="sr-only">Assigned to</span>
                            <select
                                value={filters.assigned ?? ''}
                                onChange={(event) => visit({ assigned: event.target.value || null })}
                                className={selectClass}
                            >
                                <option value="">Anyone</option>
                                <option value="me">Assigned to me</option>
                                <option value="none">Unassigned</option>
                                {team.map((member) => (
                                    <option key={member.id} value={String(member.id)}>
                                        {member.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="sm:ml-auto">
                            <ExportLink href={exportHref('admin.quotes.export')} />
                        </div>
                    </div>
                </div>

                {counts.all === 0 ? (
                    <EmptyInbox title="No quote requests yet">They’ll appear here as soon as someone asks for a quote on the website.</EmptyInbox>
                ) : view === 'board' && board ? (
                    <Board board={board} statuses={statuses} filters={filters} />
                ) : quotes && quotes.data.length > 0 ? (
                    <>
                        <ul className="border-line bg-paper divide-line mt-6 divide-y rounded-[1.5rem] border p-1 sm:p-2">
                            {quotes.data.map((quote) => (
                                <QuoteListRow key={quote.id} quote={quote} statusLabel={labels[quote.status] ?? quote.status} />
                            ))}
                        </ul>
                        <Pagination page={quotes} />
                    </>
                ) : (
                    <EmptyInbox title={filtered ? 'No quote requests match' : 'Nothing here'}>Try another status or clear the search.</EmptyInbox>
                )}
            </div>
        </AppLayout>
    );
}
