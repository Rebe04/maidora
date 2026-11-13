import { crewColor, formatDayOf, formatTimeOf } from '@/components/admin/bookings/shared';
import { BackLink } from '@/components/admin/inbox/record';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { type CrewRef } from '@/types/bookings';
import { Head, router } from '@inertiajs/react';
import { MapPin, Printer } from 'lucide-react';

interface Job {
    id: number;
    reference: string;
    startsAt: string;
    endsAt: string;
    windowLabel: string;
    status: string;
    crew: CrewRef | null;
    customerName: string;
    phone: string | null;
    address: string;
    accessInstructions: string | null;
    parking: string | null;
    pets: string | null;
    service: string;
    rooms: string;
    extras: string[];
    customerNotes: string | null;
}

interface RunSheetProps {
    date: string;
    crewId: number | null;
    crews: CrewRef[];
    jobs: Job[];
}

const SELECT = 'border-input bg-paper text-ink h-10 rounded-md border px-3 text-sm';

/** A printable list of a day's jobs (no admin menu, so it prints cleanly). */
export default function RunSheet({ date, crewId, crews, jobs }: RunSheetProps) {
    const go = (next: { date?: string; crew?: string }) => {
        const crew = next.crew ?? (crewId === null ? '' : String(crewId));
        router.get(route('admin.bookings.run-sheet'), { date: next.date ?? date, ...(crew ? { crew } : {}) }, { preserveScroll: true });
    };
    const crew = crews.find((entry) => entry.id === crewId);
    const dayLabel = formatDayOf(`${date}T12:00:00+10:30`);
    const groups = jobs.reduce<Record<string, Job[]>>((byCrew, job) => {
        const key = job.crew?.name ?? 'Not assigned yet';
        (byCrew[key] ??= []).push(job);
        return byCrew;
    }, {});

    return (
        <div className="bg-linen min-h-screen print:bg-white">
            <Head title={`Run sheet · ${dayLabel}`} />

            <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-8 print:max-w-none print:p-0">
                <div className="print:hidden">
                    <BackLink href={route('admin.bookings.calendar', { view: 'day', date })} label="Calendar" />
                    <div className="mt-4 flex flex-wrap items-end gap-3">
                        <label className="text-sm">
                            <span className="text-ink-soft block text-xs">Day</span>
                            <Input
                                type="date"
                                value={date}
                                onChange={(event) => event.target.value && go({ date: event.target.value })}
                                className="h-10 w-auto"
                            />
                        </label>
                        <label className="text-sm">
                            <span className="text-ink-soft block text-xs">Cleaner or team</span>
                            <select value={crewId ?? ''} onChange={(event) => go({ crew: event.target.value })} className={SELECT}>
                                <option value="">All cleaners and teams</option>
                                {crews.map((entry) => (
                                    <option key={entry.id} value={entry.id}>
                                        {entry.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <Button type="button" onClick={() => window.print()} className="h-10 rounded-full px-5">
                            <Printer />
                            Print
                        </Button>
                    </div>
                </div>

                <header className="mt-8 print:mt-0">
                    <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase">Run sheet{crew ? ` · ${crew.name}` : ''}</p>
                    <h1 className="font-display text-ink mt-1 text-3xl">{dayLabel}</h1>
                </header>

                {jobs.length === 0 ? (
                    <p className="text-ink-soft mt-8">No jobs this day.</p>
                ) : (
                    Object.entries(groups).map(([name, list]) => (
                        <section key={name} className="mt-8">
                            <h2 className="font-display text-ink flex items-center gap-2 text-xl">
                                <span
                                    aria-hidden="true"
                                    className={cn('size-2.5 rounded-full', list[0].crew ? crewColor(list[0].crew.color).dot : 'bg-ink-soft/40')}
                                />
                                {name}
                            </h2>
                            <ol className="mt-3 space-y-3">
                                {list.map((job) => (
                                    <li
                                        key={job.id}
                                        className="border-line bg-paper break-inside-avoid rounded-2xl border p-4 print:rounded-none print:border-x-0 print:border-t-0"
                                    >
                                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                                            <p className="text-ink font-semibold">
                                                {formatTimeOf(job.startsAt)}–{formatTimeOf(job.endsAt)} · {job.customerName}
                                            </p>
                                            <p className="text-ink-soft text-xs">
                                                {job.reference} · arrive {job.windowLabel}
                                                {job.status === 'pending' && ' · not confirmed yet'}
                                            </p>
                                        </div>
                                        <p className="text-ink mt-1 flex items-start gap-1.5 text-sm">
                                            <MapPin aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                                            <a
                                                href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(job.address)}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="break-words hover:underline"
                                            >
                                                {job.address}
                                            </a>
                                        </p>
                                        <dl className="mt-2 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[8rem_1fr]">
                                            <dt className="text-ink-soft">Job</dt>
                                            <dd className="text-ink">
                                                {job.service} · {job.rooms}
                                                {job.extras.length > 0 && ` · ${job.extras.join(', ')}`}
                                            </dd>
                                            {job.phone && (
                                                <>
                                                    <dt className="text-ink-soft">Phone</dt>
                                                    <dd className="text-ink">
                                                        <a href={`tel:${job.phone.replace(/[^\d+]/g, '')}`}>{job.phone}</a>
                                                    </dd>
                                                </>
                                            )}
                                            {job.accessInstructions && (
                                                <>
                                                    <dt className="text-ink-soft">Getting in</dt>
                                                    <dd className="text-ink break-words whitespace-pre-line">{job.accessInstructions}</dd>
                                                </>
                                            )}
                                            {job.parking && (
                                                <>
                                                    <dt className="text-ink-soft">Parking</dt>
                                                    <dd className="text-ink break-words">{job.parking}</dd>
                                                </>
                                            )}
                                            {job.pets && (
                                                <>
                                                    <dt className="text-ink-soft">Pets</dt>
                                                    <dd className="text-ink break-words">{job.pets}</dd>
                                                </>
                                            )}
                                            {job.customerNotes && (
                                                <>
                                                    <dt className="text-ink-soft">Notes</dt>
                                                    <dd className="text-ink break-words whitespace-pre-line">{job.customerNotes}</dd>
                                                </>
                                            )}
                                        </dl>
                                    </li>
                                ))}
                            </ol>
                        </section>
                    ))
                )}
            </div>
        </div>
    );
}
