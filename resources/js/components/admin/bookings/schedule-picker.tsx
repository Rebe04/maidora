import { Field } from '@/components/admin/form-section';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { type Availability, type BookingWindow, type CrewRef, type ScheduleValue } from '@/types/bookings';
import { LoaderCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { crewColor, formatClock } from './shared';

/** The job being placed: its length decides which windows are free. */
export interface ScheduleJob {
    serviceId: string | number | null;
    bedrooms: string;
    bathrooms: string;
    frequency: string;
    extras: number[];
    /** The hours booked, in minutes (none: the time suggested for the home). */
    minutes?: number;
    /** A booking being moved keeps its own length… */
    length?: number;
    /** …and doesn't block itself. */
    ignore?: number;
}

const SELECT = 'border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm';

/**
 * Day plus either an arrival window (a free team is found) or an exact time and
 * team. Shows which windows are free and each team's day, from the server.
 */
export function SchedulePicker({
    job,
    value,
    onChange,
    windows,
    crews,
    errors,
    onAvailability,
}: {
    job: ScheduleJob;
    value: ScheduleValue;
    onChange: (value: ScheduleValue) => void;
    windows: BookingWindow[];
    crews: CrewRef[];
    errors: Partial<Record<string, string>>;
    onAvailability?: (availability: Availability | null) => void;
}) {
    const [availability, setAvailability] = useState<Availability | null>(null);
    const [loading, setLoading] = useState(false);
    const report = useRef(onAvailability);
    report.current = onAvailability;
    const extrasKey = job.extras.join(',');

    useEffect(() => {
        if (!job.serviceId || !value.date) {
            setAvailability(null);
            // A request this cancelled won't clear its own spinner.
            setLoading(false);
            report.current?.(null);
            return;
        }
        const params = new URLSearchParams({
            service_id: String(job.serviceId),
            bedrooms: job.bedrooms,
            bathrooms: job.bathrooms,
            frequency: job.frequency,
            date: value.date,
        });
        job.extras.forEach((id) => params.append('extras[]', String(id)));
        if (job.minutes) params.set('minutes', String(job.minutes));
        if (job.length) params.set('length', String(job.length));
        if (job.ignore) params.set('ignore', String(job.ignore));

        const controller = new AbortController();
        setLoading(true);
        fetch(`${route('admin.bookings.availability')}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then((response) => (response.ok ? (response.json() as Promise<Availability>) : null))
            .then((data) => {
                setAvailability(data);
                report.current?.(data);
            })
            .catch(() => undefined)
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });

        return () => controller.abort();
        // The job's parts, not the object (it's rebuilt on every render).
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [job.serviceId, job.bedrooms, job.bathrooms, job.frequency, extrasKey, job.minutes, job.length, job.ignore, value.date]);

    const set = (values: Partial<ScheduleValue>) => onChange({ ...value, ...values });
    const isFree = (key: string) => availability?.windows.find((window) => window.key === key)?.free;

    return (
        <div className="space-y-5">
            <div className="grid gap-5 sm:grid-cols-2">
                <Field id="schedule-date" label="Day" error={errors.date}>
                    <Input id="schedule-date" type="date" value={value.date} onChange={(event) => set({ date: event.target.value })} required />
                </Field>
                <fieldset>
                    <legend className="text-ink text-sm leading-none font-medium">Time</legend>
                    <div className="mt-2 grid grid-cols-2 gap-2">
                        {(
                            [
                                ['window', 'Arrival window'],
                                ['exact', 'Exact time'],
                            ] as const
                        ).map(([mode, label]) => (
                            <button
                                key={mode}
                                type="button"
                                aria-pressed={value.mode === mode}
                                onClick={() => set({ mode })}
                                className={cn(
                                    'h-10 cursor-pointer rounded-full border text-sm font-semibold transition-colors',
                                    value.mode === mode ? 'bg-teal-deep border-teal-deep text-white' : 'border-line text-ink hover:border-teal/60',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </fieldset>
            </div>

            {value.mode === 'window' ? (
                <fieldset>
                    <legend className="text-ink text-sm font-medium">Arrival window</legend>
                    <div className="mt-2 grid gap-2 sm:grid-cols-3">
                        {windows.map((window) => {
                            const free = isFree(window.key);

                            return (
                                <label
                                    key={window.key}
                                    className={cn(
                                        'border-line bg-paper flex cursor-pointer items-center justify-between gap-3 rounded-2xl border p-3 text-sm transition-colors',
                                        value.window_key === window.key && 'border-teal-deep ring-teal-deep ring-1',
                                        free === false && 'bg-linen',
                                    )}
                                >
                                    <span className="flex items-center gap-2">
                                        <input
                                            type="radio"
                                            name="schedule-window"
                                            value={window.key}
                                            checked={value.window_key === window.key}
                                            onChange={() => set({ window_key: window.key })}
                                            className="accent-teal-deep"
                                        />
                                        <span className="text-ink font-medium">{window.label}</span>
                                    </span>
                                    <span
                                        className={cn(
                                            'text-xs font-semibold',
                                            free === true ? 'text-teal-deep' : free === false ? 'text-red-700' : 'text-ink-soft',
                                        )}
                                    >
                                        {free === undefined ? '' : free ? 'Free' : 'Full'}
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                    {errors.window_key && <p className="mt-1.5 text-sm text-red-700">{errors.window_key}</p>}
                    <p className="text-ink-soft mt-1.5 text-xs">Whoever is free is chosen for you. Set an exact time to choose who goes.</p>
                </fieldset>
            ) : (
                <div className="grid gap-5 sm:grid-cols-2">
                    <Field id="schedule-time" label="Start time" error={errors.start_time}>
                        <Input
                            id="schedule-time"
                            type="time"
                            step={900}
                            value={value.start_time}
                            onChange={(event) => set({ start_time: event.target.value })}
                            required
                        />
                    </Field>
                    <Field id="schedule-crew" label="Assigned to" error={errors.crew_id}>
                        <select
                            id="schedule-crew"
                            value={value.crew_id}
                            onChange={(event) => set({ crew_id: event.target.value })}
                            className={SELECT}
                        >
                            <option value="">Not assigned yet</option>
                            {crews.map((crew) => (
                                <option key={crew.id} value={crew.id}>
                                    {crew.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                </div>
            )}

            {(availability || loading) && (
                <div className="bg-linen rounded-2xl p-4 text-sm" aria-live="polite">
                    <p className="text-ink flex items-center gap-2 font-medium">
                        Who's working that day
                        {loading && <LoaderCircle aria-label="Loading" className="size-3.5 animate-spin" />}
                    </p>
                    {availability && (
                        <ul className="mt-2 space-y-1.5">
                            {availability.crews.length === 0 && <li className="text-ink-soft">No cleaner or team is taking bookings.</li>}
                            {availability.crews.map((crew) => (
                                <li key={crew.id} className="flex flex-wrap items-baseline gap-x-2">
                                    <span aria-hidden="true" className={cn('inline-block size-2 shrink-0 rounded-full', crewColor(crew.color).dot)} />
                                    <span className="text-ink font-medium">{crew.name}</span>
                                    <span className="text-ink-soft">
                                        {crew.hours ? `${formatClock(crew.hours.start)}–${formatClock(crew.hours.end)}` : 'Not working'}
                                    </span>
                                    {crew.jobs.length > 0 && (
                                        <span className="text-ink-soft break-words">
                                            · busy{' '}
                                            {crew.jobs
                                                .map((busy) => `${formatClock(busy.start)}–${formatClock(busy.end)} (${busy.customer})`)
                                                .join(', ')}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
