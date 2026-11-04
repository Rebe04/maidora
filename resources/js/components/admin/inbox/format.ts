/** Formatting shared by the inboxes and the dashboard. Dates are shown in the business's timezone. */

const TIMEZONE = 'Australia/Adelaide';

const dateTime = new Intl.DateTimeFormat('en-AU', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    timeZone: TIMEZONE,
});
const dateOnly = new Intl.DateTimeFormat('en-AU', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const money = new Intl.NumberFormat('en-AU', { style: 'currency', currency: 'AUD' });

/** "21 Oct 2026, 3:05 pm" in Adelaide time. */
export function formatDateTime(iso: string): string {
    return dateTime.format(new Date(iso));
}

/** A calendar date ("2026-10-24") as "Sat, 24 Oct 2026", without timezone shifts. */
export function formatDate(date: string): string {
    return dateOnly.format(new Date(`${date}T00:00:00Z`));
}

/** Cents as "$1,234.50" (no cents when the amount is whole). */
export function formatMoney(cents: number): string {
    return money.format(cents / 100).replace(/\.00$/, '');
}

/** "3 hours ago", "yesterday"… relative to now. */
export function timeAgo(iso: string, now = Date.now()): string {
    const seconds = Math.round((new Date(iso).getTime() - now) / 1000);
    const format = new Intl.RelativeTimeFormat('en-AU', { numeric: 'auto' });
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['year', 31_536_000],
        ['month', 2_592_000],
        ['week', 604_800],
        ['day', 86_400],
        ['hour', 3_600],
        ['minute', 60],
    ];

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return format.format(Math.round(seconds / size), unit);
        }
    }

    return 'just now';
}
