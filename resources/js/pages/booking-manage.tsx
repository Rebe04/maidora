import { CalendarPicker } from '@/components/site/booking/calendar-picker';
import { longDay } from '@/components/site/booking/types';
import { FieldError, labelClass, textareaClass } from '@/components/site/form-fields';
import { money } from '@/components/site/format';
import { Eyebrow, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { cn } from '@/lib/utils';
import { type Contact, type Service } from '@/types/site';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { CalendarClock, LoaderCircle, Phone, X } from 'lucide-react';
import { useEffect, useId, useState, type FormEventHandler } from 'react';

interface ManageBookingProps {
    services: Service[];
    contact: Contact;
    booking: {
        reference: string;
        status: 'pending' | 'confirmed' | 'declined' | 'cancelled' | 'completed' | 'no_show';
        statusLabel: string;
        service: string;
        home: string;
        extras: string[];
        frequency: string;
        date: string;
        arrival: string;
        address: string;
        /** Cents. */
        price: number | null;
        /** A visit of a regular clean: cancelling skips just this one. */
        regular: boolean;
        /** A website request not arranged yet: what the customer asked for, shown instead of the day and arrival. */
        preferences: { label: string; value: string }[] | null;
        /** A website request the office hasn't confirmed: it can't be moved here, only cancelled. */
        request: boolean;
    };
    canMove: boolean;
    canCancel: boolean;
    cutoffHours: number;
    windows: { key: string; label: string }[];
    /** Signed links for this booking's actions. */
    urls: { availability: string; reschedule: string; cancel: string };
}

const STATUS_TONES: Record<ManageBookingProps['booking']['status'], string> = {
    pending: 'bg-amber-100 text-amber-900',
    confirmed: 'bg-mint text-teal-deep',
    completed: 'bg-sky-100 text-sky-900',
    cancelled: 'bg-linen text-ink-soft',
    declined: 'bg-linen text-ink-soft',
    no_show: 'bg-linen text-ink-soft',
};

/** "Too late to change online", repeated next to the form that caused it. */
function PageError() {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return errors.form ? (
        <p role="alert" className="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800">
            {errors.form}
        </p>
    ) : null;
}

type MonthDays = { first: string; last: string; days: Record<string, string[]> };

/** Pick a new day and arrival window; the booking's own time counts as free. */
function Reschedule({ urls, windows, onClose }: { urls: ManageBookingProps['urls']; windows: ManageBookingProps['windows']; onClose: () => void }) {
    const id = useId();
    const [month, setMonth] = useState<string | null>(null);
    const [range, setRange] = useState<{ first: string; last: string } | null>(null);
    const [months, setMonths] = useState<Record<string, Record<string, string[]>>>({});
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const { data, setData, post, processing, errors, clearErrors } = useForm({ date: '', window_key: '' });

    useEffect(() => {
        const controller = new AbortController();
        const now = new Date();
        const shown = month ?? `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
        setFailed(false);
        fetch(`${urls.availability}&month=${shown}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
            .then((response) => (response.ok ? (response.json() as Promise<MonthDays>) : Promise.reject(new Error(String(response.status)))))
            .then((result) => {
                setRange({ first: result.first, last: result.last });
                setMonths((current) => ({ ...current, [shown]: result.days }));
                // The first visit opens on the first bookable month.
                if (!month) setMonth(result.first.slice(0, 7) > shown ? result.first.slice(0, 7) : shown);
            })
            .catch(() => {
                if (!controller.signal.aborted) setFailed(true);
            });

        return () => controller.abort();
    }, [month, urls.availability, attempt]);

    const days = month ? (months[month] ?? null) : null;
    const free = data.date ? (months[data.date.slice(0, 7)]?.[data.date] ?? []) : [];

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(urls.reschedule, {
            preserveScroll: true,
            onSuccess: onClose,
            onError: (serverErrors) => {
                // Someone else took that time: fetch the month again and choose anew.
                if (serverErrors.window_key) {
                    setData('window_key', '');
                    setMonths({});
                    setAttempt((value) => value + 1);
                }
            },
        });
    };

    return (
        <form onSubmit={submit} className="border-line bg-paper mt-6 rounded-[2rem] border p-5 sm:p-8">
            <div className="flex items-start justify-between gap-4">
                <h2 id={`${id}-title`} className="font-display text-ink text-2xl">
                    Choose a new time
                </h2>
                <button type="button" onClick={onClose} className="text-ink-soft hover:text-ink -m-2 cursor-pointer rounded-full p-2">
                    <X aria-hidden="true" className="size-5" />
                    <span className="sr-only">Keep the current time</span>
                </button>
            </div>
            {failed ? (
                <p role="alert" className="text-ink-soft mt-4 text-sm">
                    We couldn’t load the free times.{' '}
                    <button
                        type="button"
                        onClick={() => setAttempt((value) => value + 1)}
                        className="text-teal-deep cursor-pointer font-semibold hover:underline"
                    >
                        Try again
                    </button>
                </p>
            ) : month && range ? (
                <div className="mt-5">
                    <CalendarPicker
                        month={month}
                        onMonthChange={setMonth}
                        days={days}
                        first={range.first}
                        last={range.last}
                        value={data.date}
                        onChange={(date) => {
                            setData({ date, window_key: '' });
                            clearErrors();
                        }}
                        loading={days === null}
                        labelledBy={`${id}-title`}
                    />
                </div>
            ) : (
                <p className="text-ink-soft mt-4 flex items-center gap-2 text-sm">
                    <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
                    Finding free times…
                </p>
            )}
            {data.date && (
                <fieldset className="mt-6">
                    <legend className={labelClass}>Arrival time on {longDay(data.date)}</legend>
                    <div className="mt-3 grid gap-2 sm:grid-cols-3">
                        {windows.map((window) => {
                            const open = free.includes(window.key);

                            return (
                                <label key={window.key} className="relative">
                                    <input
                                        type="radio"
                                        name={`${id}-window`}
                                        disabled={!open}
                                        checked={data.window_key === window.key}
                                        onChange={() => {
                                            setData('window_key', window.key);
                                            clearErrors();
                                        }}
                                        className="peer sr-only"
                                    />
                                    <span
                                        className={cn(
                                            'peer-focus-visible:ring-teal flex h-14 items-center justify-center rounded-2xl border text-sm font-semibold transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2',
                                            data.window_key === window.key
                                                ? 'border-teal-deep bg-teal-deep text-white'
                                                : open
                                                  ? 'border-line text-ink hover:border-teal/60 cursor-pointer'
                                                  : 'border-line text-ink-soft/50 cursor-not-allowed line-through',
                                        )}
                                    >
                                        {window.label}
                                        {!open && <span className="sr-only"> (full)</span>}
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                </fieldset>
            )}
            <FieldError message={errors.window_key ?? errors.date} />
            <PageError />
            <button
                type="submit"
                disabled={processing || !data.date || !data.window_key}
                className="bg-teal-deep hover:bg-teal-night mt-6 inline-flex h-12 cursor-pointer items-center gap-2 rounded-full px-7 font-semibold text-white transition-colors disabled:cursor-not-allowed disabled:opacity-60"
            >
                {processing && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
                Move my booking
            </button>
        </form>
    );
}

/** Cancel the booking (or skip this visit of a regular clean), with an optional reason. */
function Cancel({ url, regular, request, onClose }: { url: string; regular: boolean; request: boolean; onClose: () => void }) {
    const id = useId();
    const { data, setData, post, processing, errors } = useForm({ reason: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(url, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <form onSubmit={submit} className="border-line bg-paper mt-6 rounded-[2rem] border p-5 sm:p-8">
            <h2 className="font-display text-ink text-2xl">
                {regular ? 'Skip this visit?' : request ? 'Cancel this request?' : 'Cancel this booking?'}
            </h2>
            <p className="text-ink-soft mt-2 text-sm">
                {regular
                    ? 'Only this visit is skipped: your regular clean carries on as usual.'
                    : request
                      ? 'We won’t go ahead with it. You can always book again.'
                      : 'Its time will be offered to someone else.'}
            </p>
            <div className="mt-5">
                <label htmlFor={`${id}-reason`} className={labelClass}>
                    Anything we should know? <span className="text-ink-soft font-normal">(optional)</span>
                </label>
                <textarea
                    id={`${id}-reason`}
                    rows={3}
                    maxLength={300}
                    value={data.reason}
                    onChange={(event) => setData('reason', event.target.value)}
                    className={textareaClass}
                />
                <FieldError message={errors.reason} />
            </div>
            <PageError />
            <div className="mt-6 flex flex-wrap items-center gap-3">
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex h-12 cursor-pointer items-center gap-2 rounded-full bg-red-700 px-7 font-semibold text-white transition-colors hover:bg-red-800 disabled:opacity-60"
                >
                    {processing && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
                    {regular ? 'Skip this visit' : request ? 'Cancel request' : 'Cancel booking'}
                </button>
                <button type="button" onClick={onClose} className="text-ink hover:text-teal-deep h-12 cursor-pointer px-3 font-semibold">
                    Keep it
                </button>
            </div>
        </form>
    );
}

export default function ManageBooking({ services, contact, booking, canMove, canCancel, cutoffHours, windows, urls }: ManageBookingProps) {
    const { flash, errors } = usePage<{ flash?: { success?: string | null }; errors: Record<string, string> }>().props;
    const [action, setAction] = useState<'move' | 'cancel' | null>(null);
    const holds = booking.status === 'pending' || booking.status === 'confirmed';

    const when: [string, string | null][] = booking.preferences
        ? booking.preferences.map(({ label, value }) => [label, value])
        : [
              ['Day', longDay(booking.date)],
              ['Arrival', booking.arrival],
          ];
    const rows: [string, string | null][] = [
        ...when,
        ['Service', booking.service],
        ['Home', booking.home],
        ['How often', booking.frequency],
        ['Extras', booking.extras.length ? booking.extras.join(', ') : null],
        ['Address', booking.address],
        ['Price', booking.price === null ? null : money(booking.price)],
    ];

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={`Your booking ${booking.reference}`}>
                <meta head-key="robots" name="robots" content="noindex, nofollow" />
            </Head>

            <section className="relative overflow-clip">
                <Sparkle aria-hidden="true" className="text-teal/[0.08] absolute top-14 right-[5%] hidden size-56 lg:block" />
                <div className="relative mx-auto max-w-3xl px-5 pt-14 pb-24 sm:px-8 lg:pt-20">
                    <Eyebrow>Booking {booking.reference}</Eyebrow>
                    <div className="mt-6 flex flex-wrap items-center gap-3">
                        <h1 className="font-display text-ink text-[clamp(2.3rem,5vw,3.6rem)] leading-[1.02] tracking-[-0.02em]">Your booking</h1>
                        <span className={cn('rounded-full px-3 py-1 text-sm font-semibold', STATUS_TONES[booking.status])}>
                            {booking.statusLabel}
                        </span>
                    </div>

                    {flash?.success && (
                        <p role="status" className="bg-mint text-ink mt-6 rounded-2xl px-5 py-4">
                            {flash.success}
                        </p>
                    )}
                    {errors.form && (
                        <p role="alert" className="mt-6 rounded-2xl bg-red-50 px-5 py-4 text-red-800">
                            {errors.form}
                        </p>
                    )}

                    <dl className="border-line bg-paper divide-line mt-8 divide-y rounded-[2rem] border px-6 sm:px-8">
                        {rows
                            .filter((row): row is [string, string] => row[1] !== null)
                            .map(([label, value]) => (
                                <div key={label} className="grid grid-cols-[minmax(6.5rem,35%)_1fr] gap-4 py-4 text-sm sm:text-base">
                                    <dt className="text-ink-soft">{label}</dt>
                                    <dd className="text-ink min-w-0 break-words">{value}</dd>
                                </div>
                            ))}
                    </dl>

                    {holds && booking.preferences && (
                        <p className="bg-linen text-ink mt-6 rounded-2xl px-5 py-4 leading-relaxed">
                            We’ll call you to agree the exact day, the time and your cleaner, then confirm your booking by email.
                        </p>
                    )}

                    {holds && (canMove || canCancel) && action === null && (
                        <div className="mt-6 flex flex-wrap gap-3">
                            {canMove && (
                                <button
                                    type="button"
                                    onClick={() => setAction('move')}
                                    className="bg-teal-deep hover:bg-teal-night inline-flex h-12 cursor-pointer items-center gap-2 rounded-full px-6 font-semibold text-white transition-colors"
                                >
                                    <CalendarClock aria-hidden="true" className="size-4" />
                                    Change the time
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => setAction('cancel')}
                                className="border-ink/15 text-ink hover:border-ink/35 inline-flex h-12 cursor-pointer items-center rounded-full border px-6 font-semibold transition-colors"
                            >
                                {booking.regular ? 'Skip this visit' : booking.request ? 'Cancel request' : 'Cancel booking'}
                            </button>
                        </div>
                    )}
                    {holds && canMove && action === 'move' && <Reschedule urls={urls} windows={windows} onClose={() => setAction(null)} />}
                    {holds && canCancel && action === 'cancel' && (
                        <Cancel url={urls.cancel} regular={booking.regular} request={booking.request} onClose={() => setAction(null)} />
                    )}

                    {holds && (
                        <p className="text-ink-soft mt-6 text-sm leading-relaxed">
                            {booking.request
                                ? canCancel
                                    ? 'You can cancel your request here. To change anything else, call us.'
                                    : `It’s less than ${cutoffHours} hours to your clean, so it can’t be changed online.`
                                : canMove
                                  ? `You can change or cancel online up to ${cutoffHours} hours before the clean.`
                                  : `It’s less than ${cutoffHours} hours to your clean, so it can’t be changed online.`}{' '}
                            {booking.regular && 'To stop your regular clean altogether, get in touch. '}
                            {contact.phone && (
                                <a
                                    href={`tel:${contact.phone.replace(/\s+/g, '')}`}
                                    className="text-teal-deep inline-flex items-center gap-1 font-semibold hover:underline"
                                >
                                    <Phone aria-hidden="true" className="size-3.5" />
                                    {contact.phone}
                                </a>
                            )}
                        </p>
                    )}
                    {!holds && (
                        <p className="text-ink-soft mt-6 text-sm">
                            Want to book another clean?{' '}
                            <Link href="/" className="text-teal-deep font-semibold hover:underline">
                                Visit our website
                            </Link>
                            .
                        </p>
                    )}
                </div>
            </section>
        </SiteLayout>
    );
}
