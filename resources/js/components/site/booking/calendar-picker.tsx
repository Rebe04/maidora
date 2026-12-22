import { cn } from '@/lib/utils';
import { ChevronLeft, ChevronRight, LoaderCircle } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const monthFormat = new Intl.DateTimeFormat('en-AU', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const labelFormat = new Intl.DateTimeFormat('en-AU', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });

const utc = (date: string) => new Date(`${date}T00:00:00Z`);
const iso = (date: Date) => date.toISOString().slice(0, 10);
const shift = (date: string, days: number) => iso(new Date(utc(date).getTime() + days * 86_400_000));
const monthOf = (date: string) => date.slice(0, 7);

/** "2026-11" → "November 2026" */
export const monthName = (month: string) => monthFormat.format(utc(`${month}-01`));

export function shiftMonth(date: string, months: number): string {
    const value = utc(date);
    const target = new Date(Date.UTC(value.getUTCFullYear(), value.getUTCMonth() + months, 1));
    const lastDay = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)).getUTCDate();
    target.setUTCDate(Math.min(value.getUTCDate(), lastDay));

    return iso(target);
}

/** Monday-first weeks covering the month; days of the next or previous month are null. */
export function weeks(month: string): (string | null)[][] {
    const first = utc(`${month}-01`);
    const lead = (first.getUTCDay() + 6) % 7;
    const length = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
    const cells: (string | null)[] = [
        ...Array(lead).fill(null),
        ...Array.from({ length }, (_, index) => `${month}-${String(index + 1).padStart(2, '0')}`),
    ];
    while (cells.length % 7) cells.push(null);

    return Array.from({ length: cells.length / 7 }, (_, row) => cells.slice(row * 7, row * 7 + 7));
}

/**
 * A month of days to choose from (an ARIA grid): arrows move a day or a week, Home/End go to
 * the week's start or end, Page Up/Down change month. Days without a free time can be reached
 * but not chosen, and say why.
 */
