import { crewColor, formatTimeOf } from '@/components/admin/bookings/shared';
import { monthName, shiftMonth, weeks } from '@/components/site/booking/calendar-picker';
import { longDay } from '@/components/site/booking/types';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { CheckCircle2, ChevronLeft, ChevronRight, LoaderCircle, Play } from 'lucide-react';
import { useState } from 'react';

/** A month of their jobs in brief; nothing private (that's on the job's page, on the day). */
export interface CrewCalendarData {
    /** "2026-11". */
    month: string;
    /** The months they can look through, "2026-10" to "2027-02". */
    first: string;
    last: string;
    jobs: {
        id: number;
        date: string;
        startsAt: string;
        endsAt: string;
        pending: boolean;
        team: { name: string; color: string } | null;
        customer: string;
        suburb: string;
        service: string;
        startedAt: string | null;
        finishedAt: string | null;
    }[];
}

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/**
 * Their month at a glance: a dot per job (up to three) on each day; choosing a day lists its
 * jobs, each opening its page. Starts on `day` (coming back from a job), today, or the first
 * day with work.
 */
export function CrewCalendar({
    calendar,
    today,
    day,
    showTeam,
    loading,
    onMonthChange,
}: {
    calendar: CrewCalendarData;
    today: string;
    day: string | null;
    showTeam: boolean;
    loading: boolean;
    onMonthChange: (month: string) => void;
}) {
    const { month, jobs } = calendar;
    const grid = weeks(month);
    const days = grid.flat();
    const [selected, setSelected] = useState(() => (day && days.includes(day) ? day : days.includes(today) ? today : (jobs[0]?.date ?? null)));
    const count = (date: string) => jobs.filter((job) => job.date === date).length;
    const shown = jobs.filter((job) => job.date === selected);
    const step = (months: number) => onMonthChange(shiftMonth(`${month}-01`, months).slice(0, 7));

    return (
        <div>
            <div className="flex items-center justify-between gap-3">
                <button
                    type="button"
                    onClick={() => step(-1)}
                    disabled={month <= calendar.first || loading}
                    className="border-line bg-paper text-ink hover:border-teal/60 inline-flex size-11 cursor-pointer items-center justify-center rounded-full border transition-colors disabled:cursor-not-allowed disabled:opacity-35"
                >
                    <ChevronLeft aria-hidden="true" className="size-5" />
                    <span className="sr-only">Previous month</span>
                </button>
                <p className="font-display text-ink flex items-center gap-2 text-xl" aria-live="polite">
                    {monthName(month)}
                    {loading && <LoaderCircle aria-label="Loading" className="text-teal-deep size-4 animate-spin" />}
                </p>
                <button
                    type="button"
                    onClick={() => step(1)}
                    disabled={month >= calendar.last || loading}
                    className="border-line bg-paper text-ink hover:border-teal/60 inline-flex size-11 cursor-pointer items-center justify-center rounded-full border transition-colors disabled:cursor-not-allowed disabled:opacity-35"
                >
                    <ChevronRight aria-hidden="true" className="size-5" />
                    <span className="sr-only">Next month</span>
                </button>
            </div>

            <div className="border-line bg-paper mt-4 rounded-[1.5rem] border p-3 sm:p-4">
                <div aria-hidden="true" className="grid grid-cols-7 gap-1">
                    {WEEKDAYS.map((weekday) => (
                        <span key={weekday} className="text-ink-soft py-1 text-center text-xs font-semibold">
                            {weekday}
                        </span>
                    ))}
                </div>
                {grid.map((week, row) => (
                    <div key={row} className="mt-1 grid grid-cols-7 gap-1">
                        {week.map((date, column) => {
                            if (date === null) return <span key={column} />;
                            const jobsOn = count(date);

                            return (
                                <button
                                    key={date}
                                    type="button"
                                    aria-pressed={date === selected}
                                    aria-current={date === today ? 'date' : undefined}
                                    aria-label={`${longDay(date)}, ${jobsOn === 0 ? 'no cleans' : `${jobsOn} ${jobsOn === 1 ? 'clean' : 'cleans'}`}`}
                                    onClick={() => setSelected(date)}
                                    className={cn(
                                        'focus-visible:outline-teal relative flex aspect-square w-full cursor-pointer items-center justify-center rounded-xl text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 sm:text-base',
                                        date === selected
                                            ? 'bg-teal-deep text-white'
                                            : jobsOn > 0
                                              ? 'bg-mint/50 text-ink hover:bg-mint'
                                              : cn('hover:bg-linen', date < today ? 'text-ink-soft/50' : 'text-ink-soft'),
                                        date === today && date !== selected && 'ring-teal-deep font-bold ring-2 ring-inset',
                                    )}
                                >
                                    {Number(date.slice(8))}
                                    {jobsOn > 0 && (
                                        <span aria-hidden="true" className="absolute bottom-1.5 flex gap-0.5">
                                            {Array.from({ length: Math.min(jobsOn, 3) }, (_, dot) => (
                                                <span
                                                    key={dot}
                                                    className={cn('size-1 rounded-full', date === selected ? 'bg-white' : 'bg-teal-deep')}
                                                />
                                            ))}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                ))}
            </div>

            {selected === null ? (
                <p className="border-line bg-paper text-ink-soft mt-6 rounded-[1.5rem] border p-6 text-center text-sm">No cleans this month.</p>
            ) : (
                <section className="mt-6" aria-live="polite">
                    <h2 className="text-ink-soft text-sm font-semibold tracking-wide uppercase">{longDay(selected)}</h2>
                    {shown.length === 0 ? (
                        <p className="border-line bg-paper text-ink-soft mt-3 rounded-[1.5rem] border p-6 text-center text-sm">No cleans this day.</p>
                    ) : (
                        <ul className="mt-3 space-y-3">
                            {shown.map((job) => (
                                <li key={job.id}>
                                    <Link
                                        href={route('crew.job', { booking: job.id, from: 'calendar' })}
                                        className={cn(
                                            'border-line bg-paper hover:border-teal/60 flex items-center gap-3 rounded-2xl border border-l-4 p-4 transition-colors',
                                            crewColor(job.team?.color).edge,
                                        )}
                                    >
                                        <div className="min-w-0 flex-1">
                                            <p className="text-ink-soft text-sm tabular-nums">
                                                {formatTimeOf(job.startsAt)}–{formatTimeOf(job.endsAt)}
                                                {showTeam && job.team && ` · ${job.team.name}`}
                                            </p>
                                            <p className="text-ink truncate font-semibold">{job.customer}</p>
                                            <p className="text-ink-soft truncate text-sm">
                                                {job.suburb} · {job.service}
                                            </p>
                                            {(job.pending || job.startedAt || job.finishedAt) && (
                                                <p className="mt-1.5 flex flex-wrap items-center gap-2 text-xs font-semibold">
                                                    {job.pending && (
                                                        <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-amber-900">
                                                            Not confirmed yet
                                                        </span>
                                                    )}
                                                    {job.finishedAt ? (
                                                        <span className="text-teal-deep flex items-center gap-1">
                                                            <CheckCircle2 aria-hidden="true" className="size-3.5" /> Finished{' '}
                                                            {formatTimeOf(job.finishedAt)}
                                                        </span>
                                                    ) : (
                                                        job.startedAt && (
                                                            <span className="text-ink-soft flex items-center gap-1">
                                                                <Play aria-hidden="true" className="size-3.5" /> Started {formatTimeOf(job.startedAt)}
                                                            </span>
                                                        )
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        <ChevronRight aria-hidden="true" className="text-ink-soft size-5 shrink-0" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}
        </div>
    );
}
