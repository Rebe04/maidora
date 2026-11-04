import { crewColor, formatClock, formatPeriod, todayInAdelaide, WEEKDAYS } from '@/components/admin/bookings/shared';
import { Field } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { Sparkle } from '@/components/site/ui';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarOff, LoaderCircle, Mail, Pencil, Plus, Trash2, UserPlus, X } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface CrewHours {
    weekday: number;
    start: string;
    end: string;
}

interface CrewRow {
    id: number;
    name: string;
    color: string;
    members: string | null;
    is_active: boolean;
    hours: CrewHours[];
    /** Pending and confirmed bookings from now on. */
    upcoming: number;
    /** Cleaners who see this team's jobs on "My jobs". */
    cleaners: { id: number; name: string; email: string }[];
}

interface TimeOffRow {
    id: number;
    /** Null: the whole business is closed. */
    crew: { id: number; name: string; color: string } | null;
    startsAt: string;
    endsAt: string;
    reason: string | null;
}

interface CrewsProps {
    crews: CrewRow[];
    timeOff: TimeOffRow[];
    colors: string[];
}

type DayState = { on: boolean; start: string; end: string };

type CrewForm = {
    name: string;
    color: string;
    members: string;
    is_active: boolean;
    days: Record<number, DayState>;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Teams & hours', href: '/admin/crews' }];

const SELECT = 'border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm';

/** "Mon–Fri 8:00 am–4:00 pm · Sat 9:00 am–1:00 pm": consecutive days with the same hours are grouped. */
function hoursSummary(hours: CrewHours[]): string {
    if (hours.length === 0) return 'No working days yet';

    const groups: { first: number; last: number; start: string; end: string }[] = [];
    for (const day of [...hours].sort((a, b) => a.weekday - b.weekday)) {
        const previous = groups[groups.length - 1];
        if (previous && previous.last === day.weekday - 1 && previous.start === day.start && previous.end === day.end) {
            previous.last = day.weekday;
        } else {
            groups.push({ first: day.weekday, last: day.weekday, start: day.start, end: day.end });
        }
    }
    const name = (day: number) => WEEKDAYS[day - 1].short;

    return groups
        .map(
            (group) =>
                `${group.first === group.last ? name(group.first) : `${name(group.first)}–${name(group.last)}`} ${formatClock(group.start)}–${formatClock(group.end)}`,
        )
        .join(' · ');
}

function CrewDialog({
    crew,
    colors,
    open,
    onOpenChange,
}: {
    crew: CrewRow | null;
    colors: string[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const blank = (row: CrewRow | null): CrewForm => ({
        name: row?.name ?? '',
        color: row?.color ?? colors[0],
        members: row?.members ?? '',
        is_active: row?.is_active ?? true,
        days: Object.fromEntries(
            WEEKDAYS.map(({ day }) => {
                const hours = row?.hours.find((entry) => entry.weekday === day);
                // A new team starts with Monday to Friday, 8 to 4.
                return [day, hours ? { on: true, start: hours.start, end: hours.end } : { on: !row && day <= 5, start: '08:00', end: '16:00' }];
            }),
        ),
    });
    const { data, setData, post, put, processing, errors, clearErrors, transform } = useForm<CrewForm>(blank(crew));
    const fieldErrors = errors as Record<string, string | undefined>;

    useEffect(() => {
        if (!open) return;
        clearErrors();
        setData(blank(crew));
        // Only when the dialog opens for a (possibly different) team.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, crew?.id]);

    const workingDays = WEEKDAYS.filter(({ day }) => data.days[day].on);

    // The server receives the working days as a list; its errors are keyed by position in that list.
    const dayError = (day: number) => {
        const index = workingDays.findIndex((entry) => entry.day === day);
        if (index < 0) return undefined;

        return fieldErrors[`hours.${index}.start`] ?? fieldErrors[`hours.${index}.end`] ?? fieldErrors[`hours.${index}.weekday`];
    };

    const setDay = (day: number, values: Partial<DayState>) => setData('days', { ...data.days, [day]: { ...data.days[day], ...values } });

    const close = () => onOpenChange(false);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((form) => ({
            name: form.name,
            color: form.color,
            members: form.members,
            is_active: form.is_active,
            hours: WEEKDAYS.filter(({ day }) => form.days[day].on).map(({ day }) => ({
                weekday: day,
                start: form.days[day].start,
                end: form.days[day].end,
            })),
        }));
        const options = { preserveScroll: true, onSuccess: close };
        if (crew) put(route('admin.crews.update', crew.id), options);
        else post(route('admin.crews.store'), options);
    };

    const destroy = () => {
        if (!crew || !window.confirm(`Delete ${crew.name}? Their past bookings keep their history.`)) return;
        router.delete(route('admin.crews.destroy', crew.id), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">{crew ? `Edit ${crew.name}` : 'Add team'}</DialogTitle>
                    <DialogDescription>A team that cleans together. Someone who works alone is a team of one.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field id="crew-name" label="Name" error={errors.name} counter={{ value: data.name, max: 60 }}>
                            <Input
                                id="crew-name"
                                value={data.name}
                                onChange={(event) => setData('name', event.target.value)}
                                placeholder="Team Ana"
                                required
                            />
                        </Field>
                        <Field id="crew-members" label="Who’s in it" error={errors.members} hint="Optional, for your reference.">
                            <Input
                                id="crew-members"
                                value={data.members}
                                onChange={(event) => setData('members', event.target.value)}
                                placeholder="Ana, Ben"
                            />
                        </Field>
                    </div>

                    <fieldset>
                        <legend className="text-ink text-sm font-medium">Calendar colour</legend>
                        {/* Native radios (visually hidden): arrow keys and screen readers work as expected. */}
                        <div className="mt-2 flex flex-wrap gap-2.5">
                            {colors.map((color) => (
                                <label key={color} className="cursor-pointer">
                                    <input
                                        type="radio"
                                        name="crew-color"
                                        value={color}
                                        checked={data.color === color}
                                        onChange={() => setData('color', color)}
                                        className="peer sr-only"
                                    />
                                    <span className="sr-only">{color.charAt(0).toUpperCase() + color.slice(1)}</span>
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'peer-focus-visible:ring-ring block size-8 rounded-full ring-offset-2 transition peer-focus-visible:ring-2',
                                            crewColor(color).dot,
                                            data.color === color && 'ring-ink ring-2',
                                        )}
                                    />
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend className="text-ink text-sm font-medium">Working hours</legend>
                        <p className="text-ink-soft text-xs">Online booking only offers times inside these hours.</p>
                        <div className="divide-line mt-2 divide-y">
                            {WEEKDAYS.map(({ day, long }) => {
                                const state = data.days[day];
                                const error = dayError(day);

                                return (
                                    <div key={day} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-2">
                                        <label className="flex w-32 items-center gap-2.5 text-sm">
                                            <Checkbox checked={state.on} onCheckedChange={(checked) => setDay(day, { on: checked === true })} />
                                            <span className="text-ink">{long}</span>
                                        </label>
                                        {state.on ? (
                                            <div className="flex items-center gap-2">
                                                <Input
                                                    type="time"
                                                    step={900}
                                                    aria-label={`${long} start`}
                                                    value={state.start}
                                                    onChange={(event) => setDay(day, { start: event.target.value })}
                                                    className="w-32"
                                                    required
                                                />
                                                <span className="text-ink-soft text-sm">to</span>
                                                <Input
                                                    type="time"
                                                    step={900}
                                                    aria-label={`${long} end`}
                                                    value={state.end}
                                                    onChange={(event) => setDay(day, { end: event.target.value })}
                                                    className="w-32"
                                                    required
                                                />
                                            </div>
                                        ) : (
                                            <span className="text-ink-soft text-sm">Day off</span>
                                        )}
                                        {error && <p className="w-full text-xs text-red-700">{error}</p>}
                                    </div>
                                );
                            })}
                        </div>
                        {fieldErrors.hours && <p className="mt-1 text-xs text-red-700">{fieldErrors.hours}</p>}
                    </fieldset>

                    <label className="flex items-start gap-3">
                        <Switch checked={data.is_active} onCheckedChange={(checked) => setData('is_active', checked)} className="mt-0.5" />
                        <span>
                            <span className="text-ink block text-sm font-medium">Taking bookings</span>
                            <span className="text-ink-soft block text-xs">Pause a team to stop new bookings without losing its hours or jobs.</span>
                        </span>
                    </label>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
                        {crew && crew.upcoming === 0 && (
                            <Button type="button" variant="ghost" onClick={destroy} className="rounded-full text-red-700 hover:text-red-800">
                                <Trash2 />
                                Delete team
                            </Button>
                        )}
                        {crew && crew.upcoming > 0 && (
                            <p className="text-ink-soft max-w-[16rem] text-xs">
                                To delete this team, first move its upcoming bookings. Pausing keeps them.
                            </p>
                        )}
                        {!crew && <span />}
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            {crew ? 'Save team' : 'Add team'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** The team's cleaners: each gets "My jobs" on their phone (an invitation is emailed to new ones). */
function Cleaners({ crew }: { crew: CrewRow }) {
    const [adding, setAdding] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', email: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('admin.crews.cleaners.store', crew.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setAdding(false);
            },
        });
    };

    const remove = (cleaner: CrewRow['cleaners'][number]) => {
        if (!window.confirm(`Take ${cleaner.name} off ${crew.name}? Without a team, their jobs app account is closed.`)) return;
        router.delete(route('admin.crews.cleaners.destroy', [crew.id, cleaner.id]), { preserveScroll: true });
    };

    return (
        <div className="border-line mt-4 border-t pt-3">
            <p className="text-ink-soft text-xs font-semibold tracking-wide uppercase">Jobs app</p>
            {crew.cleaners.length > 0 && (
                <ul className="mt-2 space-y-1.5">
                    {crew.cleaners.map((cleaner) => (
                        <li key={cleaner.id} className="flex items-center gap-2 text-sm">
                            <span className="min-w-0 flex-1">
                                <span className="text-ink block truncate font-medium">{cleaner.name}</span>
                                <span className="text-ink-soft block truncate text-xs">{cleaner.email}</span>
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => router.post(route('admin.crews.cleaners.invite', [crew.id, cleaner.id]), {}, { preserveScroll: true })}
                                aria-label={`Email ${cleaner.name} a new sign-in link`}
                                title="Email a new sign-in link"
                            >
                                <Mail />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => remove(cleaner)}
                                aria-label={`Take ${cleaner.name} off ${crew.name}`}
                            >
                                <X />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            {adding ? (
                <form onSubmit={submit} className="mt-3 space-y-2">
                    <Input
                        aria-label="Cleaner’s name"
                        placeholder="Name"
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        required
                    />
                    {errors.name && <p className="text-sm text-red-700">{errors.name}</p>}
                    <Input
                        aria-label="Cleaner’s email"
                        type="email"
                        placeholder="Email"
                        value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        required
                    />
                    {errors.email && <p className="text-sm text-red-700">{errors.email}</p>}
                    <div className="flex gap-2">
                        <Button type="submit" size="sm" disabled={processing} className="rounded-full">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Add and invite
                        </Button>
                        <Button type="button" size="sm" variant="ghost" onClick={() => setAdding(false)}>
                            Cancel
                        </Button>
                    </div>
                </form>
            ) : (
                <Button type="button" variant="ghost" size="sm" onClick={() => setAdding(true)} className="text-teal-deep mt-2 -ml-2">
                    <UserPlus />
                    Add a cleaner
                </Button>
            )}
        </div>
    );
}

function TimeOffDialog({ crews, open, onOpenChange }: { crews: CrewRow[]; open: boolean; onOpenChange: (open: boolean) => void }) {
    const blank = () => {
        const today = todayInAdelaide();

        return { crew_id: '', all_day: true, start_date: today, end_date: today, start_time: '09:00', end_time: '13:00', reason: '' };
    };
    const { data, setData, post, processing, errors, clearErrors, transform } = useForm(blank());

    useEffect(() => {
        if (!open) return;
        clearErrors();
        setData(blank());
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        transform((form) => ({ ...form, crew_id: form.crew_id === '' ? null : Number(form.crew_id) }));
        post(route('admin.time-off.store'), { preserveScroll: true, onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Add time off</DialogTitle>
                    <DialogDescription>Leave, sick days or public holidays. No bookings are offered during it.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <Field id="off-crew" label="Who" error={errors.crew_id}>
                        <select id="off-crew" value={data.crew_id} onChange={(event) => setData('crew_id', event.target.value)} className={SELECT}>
                            <option value="">The whole business (closed)</option>
                            {crews.map((crew) => (
                                <option key={crew.id} value={crew.id}>
                                    {crew.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <label className="flex items-center gap-3">
                        <Switch checked={data.all_day} onCheckedChange={(checked) => setData('all_day', checked)} />
                        <span className="text-ink text-sm font-medium">Whole days</span>
                    </label>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field id="off-start-date" label={data.all_day ? 'First day' : 'From'} error={errors.start_date}>
                            <Input
                                id="off-start-date"
                                type="date"
                                value={data.start_date}
                                onChange={(event) =>
                                    setData((current) => ({
                                        ...current,
                                        start_date: event.target.value,
                                        end_date: current.end_date < event.target.value ? event.target.value : current.end_date,
                                    }))
                                }
                                required
                            />
                        </Field>
                        {!data.all_day && (
                            <Field id="off-start-time" label="Start time" error={errors.start_time}>
                                <Input
                                    id="off-start-time"
                                    type="time"
                                    step={900}
                                    value={data.start_time}
                                    onChange={(event) => setData('start_time', event.target.value)}
                                    required
                                />
                            </Field>
                        )}
                        <Field id="off-end-date" label={data.all_day ? 'Last day' : 'Until'} error={errors.end_date}>
                            <Input
                                id="off-end-date"
                                type="date"
                                min={data.start_date}
                                value={data.end_date}
                                onChange={(event) => setData('end_date', event.target.value)}
                                required
                            />
                        </Field>
                        {!data.all_day && (
                            <Field id="off-end-time" label="End time" error={errors.end_time}>
                                <Input
                                    id="off-end-time"
                                    type="time"
                                    step={900}
                                    value={data.end_time}
                                    onChange={(event) => setData('end_time', event.target.value)}
                                    required
                                />
                            </Field>
                        )}
                    </div>
                    <Field id="off-reason" label="Reason" error={errors.reason} hint="Optional, e.g. “Annual leave” or “Christmas Day”.">
                        <Input id="off-reason" value={data.reason} maxLength={120} onChange={(event) => setData('reason', event.target.value)} />
                    </Field>
                    <p className="text-ink-soft text-xs">
                        Bookings already inside this time aren’t moved: they’re marked “Needs attention” for you to sort out.
                    </p>
                    <div className="flex justify-end pt-2">
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Add time off
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function CrewsIndex({ crews, timeOff, colors }: CrewsProps) {
    const [editing, setEditing] = useState<CrewRow | null>(null);
    const [crewOpen, setCrewOpen] = useState(false);
    const [offOpen, setOffOpen] = useState(false);

    const openCrew = (crew: CrewRow | null) => {
        setEditing(crew);
        setCrewOpen(true);
    };

    const removeTimeOff = (off: TimeOffRow) => {
        if (!window.confirm('Remove this time off? Those times can be booked again.')) return;
        router.delete(route('admin.time-off.destroy', off.id), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Teams & hours" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Settings"
                    title="Teams & hours"
                    description="Who does the cleans and when they work. Online booking only offers times when a team is free."
                    actions={
                        <Button type="button" className="h-11 rounded-full px-6" onClick={() => openCrew(null)}>
                            <Plus />
                            Add team
                        </Button>
                    }
                />

                <section className="mt-8">
                    {crews.length === 0 ? (
                        <div className="border-line bg-paper flex flex-col items-center rounded-[1.5rem] border px-6 py-14 text-center">
                            <Sparkle className="text-teal size-7" />
                            <p className="text-ink mt-3 font-medium">No teams yet</p>
                            <p className="text-ink-soft mt-1 max-w-sm text-sm">
                                Add your first team and its working hours. Bookings are matched to a free team.
                            </p>
                        </div>
                    ) : (
                        <ul className="grid gap-4 sm:grid-cols-2">
                            {crews.map((crew) => (
                                <li
                                    key={crew.id}
                                    className={cn('border-line bg-paper rounded-[1.5rem] border border-l-4 p-5', crewColor(crew.color).edge)}
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <h2 className="font-display text-ink flex flex-wrap items-center gap-2 text-xl break-words">
                                                {crew.name}
                                                {!crew.is_active && (
                                                    <span className="bg-sand text-ink rounded-full px-2 py-0.5 font-sans text-[0.7rem] font-semibold">
                                                        Paused
                                                    </span>
                                                )}
                                            </h2>
                                            {crew.members && <p className="text-ink-soft mt-0.5 text-sm break-words">{crew.members}</p>}
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openCrew(crew)}
                                            aria-label={`Edit ${crew.name}`}
                                        >
                                            <Pencil />
                                        </Button>
                                    </div>
                                    <p className="text-ink mt-3 text-sm">{hoursSummary(crew.hours)}</p>
                                    <p className="text-ink-soft mt-1 text-xs">
                                        {crew.upcoming === 0
                                            ? 'No upcoming bookings'
                                            : `${crew.upcoming} upcoming ${crew.upcoming === 1 ? 'booking' : 'bookings'}`}
                                    </p>
                                    <Cleaners crew={crew} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="mt-10">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="font-display text-ink text-2xl">Time off</h2>
                            <p className="text-ink-soft mt-1 text-sm">Current and upcoming leave and closures.</p>
                        </div>
                        <Button type="button" variant="outline" className="h-11 rounded-full px-5" onClick={() => setOffOpen(true)}>
                            <CalendarOff />
                            Add time off
                        </Button>
                    </div>

                    <div className="border-line bg-paper mt-4 rounded-[1.5rem] border p-2 sm:p-3">
                        {timeOff.length === 0 ? (
                            <p className="text-ink-soft px-4 py-8 text-center text-sm">No time off coming up.</p>
                        ) : (
                            <ul className="divide-line divide-y">
                                {timeOff.map((off) => (
                                    <li key={off.id} className="flex items-center gap-3 px-3 py-3.5">
                                        <span
                                            aria-hidden="true"
                                            className={cn('size-2.5 shrink-0 rounded-full', off.crew ? crewColor(off.crew.color).dot : 'bg-ink')}
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="text-ink text-sm font-medium">{off.crew ? off.crew.name : 'Whole business closed'}</p>
                                            <p className="text-ink-soft text-sm break-words">
                                                {formatPeriod(off.startsAt, off.endsAt)}
                                                {off.reason && ` · ${off.reason}`}
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => removeTimeOff(off)}
                                            aria-label="Remove this time off"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </section>
            </div>

            <CrewDialog crew={editing} colors={colors} open={crewOpen} onOpenChange={setCrewOpen} />
            <TimeOffDialog crews={crews} open={offOpen} onOpenChange={setOffOpen} />
        </AppLayout>
    );
}
