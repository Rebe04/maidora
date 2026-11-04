/** Shared by the admin's booking screens. Times are the business's (Adelaide). */

export const TIMEZONE = 'Australia/Adelaide';

/** ISO weekdays, Monday first. */
export const WEEKDAYS = [
    { day: 1, short: 'Mon', long: 'Monday' },
    { day: 2, short: 'Tue', long: 'Tuesday' },
    { day: 3, short: 'Wed', long: 'Wednesday' },
    { day: 4, short: 'Thu', long: 'Thursday' },
    { day: 5, short: 'Fri', long: 'Friday' },
    { day: 6, short: 'Sat', long: 'Saturday' },
    { day: 7, short: 'Sun', long: 'Sunday' },
] as const;

export interface CrewColor {
    /** A solid dot or bar. */
    dot: string;
    /** A pale card background. */
    soft: string;
    /** The card's left edge. */
    edge: string;
    /** Text on the pale background. */
    text: string;
}

/** Classes per crew colour (App\Models\Crew::COLORS), spelled out in full so Tailwind keeps them. */
export const CREW_COLORS: Record<string, CrewColor> = {
    teal: { dot: 'bg-teal-500', soft: 'bg-teal-50', edge: 'border-l-teal-500', text: 'text-teal-950' },
    amber: { dot: 'bg-amber-500', soft: 'bg-amber-50', edge: 'border-l-amber-500', text: 'text-amber-950' },
    rose: { dot: 'bg-rose-500', soft: 'bg-rose-50', edge: 'border-l-rose-500', text: 'text-rose-950' },
    sky: { dot: 'bg-sky-500', soft: 'bg-sky-50', edge: 'border-l-sky-500', text: 'text-sky-950' },
    violet: { dot: 'bg-violet-500', soft: 'bg-violet-50', edge: 'border-l-violet-500', text: 'text-violet-950' },
    lime: { dot: 'bg-lime-600', soft: 'bg-lime-50', edge: 'border-l-lime-600', text: 'text-lime-950' },
    orange: { dot: 'bg-orange-500', soft: 'bg-orange-50', edge: 'border-l-orange-500', text: 'text-orange-950' },
    slate: { dot: 'bg-slate-500', soft: 'bg-slate-100', edge: 'border-l-slate-500', text: 'text-slate-900' },
};

export function crewColor(key: string | null | undefined): CrewColor {
    return CREW_COLORS[key ?? ''] ?? CREW_COLORS.slate;
}

/** "08:30" → "8:30 am" */
export function formatClock(time: string): string {
    const [hours, minutes] = time.split(':').map(Number);
    const hour = hours % 12 === 0 ? 12 : hours % 12;

    return `${hour}:${String(minutes).padStart(2, '0')} ${hours < 12 ? 'am' : 'pm'}`;
}

/** 270 → "4 h 30 min" */
export function formatMinutes(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [hours > 0 ? `${hours} h` : '', rest > 0 ? `${rest} min` : ''].filter(Boolean).join(' ') || '0 min';
}

const dayFormat = new Intl.DateTimeFormat('en-AU', { weekday: 'short', day: 'numeric', month: 'short', timeZone: TIMEZONE });
const clockFormat = new Intl.DateTimeFormat('en-AU', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: TIMEZONE });
const isoDate = new Intl.DateTimeFormat('en-CA', { timeZone: TIMEZONE });

const dayLongFormat = new Intl.DateTimeFormat('en-AU', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: TIMEZONE });
const dayShortFormat = new Intl.DateTimeFormat('en-AU', { weekday: 'short', day: 'numeric', month: 'short', timeZone: TIMEZONE });

/** An instant's Adelaide day as "Tue, 3 Nov 2026". */
export function formatDayOf(iso: string | Date): string {
    return dayLongFormat.format(new Date(iso));
}

/** An instant's Adelaide day as "Tue, 3 Nov". */
export function formatShortDayOf(iso: string | Date): string {
    return dayShortFormat.format(new Date(iso));
}

/** An instant's Adelaide date, "2026-11-03". */
export function dateOf(iso: string | Date): string {
    return isoDate.format(new Date(iso));
}

const offsetFormat = new Intl.DateTimeFormat('en-AU', { timeZone: TIMEZONE, timeZoneName: 'longOffset' });

/** Adelaide's offset from UTC at an instant, in minutes (630 in summer, 570 in winter). */
function offsetAt(instant: Date): number {
    const name = offsetFormat.formatToParts(instant).find((part) => part.type === 'timeZoneName')?.value ?? '';
    const match = name.match(/([+-])(\d{2}):?(\d{2})?/);

    return match ? (match[1] === '-' ? -1 : 1) * (Number(match[2]) * 60 + Number(match[3] ?? 0)) : 0;
}

/** The instant of an Adelaide day and clock time ("2026-10-05", "09:00"), daylight saving included. */
export function instantAt(date: string, time: string): Date {
    const asUtc = new Date(`${date}T${time}:00Z`).getTime();
    const first = asUtc - offsetAt(new Date(asUtc)) * 60_000;

    return new Date(asUtc - offsetAt(new Date(first)) * 60_000);
}

/** An instant's Adelaide clock time, "08:30" (for time inputs). */
export function clockOf(iso: string | Date): string {
    return clockFormat.format(new Date(iso));
}

/** Minutes since midnight of an instant's Adelaide clock time. */
export function minutesOf(iso: string | Date): number {
    const [hours, minutes] = clockOf(iso).split(':').map(Number);

    return hours * 60 + minutes;
}

/** A calendar date moved by whole days: addDays('2026-11-03', 1) → '2026-11-04'. */
export function addDays(date: string, days: number): string {
    const moved = new Date(`${date}T00:00:00Z`);
    moved.setUTCDate(moved.getUTCDate() + days);

    return moved.toISOString().slice(0, 10);
}

/** ISO weekday (1 = Monday) of a calendar date. */
export function weekdayOf(date: string): number {
    return new Date(`${date}T00:00:00Z`).getUTCDay() || 7;
}

/** A calendar date as "Tue, 3 Nov 2026" without timezone shifts. */
export function formatDate(
    date: string,
    options: Intl.DateTimeFormatOptions = { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' },
): string {
    return new Intl.DateTimeFormat('en-AU', { ...options, timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`));
}

/** An instant's Adelaide clock time as "8:30 am". */
export function formatTimeOf(iso: string | Date): string {
    return formatClock(clockFormat.format(new Date(iso)));
}

/** Today's date in Adelaide, as "2026-11-03". */
export function todayInAdelaide(): string {
    return isoDate.format(new Date());
}

/**
 * A period in Adelaide time: "Tue, 3 Nov – Thu, 5 Nov" for whole days,
 * "Tue, 3 Nov, 9:00 am – 1:00 pm" within a day.
 */
export function formatPeriod(startIso: string, endIso: string): string {
    const start = new Date(startIso);
    const end = new Date(endIso);
    const atMidnight = (date: Date) => clockFormat.format(date) === '00:00';

    if (atMidnight(start) && atMidnight(end)) {
        const first = dayFormat.format(start);
        // Whole days end at midnight after the last one.
        const last = dayFormat.format(new Date(end.getTime() - 60_000));

        return first === last ? `${first} (all day)` : `${first} – ${last}`;
    }

    const first = dayFormat.format(start);
    const last = dayFormat.format(end);

    return first === last
        ? `${first}, ${formatTimeOf(start)} – ${formatTimeOf(end)}`
        : `${first}, ${formatTimeOf(start)} – ${last}, ${formatTimeOf(end)}`;
}
