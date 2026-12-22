import { Field, FormSection } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { CircleCheck, CircleDashed, LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, type ReactNode } from 'react';

// A type, not an interface: Inertia's form data needs an index signature.
type BookingWindow = {
    /** Null for a window added on this page: the server gives it one. */
    key: string | null;
    label: string;
    start: string;
    end: string;
};

interface BookingSettingsProps {
    settings: {
        enabled: boolean;
        days: number[];
        windows: BookingWindow[];
        lead_hours: number;
        horizon_days: number;
        buffer_minutes: number;
        cancel_cutoff_hours: number;
        reminder_hours: number;
        series_weeks_ahead: number;
        recipients: string[];
        terms: string;
        review_url: string | null;
    };
    fallbackRecipient: string | null;
    maxRecipients: number;
    /** What online booking needs before it can be switched on. */
    setup: { crews: number; bookableServices: number; ready: boolean };
}

type FormData = {
    enabled: boolean;
    days: number[];
    windows: BookingWindow[];
    lead_hours: number;
    horizon_days: number;
    buffer_minutes: number;
    cancel_cutoff_hours: number;
    reminder_hours: number;
    series_weeks_ahead: number;
    recipients: string;
    terms: string;
    review_url: string;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Online booking', href: '/admin/bookings/settings' }];

const MAX_WINDOWS = 6;

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const SELECT = 'border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm';

const plural = (count: number, one: string, many: string) => `${count} ${count === 1 ? one : many}`;

const hours = (value: number) => (value % 24 === 0 && value > 0 ? plural(value / 24, 'day', 'days') : plural(value, 'hour', 'hours'));

const minutes = (value: number) => (value % 60 === 0 && value > 0 ? plural(value / 60, 'hour', 'hours') : plural(value, 'minute', 'minutes'));

/** The usual choices, plus the saved value if it isn't one of them. */
const choices = (values: number[], current: number, label: (value: number) => string) =>
    [...new Set([...values, current])].sort((a, b) => a - b).map((value) => ({ value, label: label(value) }));

function Toggle({
    checked,
    onChange,
    label,
    hint,
    disabled,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label: string;
    hint?: string;
    disabled?: boolean;
}) {
    return (
        <label className="flex items-start gap-3 sm:col-span-2">
            <Switch checked={checked} onCheckedChange={onChange} disabled={disabled} className="mt-0.5" />
            <span>
                <span className="text-ink block text-sm font-medium">{label}</span>
                {hint && <span className="text-ink-soft block text-xs">{hint}</span>}
            </span>
        </label>
    );
}

function Choice({
    id,
    label,
    hint,
    error,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    value: number;
    options: { value: number; label: string }[];
    onChange: (value: number) => void;
}) {
    return (
        <Field id={id} label={label} hint={hint} error={error}>
            <select id={id} value={value} onChange={(event) => onChange(Number(event.target.value))} className={SELECT}>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Field>
    );
}

function SetupStep({ done, children }: { done: boolean; children: ReactNode }) {
    const Icon = done ? CircleCheck : CircleDashed;

    return (
        <li className="flex items-start gap-2.5">
            <Icon aria-hidden="true" className={done ? 'text-teal-deep mt-0.5 size-4 shrink-0' : 'text-ink-soft mt-0.5 size-4 shrink-0'} />
            <span>{children}</span>
        </li>
    );
}

/** The form's values for the saved settings. */
const formValues = (settings: BookingSettingsProps['settings']): FormData => ({
    ...settings,
    recipients: settings.recipients.join(', '),
    terms: settings.terms,
    review_url: settings.review_url ?? '',
});

export default function BookingSettings({ settings, fallbackRecipient, maxRecipients, setup }: BookingSettingsProps) {
    const { data, setData, setDefaults, put, processing, errors, isDirty } = useForm<FormData>(formValues(settings));
    const errorFor = (key: string): string | undefined =>
        Object.entries(errors as Record<string, string>).find(([name]) => name === key || name.startsWith(`${key}.`))?.[1];

    const setWindow = (index: number, values: Partial<BookingWindow>) =>
        setData(
            'windows',
            data.windows.map((window, i) => (i === index ? { ...window, ...values } : window)),
        );

    const addWindow = () => {
        const last = data.windows[data.windows.length - 1];
        const start = last?.end ?? '08:00';
        const [hour, minute] = start.split(':').map(Number);
        const end = `${String(Math.min(hour + 2, 23)).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
        setData('windows', [...data.windows, { key: null, label: '', start, end }]);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('admin.bookings.settings.update'), {
            preserveScroll: true,
            // Take back what was saved: new windows now have their keys (a second save must keep them), in start-time order.
            onSuccess: (page) => {
                const saved = formValues((page.props as unknown as BookingSettingsProps).settings);
                setData(saved);
                setDefaults(saved);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Online booking" />

            <form onSubmit={submit} className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Settings"
                    title="Online booking"
                    description="How customers book on the website: when it’s on, the arrival windows they choose from, and the rules for changes."
                    actions={
                        <Button type="submit" disabled={processing || !isDirty} className="h-11 rounded-full px-6">
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save changes
                        </Button>
                    }
                />

                <div className="border-line bg-paper mt-8 rounded-[1.5rem] border px-6 sm:px-8">
                    <FormSection
                        title="On the website"
                        description="Off, the website keeps offering quotes only. On, customers send booking requests with the days and times that suit them."
                    >
                        <ul className="text-ink space-y-2 text-sm sm:col-span-2">
                            <SetupStep done={setup.crews > 0}>
                                {setup.crews > 0
                                    ? plural(setup.crews, 'cleaner or team', 'cleaners or teams') + ' with working hours'
                                    : 'No cleaner or team with working hours yet'}{' '}
                                ·{' '}
                                <Link href={route('admin.crews.index')} className="text-teal-deep font-semibold hover:underline">
                                    Cleaners &amp; hours
                                </Link>
                            </SetupStep>
                            <SetupStep done={setup.bookableServices > 0}>
                                {setup.bookableServices > 0
                                    ? plural(setup.bookableServices, 'service', 'services') + ' can be booked online'
                                    : 'No service can be booked online yet (switch it on, with its times, on the service)'}{' '}
                                ·{' '}
                                <Link href={route('admin.services.index')} className="text-teal-deep font-semibold hover:underline">
                                    Services
                                </Link>
                            </SetupStep>
                        </ul>
                        <Toggle
                            checked={data.enabled}
                            onChange={(enabled) => setData('enabled', enabled)}
                            disabled={!setup.ready && !data.enabled}
                            label="Take bookings on the website"
                            hint={
                                setup.ready
                                    ? 'Adds “Book online” to the website for services that can be booked.'
                                    : 'Finish the two steps above to switch this on.'
                            }
                        />
                        {errors.enabled && <p className="text-sm text-red-700 sm:col-span-2">{errors.enabled}</p>}
                        <p className="text-ink-soft text-xs sm:col-span-2">
                            Website bookings are requests: each one waits, unassigned, for you to call the customer, agree the day and cleaner, move
                            it there and confirm it.
                        </p>
                    </FormSection>

                    <FormSection
                        title="Days customers can choose"
                        description="The days offered under “Which days suit you best?”, besides “Any day”. Nothing is checked against your cleaners’ hours."
                    >
                        <fieldset className="sm:col-span-2">
                            <legend className="sr-only">Days customers can choose</legend>
                            <div className="flex flex-wrap gap-2">
                                {WEEKDAYS.map((label, index) => {
                                    const day = index + 1;
                                    const checked = data.days.includes(day);

                                    return (
                                        <label
                                            key={label}
                                            className={`has-[:focus-visible]:ring-teal flex h-10 cursor-pointer items-center gap-2 rounded-full border px-4 text-sm font-medium has-[:focus-visible]:ring-2 ${checked ? 'border-teal-deep bg-teal-deep text-white' : 'border-line text-ink'}`}
                                        >
                                            <input
                                                type="checkbox"
                                                className="sr-only"
                                                checked={checked}
                                                onChange={() =>
                                                    setData(
                                                        'days',
                                                        checked
                                                            ? data.days.filter((value) => value !== day)
                                                            : [...data.days, day].sort((a, b) => a - b),
                                                    )
                                                }
                                            />
                                            {label}
                                        </label>
                                    );
                                })}
                            </div>
                            {errorFor('days') && <p className="mt-2 text-sm text-red-700">{errorFor('days')}</p>}
                        </fieldset>
                    </FormSection>

                    <FormSection
                        title="Arrival windows"
                        description="Customers choose a window for the team to arrive in, not an exact time. Times are on the quarter hour and can’t overlap."
                    >
                        <div className="space-y-3 sm:col-span-2">
                            {data.windows.map((window, index) => (
                                <div
                                    key={window.key ?? `new-${index}`}
                                    className="border-line grid grid-cols-2 items-end gap-3 rounded-2xl border p-3 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                                >
                                    <div className="col-span-2 sm:col-span-1">
                                        <Field id={`window-${index}-label`} label="Name" error={errorFor(`windows.${index}.label`)}>
                                            <Input
                                                id={`window-${index}-label`}
                                                value={window.label}
                                                maxLength={40}
                                                placeholder="8–11 am"
                                                onChange={(event) => setWindow(index, { label: event.target.value })}
                                                required
                                            />
                                        </Field>
                                    </div>
                                    <Field id={`window-${index}-start`} label="From" error={errorFor(`windows.${index}.start`)}>
                                        <Input
                                            id={`window-${index}-start`}
                                            type="time"
                                            step={900}
                                            value={window.start}
                                            onChange={(event) => setWindow(index, { start: event.target.value })}
                                            required
                                        />
                                    </Field>
                                    <Field id={`window-${index}-end`} label="To" error={errorFor(`windows.${index}.end`)}>
                                        <Input
                                            id={`window-${index}-end`}
                                            type="time"
                                            step={900}
                                            value={window.end}
                                            onChange={(event) => setWindow(index, { end: event.target.value })}
                                            required
                                        />
                                    </Field>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="col-span-2 h-10 justify-self-end sm:col-span-1"
                                        disabled={data.windows.length === 1}
                                        onClick={() =>
                                            setData(
                                                'windows',
                                                data.windows.filter((_, i) => i !== index),
                                            )
                                        }
                                        aria-label={`Remove ${window.label || 'this window'}`}
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            ))}
                            {errors.windows && <p className="text-sm text-red-700">{errors.windows}</p>}
                            {data.windows.length < MAX_WINDOWS && (
                                <Button type="button" variant="outline" onClick={addWindow} className="rounded-full">
                                    <Plus />
                                    Add window
                                </Button>
                            )}
                            <p className="text-ink-soft text-xs">
                                Bookings keep the window they were made with. Regular cleans in a removed window are flagged for you to move.
                            </p>
                        </div>
                    </FormSection>

                    <FormSection
                        title="Timing"
                        description="How much notice you need, how far ahead customers can book, and the travel time kept between jobs."
                    >
                        <Choice
                            id="lead_hours"
                            label="Minimum notice"
                            hint="The earliest a clean can start, from the moment of booking."
                            error={errors.lead_hours}
                            value={data.lead_hours}
                            options={choices([0, 2, 4, 12, 24, 48, 72, 168], data.lead_hours, (value) => (value === 0 ? 'No notice' : hours(value)))}
                            onChange={(value) => setData('lead_hours', value)}
                        />
                        <Choice
                            id="horizon_days"
                            label="Book up to"
                            error={errors.horizon_days}
                            value={data.horizon_days}
                            options={choices([14, 30, 60, 90, 180], data.horizon_days, (value) => `${plural(value, 'day', 'days')} ahead`)}
                            onChange={(value) => setData('horizon_days', value)}
                        />
                        <Choice
                            id="buffer_minutes"
                            label="Travel time between jobs"
                            hint="Kept free before and after every job of the same team."
                            error={errors.buffer_minutes}
                            value={data.buffer_minutes}
                            options={choices([0, 15, 30, 45, 60, 90, 120], data.buffer_minutes, (value) => (value === 0 ? 'None' : minutes(value)))}
                            onChange={(value) => setData('buffer_minutes', value)}
                        />
                        <Choice
                            id="series_weeks_ahead"
                            label="Plan regular cleans"
                            hint="How far ahead their visits appear in the calendar."
                            error={errors.series_weeks_ahead}
                            value={data.series_weeks_ahead}
                            options={choices([4, 8, 12, 26], data.series_weeks_ahead, (value) => `${plural(value, 'week', 'weeks')} ahead`)}
                            onChange={(value) => setData('series_weeks_ahead', value)}
                        />
                    </FormSection>

                    <FormSection
                        title="Changes and reminders"
                        description="Customers can reschedule or cancel with the link in their emails until the deadline; after it they need to call you."
                    >
                        <Choice
                            id="cancel_cutoff_hours"
                            label="Changes allowed until"
                            error={errors.cancel_cutoff_hours}
                            value={data.cancel_cutoff_hours}
                            options={choices([0, 12, 24, 48, 72], data.cancel_cutoff_hours, (value) =>
                                value === 0 ? 'Any time before the visit' : `${hours(value)} before`,
                            )}
                            onChange={(value) => setData('cancel_cutoff_hours', value)}
                        />
                        <Choice
                            id="reminder_hours"
                            label="Reminder email"
                            error={errors.reminder_hours}
                            value={data.reminder_hours}
                            options={choices([0, 24, 48, 72], data.reminder_hours, (value) =>
                                value === 0 ? 'Don’t send reminders' : `${hours(value)} before`,
                            )}
                            onChange={(value) => setData('reminder_hours', value)}
                        />
                    </FormSection>

                    <FormSection title="Notifications" description="Who is emailed when a booking is made, changed or cancelled.">
                        <Field
                            id="recipients"
                            label="Send booking emails to"
                            error={errorFor('recipients')}
                            hint={`Up to ${maxRecipients} addresses, separated by commas. Leave empty to use ${fallbackRecipient ?? 'the address in Business details'}.`}
                            wide
                        >
                            <Input
                                id="recipients"
                                value={data.recipients}
                                onChange={(event) => setData('recipients', event.target.value)}
                                placeholder={fallbackRecipient ?? 'hello@maidora.au'}
                                inputMode="email"
                                autoComplete="off"
                            />
                        </Field>
                    </FormSection>

                    <FormSection
                        title="Terms and reviews"
                        description="Shown before customers confirm, and used in the thank-you email after a clean."
                    >
                        <Field
                            id="terms"
                            label="Booking terms"
                            error={errors.terms}
                            counter={{ value: data.terms, max: 2000 }}
                            hint="Cancellation policy and anything customers should know. Empty: Maidora’s standard terms (24 hours’ notice, $50 late cancellation or call-out fee)."
                            wide
                        >
                            <Textarea id="terms" rows={5} value={data.terms} onChange={(event) => setData('terms', event.target.value)} />
                        </Field>
                        <Field
                            id="review_url"
                            label="Review link"
                            error={errors.review_url}
                            hint="Your Google review link. When set, customers are invited to leave a review after a completed clean."
                            wide
                        >
                            <Input
                                id="review_url"
                                type="url"
                                value={data.review_url}
                                onChange={(event) => setData('review_url', event.target.value)}
                                placeholder="https://g.page/r/…"
                            />
                        </Field>
                    </FormSection>
                </div>
            </form>
        </AppLayout>
    );
}