export function CalendarPicker({
    month,
    onMonthChange,
    days,
    first,
    last,
    value,
    onChange,
    loading,
    labelledBy,
    open = false,
}: {
    /** "2026-11". */
    month: string;
    onMonthChange: (month: string) => void;
    /** Free arrival windows per day of the month shown; null while loading. */
    days: Record<string, string[]> | null;
    first: string;
    last: string;
    value: string;
    onChange: (date: string) => void;
    loading: boolean;
    labelledBy: string;
    /** Every day from `first` to `last` can be chosen (nothing is checked against the teams), without dots. */
    open?: boolean;
}) {
    const startOf = (shown: string) => (value && monthOf(value) === shown ? value : `${shown}-01` < first ? first : `${shown}-01`);
    const [focused, setFocused] = useState(startOf(month));
    const grid = useRef<HTMLDivElement>(null);
    // Only after a key press: opening the step mustn't steal focus.
    const moveFocus = useRef(false);

    useEffect(() => {
        if (monthOf(focused) !== month) setFocused(startOf(month));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [month]);

    useEffect(() => {
        if (!moveFocus.current) return;
        moveFocus.current = false;
        grid.current?.querySelector<HTMLButtonElement>(`[data-date="${focused}"]`)?.focus();
    }, [focused, month]);

    const canPrev = month > monthOf(first);
    const canNext = month < monthOf(last);
    const free = (date: string) => date >= first && date <= last && (open || (days?.[date]?.length ?? 0) > 0);

    const go = (date: string) => {
        const target = date < first ? first : date > last ? last : date;
        moveFocus.current = true;
        setFocused(target);
        if (monthOf(target) !== month) onMonthChange(monthOf(target));
    };

    const onKeyDown = (event: KeyboardEvent) => {
        const weekday = (utc(focused).getUTCDay() + 6) % 7;
        const moves: Record<string, () => string> = {
            ArrowLeft: () => shift(focused, -1),
            ArrowRight: () => shift(focused, 1),
            ArrowUp: () => shift(focused, -7),
            ArrowDown: () => shift(focused, 7),
            Home: () => shift(focused, -weekday),
            End: () => shift(focused, 6 - weekday),
            PageUp: () => shiftMonth(focused, -1),
            PageDown: () => shiftMonth(focused, 1),
        };
        const move = moves[event.key];
        if (!move) return;
        event.preventDefault();
        go(move());
    };

    const describe = (date: string) => {
        if (open) return free(date) ? '' : ', not available';
        const count = days?.[date]?.length ?? 0;
        if (free(date)) return `, ${count} ${count === 1 ? 'time' : 'times'} free`;
        if (date < first || date > last) return ', not bookable online';

        return loading ? '' : ', fully booked';
    };

    return (
        <div>
            <div className="flex items-center justify-between gap-3">
                <button
                    type="button"
                    onClick={() => onMonthChange(monthOf(shiftMonth(`${month}-01`, -1)))}
                    disabled={!canPrev}
                    className="border-line text-ink hover:border-teal/60 inline-flex size-11 cursor-pointer items-center justify-center rounded-full border transition-colors disabled:cursor-not-allowed disabled:opacity-35"
                >
                    <ChevronLeft aria-hidden="true" className="size-5" />
                    <span className="sr-only">Previous month</span>
                </button>
                <p className="font-display text-ink flex items-center gap-2 text-xl" aria-live="polite">
                    {monthName(month)}
                    {loading && <LoaderCircle aria-label="Loading free times" className="text-teal-deep size-4 animate-spin" />}
                </p>
                <button
                    type="button"
                    onClick={() => onMonthChange(monthOf(shiftMonth(`${month}-01`, 1)))}
                    disabled={!canNext}
                    className="border-line text-ink hover:border-teal/60 inline-flex size-11 cursor-pointer items-center justify-center rounded-full border transition-colors disabled:cursor-not-allowed disabled:opacity-35"
                >
                    <ChevronRight aria-hidden="true" className="size-5" />
                    <span className="sr-only">Next month</span>
                </button>
            </div>

            <div ref={grid} role="grid" aria-labelledby={labelledBy} onKeyDown={onKeyDown} className="mt-4">
                <div role="row" className="grid grid-cols-7 gap-1">
                    {WEEKDAYS.map((day) => (
                        <span key={day} role="columnheader" className="text-ink-soft py-1 text-center text-xs font-semibold">
                            {day}
                        </span>
                    ))}
                </div>
                {weeks(month).map((week, row) => (
                    <div key={row} role="row" className="mt-1 grid grid-cols-7 gap-1">
                        {week.map((date, column) =>
                            date === null ? (
                                <span key={column} role="gridcell" />
                            ) : (
                                <span key={date} role="gridcell" aria-selected={date === value}>
                                    <button
                                        type="button"
                                        data-date={date}
                                        tabIndex={date === focused ? 0 : -1}
                                        aria-disabled={!free(date)}
                                        aria-label={`${labelFormat.format(utc(date))}${describe(date)}`}
                                        onFocus={() => setFocused(date)}
                                        onClick={() => free(date) && onChange(date)}
                                        className={cn(
                                            'focus-visible:outline-teal relative flex aspect-square w-full items-center justify-center rounded-xl text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:text-base',
                                            date === value
                                                ? 'bg-teal-deep text-white'
                                                : free(date)
                                                  ? 'bg-mint/40 text-ink hover:bg-mint cursor-pointer'
                                                  : 'text-ink-soft/45 cursor-not-allowed',
                                        )}
                                    >
                                        {Number(date.slice(8))}
                                        {!open && free(date) && date !== value && (
                                            <span aria-hidden="true" className="bg-teal-deep absolute bottom-1.5 size-1 rounded-full" />
                                        )}
                                    </button>
                                </span>
                            ),
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}
