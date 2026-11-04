import { crewColor, formatTimeOf } from '@/components/admin/bookings/shared';
import { formatDateTime } from '@/components/admin/inbox/format';
import { money } from '@/components/site/format';
import { cn } from '@/lib/utils';
import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, KeyRound, MapPin, Phone, Play } from 'lucide-react';
import { type FormEventHandler } from 'react';

export interface CrewJob {
    id: number;
    reference: string;
    date: string;
    startsAt: string;
    endsAt: string;
    arrival: string;
    pending: boolean;
    team: { name: string; color: string } | null;
    customer: string;
    address: string;
    mapsUrl: string;
    service: string;
    home: string;
    /** Cents the cleaner collects at the home; null when the job has no price. */
    toCollect: number | null;
    extras: string[];
    checklist: string[];
    notes: string | null;
    parking: string | null;
    pets: string | null;
    onTheDay: boolean;
    /** Only on the day. */
    access: string | null;
    phone: string | null;
    startedAt: string | null;
    finishedAt: string | null;
    /** The office's notes for them and their own, oldest first. */
    messages: { id: number; body: string; from: string; createdAt: string }[];
}

/** Notes between the office and the cleaner about this job. */
function Messages({ job }: { job: CrewJob }) {
    if (job.messages.length === 0) return null;

    return (
        <div className="mt-4">
            <p className="text-ink text-sm font-semibold">Notes</p>
            <ul className="mt-2 space-y-2">
                {job.messages.map((message) => (
                    <li key={message.id} className={cn('rounded-xl px-3 py-2 text-sm', message.from === 'You' ? 'bg-linen/60' : 'bg-mint')}>
                        <p className="text-ink break-words whitespace-pre-line">{message.body}</p>
                        <p className="text-ink-soft mt-1 text-xs">
                            {message.from} · {formatDateTime(message.createdAt)}
                        </p>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** A note for the office about this job. */
function NoteForm({ job }: { job: CrewJob }) {
    const { data, setData, post, processing, errors, reset } = useForm({ body: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('crew.note', job.id), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="mt-4">
            <label htmlFor={`note-${job.id}`} className="text-ink text-sm font-semibold">
                Note for the office
            </label>
            <textarea
                id={`note-${job.id}`}
                rows={2}
                maxLength={2000}
                value={data.body}
                onChange={(event) => setData('body', event.target.value)}
                placeholder="Something to report, or a question"
                className="border-line bg-linen/60 text-ink focus:border-teal-deep mt-2 block w-full rounded-xl border px-3 py-2 text-sm focus:outline-none"
            />
            {errors.body && <p className="mt-1 text-sm text-red-700">{errors.body}</p>}
            <button
                type="submit"
                disabled={processing || data.body.trim() === ''}
                className="border-ink/15 text-ink mt-2 inline-flex h-10 cursor-pointer items-center rounded-full border px-4 text-sm font-semibold disabled:opacity-50"
            >
                Send note
            </button>
        </form>
    );
}

/**
 * A job in full. In a list, `href` makes the customer's name open it on its own page.
 * Start and Finish only on the day; before then, a word on what shows up on it.
 */
export function JobCard({ job, today, showTeam, href }: { job: CrewJob; today: string; showTeam: boolean; href?: string }) {
    const color = crewColor(job.team?.color);
    const act = (action: 'crew.start' | 'crew.finish') => router.post(route(action, job.id), {}, { preserveScroll: true });

    return (
        <article className={cn('border-line bg-paper rounded-[1.5rem] border border-l-4 p-5', color.edge)}>
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="text-ink text-lg font-semibold">
                    {formatTimeOf(job.startsAt)}–{formatTimeOf(job.endsAt)}
                </p>
                <p className="text-ink-soft text-sm">
                    Arriving {job.arrival}
                    {showTeam && job.team && ` · ${job.team.name}`}
                </p>
            </div>
            {job.pending && (
                <p className="mt-1 inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900">Not confirmed yet</p>
            )}
            {href ? (
                <h3 className="font-display text-ink mt-2 text-2xl">
                    <Link href={href} className="inline-flex items-center gap-1 hover:underline">
                        {job.customer}
                        <ChevronRight aria-hidden="true" className="text-ink-soft size-5 shrink-0" />
                    </Link>
                </h3>
            ) : (
                <h2 className="font-display text-ink mt-2 text-2xl">{job.customer}</h2>
            )}
            <a
                href={job.mapsUrl}
                target="_blank"
                rel="noopener noreferrer"
                className="text-teal-deep mt-1 inline-flex items-start gap-1.5 text-sm font-semibold hover:underline"
            >
                <MapPin aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                {job.address}
            </a>
            {job.phone && (
                <a
                    href={`tel:${job.phone.replace(/[^\d+]/g, '')}`}
                    className="text-teal-deep mt-1 flex items-center gap-1.5 text-sm font-semibold hover:underline"
                >
                    <Phone aria-hidden="true" className="size-4" />
                    {job.phone}
                </a>
            )}

            <dl className="mt-4 space-y-2 text-sm">
                <div>
                    <dt className="text-ink-soft inline">Clean: </dt>
                    <dd className="text-ink inline">
                        {job.service} · {job.home}
                    </dd>
                </div>
                {job.toCollect !== null && (
                    <div>
                        <dt className="text-ink-soft inline">To collect: </dt>
                        <dd className="text-ink inline font-semibold tabular-nums">{money(job.toCollect)}</dd>
                    </div>
                )}
                {job.extras.length > 0 && (
                    <div>
                        <dt className="text-ink-soft inline">Extras: </dt>
                        <dd className="text-ink inline">{job.extras.join(', ')}</dd>
                    </div>
                )}
                {job.parking && (
                    <div>
                        <dt className="text-ink-soft inline">Parking: </dt>
                        <dd className="text-ink inline">{job.parking}</dd>
                    </div>
                )}
                {job.pets && (
                    <div>
                        <dt className="text-ink-soft inline">Pets: </dt>
                        <dd className="text-ink inline">{job.pets}</dd>
                    </div>
                )}
                {job.notes && (
                    <div>
                        <dt className="text-ink-soft inline">From the customer: </dt>
                        <dd className="text-ink inline whitespace-pre-line">{job.notes}</dd>
                    </div>
                )}
            </dl>

            {job.onTheDay && job.access && (
                <p className="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-950">
                    <KeyRound aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                    <span className="whitespace-pre-line">{job.access}</span>
                </p>
            )}
            {job.date > today && <p className="text-ink-soft mt-3 text-xs">Access details, the customer’s notes and phone show here on the day.</p>}

            {job.checklist.length > 0 && (
                <details className="mt-4">
                    <summary className="text-ink cursor-pointer text-sm font-semibold">Checklist</summary>
                    <ul className="text-ink mt-2 list-disc space-y-1 pl-5 text-sm">
                        {job.checklist.map((item) => (
                            <li key={item}>{item}</li>
                        ))}
                    </ul>
                </details>
            )}

            {(job.onTheDay || job.startedAt) && (
                <div className="mt-5 flex flex-wrap items-center gap-3">
                    {job.startedAt ? (
                        <p className="text-ink-soft flex items-center gap-1.5 text-sm">
                            <Play aria-hidden="true" className="size-4" /> Started {formatTimeOf(job.startedAt)}
                        </p>
                    ) : (
                        <button
                            type="button"
                            onClick={() => act('crew.start')}
                            className="bg-teal-deep inline-flex h-12 cursor-pointer items-center gap-2 rounded-full px-6 font-semibold text-white"
                        >
                            <Play aria-hidden="true" className="size-4" />
                            Start
                        </button>
                    )}
                    {job.finishedAt ? (
                        <p className="text-teal-deep flex items-center gap-1.5 text-sm font-semibold">
                            <CheckCircle2 aria-hidden="true" className="size-4" /> Finished {formatTimeOf(job.finishedAt)}
                        </p>
                    ) : (
                        job.onTheDay &&
                        job.startedAt && (
                            <button
                                type="button"
                                onClick={() => act('crew.finish')}
                                className="border-teal-deep text-teal-deep inline-flex h-12 cursor-pointer items-center gap-2 rounded-full border px-6 font-semibold"
                            >
                                <CheckCircle2 aria-hidden="true" className="size-4" />
                                Finish
                            </button>
                        )
                    )}
                </div>
            )}

            <Messages job={job} />
            <NoteForm job={job} />
        </article>
    );
}
