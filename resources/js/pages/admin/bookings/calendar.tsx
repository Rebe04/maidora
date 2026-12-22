import { addDays, clockOf, crewColor, dateOf, formatClock, formatDate, instantAt, minutesOf, weekdayOf } from '@/components/admin/bookings/shared';
import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { DndContext, type DragEndEvent, MouseSensor, TouchSensor, useDraggable, useDroppable, useSensor, useSensors } from '@dnd-kit/core';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus, Printer, TriangleAlert } from 'lucide-react';
import { type CSSProperties, type ReactNode, useEffect, useState } from 'react';

interface CalendarBooking {
    id: number;
    reference: string;
    customerName: string;
    suburb: string;
    service: string;
    startsAt: string;
    endsAt: string;
    windowLabel: string;
    crewId: number | null;
    status: string;
    statusLabel: string;
    needsAttention: boolean;
    /** A website request not arranged yet: its time is a placeholder. */
    isRequest: boolean;
}

interface CalendarCrew {
    id: number;
    name: string;
    color: string;
    isActive: boolean;
    hours: { weekday: number; start: string; end: string }[];
}

interface CalendarTimeOff {
    id: number;
    crewId: number | null;
    startsAt: string;
    endsAt: string;
    reason: string | null;
}

interface CalendarProps {
    view: 'day' | 'week' | 'month';
    date: string;
    from: string;
    to: string;
    today: string;
    bookings: CalendarBooking[];
    timeOff: CalendarTimeOff[];
    crews: CalendarCrew[];
}

