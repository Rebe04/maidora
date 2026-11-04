import { JobCard, type CrewJob } from '@/components/crew/job-card';
import { CrewShell } from '@/components/crew/shell';
import { longDay } from '@/components/site/booking/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';

interface CrewJobPageProps {
    today: string;
    showTeam: boolean;
    job: CrewJob;
}

/** One job on its own page. Back goes where they came from: the calendar, on that day, or the list. */
export default function CrewJobPage({ today, showTeam, job }: CrewJobPageProps) {
    const { url } = usePage();
    const fromCalendar = new URLSearchParams(url.split('?')[1]).get('from') === 'calendar';
    const back = fromCalendar ? route('crew.index', { view: 'calendar', month: job.date.slice(0, 7), day: job.date }) : route('crew.index');

    return (
        <CrewShell
            intro={
                <Link href={back} className="text-teal-deep inline-flex h-10 items-center gap-1 text-sm font-semibold hover:underline">
                    <ChevronLeft aria-hidden="true" className="size-4" />
                    {fromCalendar ? 'Calendar' : 'My jobs'}
                </Link>
            }
        >
            <Head title={job.customer} />
            <h1 className="font-display text-ink mt-4 text-3xl">{job.date === today ? 'Today' : longDay(job.date)}</h1>
            {job.date === today && <p className="text-ink-soft text-sm">{longDay(today)}</p>}
            <div className="mt-4">
                <JobCard job={job} today={today} showTeam={showTeam} />
            </div>
        </CrewShell>
    );
}
