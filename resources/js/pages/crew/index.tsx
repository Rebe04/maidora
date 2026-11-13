import { CrewCalendar, type CrewCalendarData } from '@/components/crew/calendar';
import { JobCard, type CrewJob } from '@/components/crew/job-card';
import { CrewShell } from '@/components/crew/shell';
import { longDay } from '@/components/site/booking/types';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type View = 'upcoming' | 'calendar';

interface CrewPageProps {
    today: string;
    view: View;
    /** Solo: the team is just them, so it isn't named. */
    teams: { id: number; name: string; color: string; solo: boolean }[];
    jobs: CrewJob[];
    /** Only once the calendar has been shown. */
    calendar?: CrewCalendarData;
}

export default function CrewJobs({ today, view, teams, jobs, calendar }: CrewPageProps) {
    const { auth } = usePage<SharedData>().props;
    const { url } = usePage();
    const [loading, setLoading] = useState(false);
    const todays = jobs.filter((job) => job.date === today);
    const later = jobs.filter((job) => job.date !== today);
    const days = [...new Set(later.map((job) => job.date))];
    const named = teams.filter((team) => !team.solo);
    // Which team a job is for only matters to someone on more than one.
    const showTeam = teams.length > 1;

    // In the address, so going back or refreshing keeps it. A month loads only the calendar.
    const showMonth = (month: string) =>
        router.get(
            route('crew.index'),
            { view: 'calendar', month },
            {
                only: ['view', 'calendar'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    // The list is always loaded: no need to ask for it again.
    const showUpcoming = () =>
        router.replace({ url: route('crew.index'), props: (props) => ({ ...props, view: 'upcoming' }), preserveState: true, preserveScroll: true });

    return (
        <CrewShell
            intro={
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-ink-soft text-sm">
                        Hi {auth.user.name.split(' ')[0]}
                        {named.length > 0 && ` · ${named.map((team) => team.name).join(', ')}`}
                    </p>
                    <div role="group" aria-label="Show" className="border-line bg-paper inline-flex rounded-full border p-1">
                        {(['upcoming', 'calendar'] as const).map((option) => (
                            <button
                                key={option}
                                type="button"
                                aria-pressed={view === option}
                                onClick={() => view !== option && (option === 'upcoming' ? showUpcoming() : showMonth(today.slice(0, 7)))}
                                className={cn(
                                    'h-9 cursor-pointer rounded-full px-4 text-sm font-semibold transition-colors',
                                    view === option ? 'bg-teal-deep text-white' : 'text-ink-soft hover:text-ink',
                                )}
                            >
                                {option === 'upcoming' ? 'Upcoming' : 'Calendar'}
                            </button>
                        ))}
                    </div>
                </div>
            }
        >
            <Head title="My jobs" />

            {view === 'calendar' && calendar ? (
                <section className="mt-6">
                    <h1 className="sr-only">Calendar</h1>
                    <CrewCalendar
                        key={calendar.month}
                        calendar={calendar}
                        today={today}
                        day={new URLSearchParams(url.split('?')[1]).get('day')}
                        showTeam={showTeam}
                        loading={loading}
                        onMonthChange={showMonth}
                    />
                </section>
            ) : (
                <>
                    <section className="mt-6">
                        <h1 className="font-display text-ink text-3xl">Today</h1>
                        <p className="text-ink-soft text-sm">{longDay(today)}</p>
                        {todays.length === 0 ? (
                            <p className="border-line bg-paper text-ink-soft mt-4 rounded-[1.5rem] border p-6 text-center text-sm">
                                No cleans today.
                            </p>
                        ) : (
                            <div className="mt-4 space-y-4">
                                {todays.map((job) => (
                                    <JobCard key={job.id} job={job} today={today} showTeam={showTeam} href={route('crew.job', job.id)} />
                                ))}
                            </div>
                        )}
                    </section>

                    {days.length > 0 && (
                        <section className="mt-10">
                            <h2 className="font-display text-ink text-2xl">Coming up</h2>
                            {days.map((day) => (
                                <div key={day} className="mt-5">
                                    <h3 className="text-ink-soft text-sm font-semibold tracking-wide uppercase">{longDay(day)}</h3>
                                    <div className="mt-3 space-y-4">
                                        {later
                                            .filter((job) => job.date === day)
                                            .map((job) => (
                                                <JobCard key={job.id} job={job} today={today} showTeam={showTeam} href={route('crew.job', job.id)} />
                                            ))}
                                    </div>
                                </div>
                            ))}
                        </section>
                    )}
                </>
            )}
            {teams.length === 0 && <p className="text-ink-soft mt-8 text-sm">You’re not set up for jobs yet. Ask the office to add you.</p>}
        </CrewShell>
    );
}