/** A drop the server pushed back on (a clash), waiting for "Move anyway". */
interface PendingMove {
    booking: CalendarBooking;
    payload: { date: string; mode: 'exact'; start_time: string; crew_id: number | null };
    conflicts: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Calendar', href: '/admin/bookings/calendar' }];

/** Day view: pixels per minute. */
const PX = 1;

/** When the last drag ended: the click that follows a drop mustn't open the booking. */
let lastDragEnd = 0;

const pad = (value: number) => String(value).padStart(2, '0');
const hhmm = (minutes: number) => `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;
const clockMinutes = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

function go(view: CalendarProps['view'], date: string) {
    router.get(route('admin.bookings.calendar'), { view, date });
}

function shift(view: CalendarProps['view'], date: string, direction: 1 | -1): string {
    if (view === 'day') return addDays(date, direction);
    if (view === 'week') return addDays(date, 7 * direction);
    const [year, month] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1 + direction, 1)).toISOString().slice(0, 10);
}

function title(view: CalendarProps['view'], date: string, from: string, to: string): string {
    if (view === 'day') return formatDate(date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    if (view === 'month') return formatDate(date, { month: 'long', year: 'numeric' });

    return `${formatDate(from, { day: 'numeric', month: 'short' })} – ${formatDate(addDays(to, -1), { day: 'numeric', month: 'short', year: 'numeric' })}`;
}

/** Whether time off covers any part of a calendar day (it ends at midnight after its last day). */
function coversDay(entry: CalendarTimeOff, day: string): boolean {
    return dateOf(entry.startsAt) <= day && day <= dateOf(new Date(new Date(entry.endsAt).getTime() - 60_000));
}

function BookingChip({
    booking,
    crew,
    draggable,
    style,
    compact = false,
}: {
    booking: CalendarBooking;
    crew?: CalendarCrew;
    draggable: boolean;
    style?: CSSProperties;
    compact?: boolean;
}) {
    const { listeners, setNodeRef, transform, isDragging } = useDraggable({
        id: `booking-${booking.id}`,
        data: { booking },
        disabled: !draggable,
    });
    const color = crewColor(crew?.color);

    return (
        <div
            ref={setNodeRef}
            style={{ ...style, ...(transform ? { transform: `translate3d(${transform.x}px, ${transform.y}px, 0)` } : {}) }}
            className={cn(
                'overflow-hidden rounded-lg border-l-4 px-2 py-1.5 text-xs shadow-sm',
                color.soft,
                color.edge,
                color.text,
                booking.status === 'pending' && 'border-dashed bg-white',
                isDragging && 'relative z-20 opacity-80 shadow-lg',
                draggable && 'touch-none',
            )}
            {...(draggable ? listeners : {})}
        >
            <Link
                href={route('admin.bookings.show', booking.id)}
                className="block min-w-0"
                onClick={(event) => {
                    if (Date.now() - lastDragEnd < 400) event.preventDefault();
                }}
            >
                <span className="flex items-center gap-1 font-semibold">
                    {booking.isRequest ? (
                        <span className="shrink-0 rounded bg-amber-200 px-1 text-[10px] leading-4 font-bold tracking-wide text-amber-950 uppercase">
                            Request
                        </span>
                    ) : (
                        booking.needsAttention && <TriangleAlert aria-label="Needs attention" className="size-3 shrink-0 text-amber-700" />
                    )}
                    <span className="truncate">
                        {formatClock(clockOf(booking.startsAt))} {booking.customerName}
                    </span>
                </span>
                {!compact && (
                    <span className="block truncate opacity-75">
                        {booking.suburb}
                        {!booking.isRequest && booking.status === 'pending' ? ' · pending' : ''}
                    </span>
                )}
            </Link>
        </div>
    );
}

function DropArea({ id, children, className, style }: { id: string; children: ReactNode; className?: string; style?: CSSProperties }) {
    const { setNodeRef, isOver } = useDroppable({ id });

    return (
        <div ref={setNodeRef} style={style} className={cn(className, isOver && 'bg-mint/60')}>
            {children}
        </div>
    );
}

const movable = (booking: CalendarBooking) => booking.status === 'pending' || booking.status === 'confirmed';

function WeekView({
    from,
    today,
    bookings,
    crews,
    timeOff,
}: {
    from: string;
    today: string;
    bookings: CalendarBooking[];
    crews: CalendarCrew[];
    timeOff: CalendarTimeOff[];
}) {
    const days = Array.from({ length: 7 }, (_, index) => addDays(from, index));
    const crewOf = (id: number | null) => crews.find((crew) => crew.id === id);

    return (
        <div className="grid grid-cols-1 gap-3 lg:grid-cols-7">
            {days.map((day) => {
                const dayBookings = bookings.filter((booking) => dateOf(booking.startsAt) === day);
                const off = timeOff.filter((entry) => coversDay(entry, day));

                return (
                    <DropArea
                        key={day}
                        id={`day-${day}`}
                        className={cn(
                            'border-line bg-paper min-h-24 rounded-2xl border p-2 transition-colors lg:min-h-64',
                            day === today && 'ring-teal-deep ring-1',
                        )}
                    >
                        <button
                            type="button"
                            onClick={() => go('day', day)}
                            className="text-ink hover:text-teal-deep mb-2 flex w-full cursor-pointer items-baseline justify-between px-1 text-left"
                        >
                            <span className="text-sm font-semibold">{formatDate(day, { weekday: 'short', day: 'numeric' })}</span>
                            {dayBookings.length > 0 && <span className="text-ink-soft text-xs">{dayBookings.length}</span>}
                        </button>
                        {off.map((entry) => (
                            <p key={entry.id} className="bg-linen text-ink-soft mb-1.5 truncate rounded-md px-2 py-1 text-[0.7rem]">
                                {entry.crewId ? `${crewOf(entry.crewId)?.name ?? 'Team'} off` : 'Closed'}
                                {entry.reason ? ` · ${entry.reason}` : ''}
                            </p>
                        ))}
                        <div className="space-y-1.5">
                            {dayBookings.map((booking) => (
                                <BookingChip key={booking.id} booking={booking} crew={crewOf(booking.crewId)} draggable={movable(booking)} />
                            ))}
                        </div>
                    </DropArea>
                );
            })}
        </div>
    );
}

function DayView({
    date,
    bookings,
    crews,
    timeOff,
}: {
    date: string;
    bookings: CalendarBooking[];
    crews: CalendarCrew[];
    timeOff: CalendarTimeOff[];
}) {
    const weekday = weekdayOf(date);
    const columns: (CalendarCrew | null)[] = [
        ...crews.filter((crew) => crew.isActive || bookings.some((booking) => booking.crewId === crew.id)),
        ...(bookings.some((booking) => booking.crewId === null) ? [null] : []),
    ];
    const todays = crews.flatMap((crew) => crew.hours.filter((hour) => hour.weekday === weekday));
    const dayStart =
        Math.floor(
            Math.min(
                7 * 60,
                ...bookings.map((booking) => (dateOf(booking.startsAt) < date ? 0 : minutesOf(booking.startsAt))),
                ...todays.map((hour) => clockMinutes(hour.start)),
            ) / 60,
        ) * 60;
    const dayEnd =
        Math.ceil(
            Math.max(
                19 * 60,
                ...bookings.map((booking) => (dateOf(booking.endsAt) > date ? 24 * 60 : minutesOf(booking.endsAt))),
                ...todays.map((hour) => clockMinutes(hour.end)),
            ) / 60,
        ) * 60;
    const hours = Array.from({ length: (dayEnd - dayStart) / 60 }, (_, index) => dayStart + index * 60);

    if (columns.length === 0) {
        return (
            <p className="border-line bg-paper text-ink-soft rounded-2xl border p-8 text-center text-sm">
                No cleaners yet. Add one in Cleaners &amp; hours.
            </p>
        );
    }

    /** Where a period sits in the day's column. */
    const block = (startIso: string, endIso: string) => {
        const top = Math.max(dateOf(startIso) < date ? dayStart : minutesOf(startIso), dayStart);
        const bottom = Math.min(dateOf(endIso) > date ? dayEnd : minutesOf(endIso), dayEnd);

        return { top: (top - dayStart) * PX, height: Math.max(0, bottom - top) * PX };
    };

    return (
        <div className="border-line bg-paper overflow-x-auto rounded-2xl border">
            <div className="flex min-w-max">
                <div className="w-14 shrink-0">
                    <div className="h-10" />
                    <div className="relative" style={{ height: (dayEnd - dayStart) * PX }}>
                        {hours.map((hour) => (
                            <span
                                key={hour}
                                className="text-ink-soft absolute right-2 -translate-y-1/2 text-[0.7rem]"
                                style={{ top: (hour - dayStart) * PX }}
                            >
                                {formatClock(hhmm(hour)).replace(':00', '')}
                            </span>
                        ))}
                    </div>
                </div>
                {columns.map((crew) => {
                    const hoursToday = crew?.hours.find((hour) => hour.weekday === weekday);
                    const offs = timeOff.filter((entry) => entry.crewId === null || entry.crewId === crew?.id);

                    return (
                        <div key={crew?.id ?? 'none'} className="border-line min-w-52 flex-1 border-l">
                            <div className="border-line flex h-10 items-center gap-2 border-b px-3">
                                <span
                                    aria-hidden="true"
                                    className={cn('size-2.5 rounded-full', crew ? crewColor(crew.color).dot : 'bg-ink-soft/40')}
                                />
                                <span className="text-ink truncate text-sm font-semibold">{crew?.name ?? 'Not assigned'}</span>
                            </div>
                            <DropArea id={`crew-${crew?.id ?? 'none'}`} className="relative" style={{ height: (dayEnd - dayStart) * PX }}>
                                {/* Outside working hours: shaded. */}
                                {crew && !hoursToday && <div className="bg-linen absolute inset-0" />}
                                {hoursToday && (
                                    <>
                                        <div
                                            className="bg-linen absolute inset-x-0 top-0"
                                            style={{ height: Math.max(0, (clockMinutes(hoursToday.start) - dayStart) * PX) }}
                                        />
                                        <div
                                            className="bg-linen absolute inset-x-0 bottom-0"
                                            style={{ height: Math.max(0, (dayEnd - clockMinutes(hoursToday.end)) * PX) }}
                                        />
                                    </>
                                )}
                                {hours.map((hour) => (
                                    <div key={hour} className="border-line/60 absolute inset-x-0 border-t" style={{ top: (hour - dayStart) * PX }} />
                                ))}
                                {offs.map((entry) => (
                                    <div
                                        key={entry.id}
                                        className="text-ink-soft absolute inset-x-1 rounded-md bg-[repeating-linear-gradient(135deg,rgba(23,48,44,0.07)_0_6px,transparent_6px_12px)] px-2 py-1 text-[0.7rem]"
                                        style={block(entry.startsAt, entry.endsAt)}
                                    >
                                        {entry.crewId ? 'Off' : 'Closed'}
                                        {entry.reason ? ` · ${entry.reason}` : ''}
                                    </div>
                                ))}
                                {bookings
                                    .filter((booking) => booking.crewId === (crew?.id ?? null))
                                    .map((booking) => {
                                        const position = block(booking.startsAt, booking.endsAt);

                                        return (
                                            <BookingChip
                                                key={booking.id}
                                                booking={booking}
                                                crew={crew ?? undefined}
                                                draggable={movable(booking)}
                                                style={{
                                                    position: 'absolute',
                                                    left: 4,
                                                    right: 4,
                                                    top: position.top,
                                                    height: Math.max(28, position.height),
                                                }}
                                                compact={position.height < 44}
                                            />
                                        );
                                    })}
                            </DropArea>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

function MonthView({ from, to, date, today, bookings }: { from: string; to: string; date: string; today: string; bookings: CalendarBooking[] }) {
    const days: string[] = [];
    for (let day = from; day < to; day = addDays(day, 1)) days.push(day);
    const month = date.slice(0, 7);

    return (
        <div className="border-line bg-paper overflow-hidden rounded-2xl border">
            <div className="text-ink-soft border-line grid grid-cols-7 border-b text-center text-xs font-semibold">
                {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((name) => (
                    <span key={name} className="py-2">
                        {name}
                    </span>
                ))}
            </div>
            <div className="grid grid-cols-7">
                {days.map((day) => {
                    const dayBookings = bookings.filter((booking) => dateOf(booking.startsAt) === day);

                    return (
                        <button
                            key={day}
                            type="button"
                            onClick={() => go('day', day)}
                            aria-label={`${formatDate(day)}: ${dayBookings.length} ${dayBookings.length === 1 ? 'booking' : 'bookings'}`}
                            className={cn(
                                'border-line hover:bg-linen min-h-20 min-w-0 cursor-pointer border-r border-b p-1.5 text-left align-top transition-colors sm:min-h-28',
                                day.slice(0, 7) !== month && 'text-ink-soft/60',
                            )}
                        >
                            <span
                                className={cn(
                                    'inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold',
                                    day === today && 'bg-teal-deep text-white',
                                )}
                            >
                                {Number(day.slice(8))}
                            </span>
                            {dayBookings.length > 0 && (
                                <>
                                    <span className="bg-mint text-teal-deep mt-1 block w-fit rounded-full px-1.5 text-[0.7rem] font-semibold sm:hidden">
                                        {dayBookings.length}
                                    </span>
                                    <span className="mt-1 hidden space-y-0.5 sm:block">
                                        {dayBookings.slice(0, 3).map((booking) => (
                                            <span key={booking.id} className="text-ink block truncate text-[0.7rem]">
                                                {formatClock(clockOf(booking.startsAt)).replace(':00', '')} {booking.customerName}
                                            </span>
                                        ))}
                                        {dayBookings.length > 3 && (
                                            <span className="text-ink-soft block text-[0.7rem]">+{dayBookings.length - 3} more</span>
                                        )}
                                    </span>
                                </>
                            )}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

export default function BookingCalendar({ view, date, from, to, today, bookings, timeOff, crews }: CalendarProps) {
    const [items, setItems] = useState(bookings);
    const [pending, setPending] = useState<PendingMove | null>(null);
    useEffect(() => setItems(bookings), [bookings]);

    const sensors = useSensors(
        useSensor(MouseSensor, { activationConstraint: { distance: 6 } }),
        useSensor(TouchSensor, { activationConstraint: { delay: 250, tolerance: 8 } }),
    );

    const send = (move: Omit<PendingMove, 'conflicts'>, override: boolean) => {
        router.post(
            route('admin.bookings.move', move.booking.id),
            { ...move.payload, override, notify: true },
            {
                preserveScroll: true,
                onError: (errors) => {
                    if (errors.conflicts && !override) {
                        setPending({ ...move, conflicts: errors.conflicts });
                    } else {
                        setItems(bookings);
                    }
                },
            },
        );
    };

    const onDragEnd = ({ active, over, delta }: DragEndEvent) => {
        lastDragEnd = Date.now();
        const booking = (active.data.current as { booking?: CalendarBooking } | undefined)?.booking;
        if (!booking || !over) return;
        const target = String(over.id);
        const length = (new Date(booking.endsAt).getTime() - new Date(booking.startsAt).getTime()) / 60_000;
        let payload: PendingMove['payload'];

        if (target.startsWith('day-')) {
            // Week view: another day, same time and team.
            const day = target.slice(4);
            if (day === dateOf(booking.startsAt)) return;
            payload = { date: day, mode: 'exact', start_time: clockOf(booking.startsAt), crew_id: booking.crewId };
        } else {
            // Day view: another team and/or time, on a 15-minute grid.
            const crewId = target === 'crew-none' ? null : Number(target.slice(5));
            const moved = Math.round(delta.y / PX / 15) * 15;
            const start = Math.min(24 * 60 - 15, Math.max(0, minutesOf(booking.startsAt) + moved));
            if (moved === 0 && crewId === booking.crewId) return;
            payload = { date, mode: 'exact', start_time: hhmm(start), crew_id: crewId };
        }

        // Shown at once; the server's answer confirms it or puts it back.
        const startsAt = instantAt(payload.date, payload.start_time);
        setItems((current) =>
            current.map((item) =>
                item.id === booking.id
                    ? {
                          ...item,
                          crewId: payload.crew_id,
                          startsAt: startsAt.toISOString(),
                          endsAt: new Date(startsAt.getTime() + length * 60_000).toISOString(),
                      }
                    : item,
            ),
        );
        send({ booking, payload }, false);
    };

    const cancelPending = () => {
        setPending(null);
        setItems(bookings);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Calendar" />

            <div className="mx-auto w-full max-w-7xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Bookings"
                    title="Calendar"
                    actions={
                        <Button asChild className="h-11 rounded-full px-6">
                            <Link href={route('admin.bookings.create')}>
                                <Plus />
                                Add booking
                            </Link>
                        </Button>
                    }
                />

                <div className="mt-6 flex flex-wrap items-center gap-2">
                    <div className="border-line bg-paper inline-flex rounded-full border p-1">
                        {(['day', 'week', 'month'] as const).map((option) => (
                            <button
                                key={option}
                                type="button"
                                aria-pressed={view === option}
                                onClick={() => go(option, date)}
                                className={cn(
                                    'h-8 cursor-pointer rounded-full px-4 text-sm font-medium capitalize transition-colors',
                                    view === option ? 'bg-teal-deep text-white' : 'text-ink hover:bg-linen',
                                )}
                            >
                                {option}
                            </button>
                        ))}
                    </div>
                    <div className="flex items-center gap-1">
                        <Button type="button" variant="ghost" size="icon" onClick={() => go(view, shift(view, date, -1))} aria-label="Previous">
                            <ChevronLeft />
                        </Button>
                        <Button type="button" variant="outline" size="sm" onClick={() => go(view, today)} className="rounded-full">
                            Today
                        </Button>
                        <Button type="button" variant="ghost" size="icon" onClick={() => go(view, shift(view, date, 1))} aria-label="Next">
                            <ChevronRight />
                        </Button>
                    </div>
                    <h2 className="font-display text-ink text-xl">{title(view, date, from, to)}</h2>
                    {view === 'day' && (
                        <Link
                            href={route('admin.bookings.run-sheet', { date })}
                            className="text-teal-deep ml-auto inline-flex items-center gap-1.5 text-sm font-semibold hover:underline"
                        >
                            <Printer aria-hidden="true" className="size-4" />
                            Run sheet
                        </Link>
                    )}
                </div>
                {view !== 'month' && (
                    <p className="text-ink-soft mt-2 text-xs">
                        Drag a booking to move it{view === 'day' ? ' to another cleaner, team or time' : ' to another day'}. The customer is emailed
                        when its time changes. Open a booking to move it with the keyboard.
                    </p>
                )}

                <div className="mt-4">
                    <DndContext id="booking-calendar" sensors={sensors} onDragEnd={onDragEnd}>
                        {view === 'week' && <WeekView from={from} today={today} bookings={items} crews={crews} timeOff={timeOff} />}
                        {view === 'day' && <DayView date={date} bookings={items} crews={crews} timeOff={timeOff} />}
                    </DndContext>
                    {view === 'month' && <MonthView from={from} to={to} date={date} today={today} bookings={items} />}
                </div>
            </div>

            <Dialog open={pending !== null} onOpenChange={(open) => !open && cancelPending()}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="font-display text-2xl">That time clashes</DialogTitle>
                        <DialogDescription>{pending?.booking.customerName}</DialogDescription>
                    </DialogHeader>
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        {pending?.conflicts.split('\n').map((reason) => <li key={reason}>{reason}</li>)}
                    </ul>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" className="rounded-full" onClick={cancelPending}>
                            Leave it
                        </Button>
                        <Button
                            type="button"
                            className="rounded-full px-5"
                            onClick={() => {
                                if (pending) send(pending, true);
                                setPending(null);
                            }}
                        >
                            Move anyway
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
