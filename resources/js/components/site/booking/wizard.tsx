import { FieldError, inputClass, labelClass, textareaClass } from '@/components/site/form-fields';
import { duration, hours, money } from '@/components/site/format';
import { EASE_OUT, SPRING } from '@/components/site/motion';
import { Sparkle } from '@/components/site/ui';
import { useQuoteHref } from '@/components/site/use-site-navigation';
import { cn } from '@/lib/utils';
import { type BookContent } from '@/types/content';
import { type Contact, type ServiceAreaOption } from '@/types/site';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, ChevronDown, LoaderCircle, Phone, ShieldCheck } from 'lucide-react';
import { AnimatePresence, m, useReducedMotion } from 'motion/react';
import { useCallback, useEffect, useId, useRef, useState, type FormEventHandler, type ReactNode } from 'react';
import { CalendarPicker } from './calendar-picker';
import { BookingSummary } from './summary';
import {
    longDay,
    MAX_VISITS_PER_WEEK,
    quoteFor,
    visitsPerWeek,
    WEEKDAY_NAMES,
    type BookingForm,
    type BookingWizardData,
    type PreferredDay,
} from './types';

const STEPS = ['Where', 'Your home', 'When', 'Your details', 'Review'] as const;

const HEADINGS = ['Where and what', 'Tell us about your home', 'When suits you?', 'Your details', 'Check and book'];

/** The look of a pill-shaped choice (`Choices`, the days). */
const pill = (selected: boolean) =>
    cn(
        'peer-focus-visible:ring-teal flex h-11 min-w-11 cursor-pointer items-center justify-center rounded-full border px-4 text-sm font-medium transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2',
        selected ? 'border-teal-deep bg-teal-deep text-white' : 'border-line bg-paper text-ink hover:border-teal/60',
    );

/** The look of a card-shaped choice (arrival windows, how to start). */
const card = (selected: boolean) =>
    cn(
        'peer-focus-visible:ring-teal flex min-h-14 cursor-pointer items-center justify-center rounded-2xl border px-4 py-3 text-center text-sm font-semibold transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2',
        selected ? 'border-teal-deep bg-teal-deep text-white' : 'border-line text-ink hover:border-teal/60',
    );

/** Which step shows each field, so a server error takes the visitor back to it. */
const FIELD_STEP: Record<string, number> = {
    suburb: 0,
    service_id: 0,
    frequency: 0,
    visits_per_week: 0,
    bedrooms: 1,
    bathrooms: 1,
    minutes: 1,
    extras: 1,
    days: 2,
    window_key: 2,
    start: 2,
    start_date: 2,
    name: 3,
    email: 3,
    phone: 3,
    line1: 3,
    line2: 3,
    postcode: 3,
    access_instructions: 3,
    parking: 3,
    pets: 3,
    customer_notes: 3,
    accept_terms: 4,
    website: 4,
    form: 4,
};

/** Kept for the tab's next visit; access codes and notes aren't. */
const DRAFTED = [
    'suburb',
    'service_id',
    'frequency',
    'visits_per_week',
    'bedrooms',
    'bathrooms',
    'minutes',
    'extras',
    'days',
    'window_key',
    'start',
    'start_date',
    'name',
    'email',
    'phone',
    'line1',
    'line2',
    'postcode',
    'parking',
    'pets',
] as const;

const DRAFT_KEY = 'maidora:booking-draft';

const normalise = (value: string) => value.trim().toLowerCase().replace(/\s+/g, ' ');

/** A row of pill-shaped native radios (the Prices estimator's look). */
function Choices({
    legend,
    name,
    options,
    value,
    onChange,
}: {
    legend: string;
    name: string;
    options: { value: string; label: string }[];
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <fieldset>
            <legend className={labelClass}>{legend}</legend>
            <div className="mt-3 flex flex-wrap gap-2">
                {options.map((option) => (
                    <label key={option.value} className="relative">
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={value === option.value}
                            onChange={() => onChange(option.value)}
                            className="peer sr-only"
                        />
                        <span className={pill(value === option.value)}>{option.label}</span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

function Field({ id, label, optional, error, children }: { id: string; label: string; optional?: boolean; error?: string; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className={labelClass}>
                {label} {optional && <span className="text-ink-soft font-normal">(optional)</span>}
            </label>
            {children}
            <FieldError id={`${id}-error`} message={error} />
        </div>
    );
}

export function BookingWizard({
    content,
    wizard,
    areas,
    contact,
    preview,
}: {
    content: BookContent;
    wizard: BookingWizardData;
    areas: ServiceAreaOption[];
    contact: Contact;
    preview: boolean;
}) {
    // "Ask for a quote instead" links: the quote form, or Contact while the form is hidden.
    const askHref = useQuoteHref('/#quote', { fromBooking: true });
    const id = useId();
    const reduceMotion = useReducedMotion();
    const [step, setStep] = useState(0);
    const [unserviced, setUnserviced] = useState(false);
    const [stepError, setStepError] = useState<string | null>(null);
    // The month the start calendar shows, and whether it's open (it drops down under "Choose a date").
    const [month, setMonth] = useState(wizard.firstDay.slice(0, 7));
    const [calendarOpen, setCalendarOpen] = useState(false);
    const [done, setDone] = useState<string | null>(null);
    const [previewNote, setPreviewNote] = useState(false);
    // Set when the visitor moves between steps: the new heading takes focus once it has animated in.
    const moved = useRef(false);
    const lastSuburb = useRef<string | null>(null);
    const restored = useRef(false);
    // The phone price bar steps aside once the summary (and the footer after it) scrolls into view.
    // A callback ref, so the observer follows the element if React swaps it.
    const [summaryNode, setSummaryNode] = useState<HTMLDivElement | null>(null);
    const [summaryInView, setSummaryInView] = useState(false);
    useEffect(() => {
        if (!summaryNode) return;
        // Reached once its top enters the screen, and stays reached while it (or the footer) is above.
        const check = () => setSummaryInView(summaryNode.getBoundingClientRect().top < window.innerHeight);
        check();
        window.addEventListener('scroll', check, { passive: true });
        window.addEventListener('resize', check);

        return () => {
            window.removeEventListener('scroll', check);
            window.removeEventListener('resize', check);
        };
    }, [summaryNode]);

    const { data, setData, post, processing, errors, clearErrors } = useForm<BookingForm>({
        suburb: '',
        service_id: wizard.services[0]?.id ?? null,
        frequency: 'weekly',
        visits_per_week: 1,
        bedrooms: '3',
        bathrooms: '2',
        minutes: null,
        extras: [],
        days: [],
        window_key: '',
        start: 'asap',
        start_date: '',
        name: '',
        email: '',
        phone: '',
        line1: '',
        line2: '',
        postcode: '',
        access_instructions: '',
        parking: '',
        pets: '',
        customer_notes: '',
        accept_terms: false,
        website: '',
    });
    const service = wizard.services.find((option) => option.id === data.service_id);
    const frequency = service?.asksFrequency ? data.frequency : 'once';
    // Cleans a week: more than one only for a weekly clean.
    const visits = visitsPerWeek(data, frequency);
    // Looked up on the page, so hours, rooms and extras change the price at once.
    const quote = quoteFor(service, data, frequency, wizard.extras);
    const suggested = service?.suggested[`${data.bedrooms}|${data.bathrooms}`];
    const fieldErrors = errors as Partial<Record<string, string>>;

    // The draft from this tab's last visit, then choices carried in the link (`?service=…`).
    useEffect(() => {
        let draft: Partial<BookingForm> = {};
        try {
            draft = JSON.parse(window.sessionStorage.getItem(DRAFT_KEY) ?? '{}') as Partial<BookingForm>;
        } catch {
            draft = {};
        }
        const query = new URLSearchParams(window.location.search);
        const linked = wizard.services.find((option) => option.slug === query.get('service'));
        const pick = (value: string | null, options: string[]) => (value && options.includes(value) ? value : undefined);
        const linkedMinutes = Number(query.get('minutes'));
        const linkedChoices = Object.fromEntries(
            Object.entries({
                frequency: pick(
                    query.get('frequency'),
                    wizard.frequencies.map((option) => option.value),
                ),
                minutes: linkedMinutes || undefined,
            }).filter(([, value]) => value !== undefined),
        ) as Partial<BookingForm>;
        // Only what's still on offer comes back from a saved draft.
        const kept: Partial<BookingForm> = Object.fromEntries(DRAFTED.filter((key) => key in draft).map((key) => [key, draft[key]]));
        if (!pick(String(kept.bedrooms ?? ''), wizard.bedrooms)) delete kept.bedrooms;
        if (!pick(String(kept.bathrooms ?? ''), wizard.bathrooms)) delete kept.bathrooms;
        if (
            !pick(
                String(kept.frequency ?? ''),
                wizard.frequencies.map((option) => option.value),
            )
        )
            delete kept.frequency;
        if (!Number.isInteger(kept.visits_per_week) || kept.visits_per_week! < 1 || kept.visits_per_week! > MAX_VISITS_PER_WEEK)
            delete kept.visits_per_week;
        kept.days = Array.isArray(kept.days) ? kept.days.filter((day) => day === 'any' || wizard.days.includes(day)) : [];
        if (!wizard.windows.some((window) => window.key === kept.window_key)) delete kept.window_key;
        // A start day that has gone by (or is past how far ahead we take requests) is asked for again.
        if (kept.start !== 'date' || typeof kept.start_date !== 'string' || kept.start_date < wizard.firstDay || kept.start_date > wizard.lastDay) {
            delete kept.start;
            delete kept.start_date;
        }
        const next: Partial<BookingForm> = {
            ...kept,
            // A linked service starts from its suggested hours, unless the link says how many.
            ...(linked ? { service_id: linked.id, minutes: null } : {}),
            ...linkedChoices,
            accept_terms: false,
            website: '',
        };
        // A service, extra or number of hours that's gone since the draft was saved is dropped.
        if (!wizard.services.some((option) => option.id === next.service_id)) delete next.service_id;
        const chosen = wizard.services.find((option) => option.id === (next.service_id ?? wizard.services[0]?.id));
        if (typeof next.minutes !== 'number' || !chosen?.hours.includes(next.minutes)) next.minutes = null;
        next.extras = (next.extras ?? []).filter((extra) => wizard.extras.some((option) => option.id === extra));
        setData((current) => ({ ...current, ...next }));
        if (next.start_date) setMonth(next.start_date.slice(0, 7));
        lastSuburb.current = typeof next.suburb === 'string' && next.suburb ? next.suburb : null;
        restored.current = true;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!restored.current || done !== null) return;
        const draft = Object.fromEntries(DRAFTED.map((key) => [key, data[key]]));
        try {
            window.sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft));
        } catch {
            // Private browsing: the draft just isn't kept.
        }
    }, [data, done]);

    const update = <K extends keyof BookingForm>(key: K, value: BookingForm[K]) => {
        setData(key, value);
        clearErrors(key);
        setStepError(null);
    };

    const goTo = (target: number) => {
        setStep(target);
        setStepError(null);
        moved.current = true;
    };

    /** A step's (or the thank-you's) heading: focused when it mounts after a move, so screen readers and keyboards follow. */
    const heading = useCallback(
        (element: HTMLHeadingElement | null) => {
            if (!element || !moved.current) return;
            moved.current = false;
            element.focus({ preventScroll: true });
            element.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
        },
        [reduceMotion],
    );

    /** Checks the step before moving on; the server checks everything again. */
    const next = () => {
        if (step === 0) {
            const term = normalise(data.suburb);
            const area = areas.find((option) => normalise(option.suburb) === term) ?? areas.find((option) => option.postcode === term);
            if (!area) {
                setUnserviced(true);
                return;
            }
            setUnserviced(false);
            // A new suburb brings its postcode; the same one keeps whatever was typed.
            setData((current) => ({
                ...current,
                suburb: area.suburb,
                postcode: area.suburb === lastSuburb.current && current.postcode ? current.postcode : area.postcode,
            }));
            lastSuburb.current = area.suburb;
            if (!data.service_id) return setStepError('Choose the clean you’d like.');
        }
        if (step === 2) {
            if (!data.days.length) return setStepError('Choose the days that suit you, or “Any day”.');
            if (!data.days.includes('any') && data.days.length < visits) return setStepError(`Choose at least ${visits} days, or “Any day”.`);
            if (!data.window_key) return setStepError('Choose an arrival time.');
            if (data.start === 'date' && !data.start_date) return setStepError('Choose the day you’d like to start.');
        }
        if (step === 3 && (['name', 'email', 'phone', 'line1', 'postcode'] as const).some((key) => data[key].trim() === '')) {
            return setStepError('Fill in your name, email, phone and address.');
        }
        goTo(step + 1);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        if (step < STEPS.length - 1) return next();
        if (preview) return setPreviewNote(true);
        post('/book', {
            preserveScroll: true,
            onSuccess: (page) => {
                const message = (page.props as { flash?: { success?: string | null } }).flash?.success ?? '';
                setDone(message.match(/MD-[A-Z0-9]+/)?.[0] ?? '');
                try {
                    window.sessionStorage.removeItem(DRAFT_KEY);
                } catch {
                    // Nothing kept, nothing to clear.
                }
                moved.current = true;
            },
            onError: (serverErrors) => {
                const steps = Object.keys(serverErrors)
                    .map((key) => FIELD_STEP[key.split('.')[0]])
                    .filter((value) => value !== undefined);
                if (steps.length) goTo(Math.min(...steps));
                else setStepError('Something went wrong. Please check your details, or call us to book.');
            },
        });
    };

    /** "Any day" stands alone; choosing a day of the week drops it. */
    const toggleDay = (day: PreferredDay) => {
        const chosen = data.days.includes(day);
        update(
            'days',
            day === 'any'
                ? chosen
                    ? []
                    : ['any']
                : chosen
                  ? data.days.filter((value) => value !== day)
                  : [...data.days.filter((value) => value !== 'any'), day],
        );
    };

    if (wizard.services.length === 0) {
        return (
            <div className="border-line bg-paper rounded-[2rem] border p-8">
                <h2 className="font-display text-ink text-3xl">Online booking is taking a break</h2>
                <p className="text-ink-soft mt-3">Request a quote and we’ll get back to you with a time.</p>
                <Link href={askHref} className="text-teal-deep mt-5 inline-flex font-semibold hover:underline">
                    Request a quote
                </Link>
            </div>
        );
    }

    if (done !== null) {
        return (
            <m.div
                initial={{ opacity: 0, y: 12 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, ease: EASE_OUT }}
                role="status"
                className="border-line bg-paper rounded-[2rem] border p-8 sm:p-12"
            >
                <m.span
                    initial={{ scale: 0 }}
                    animate={{ scale: 1 }}
                    transition={SPRING}
                    className="bg-teal-deep flex size-14 items-center justify-center rounded-full text-white"
                >
                    <Sparkle aria-hidden="true" className="size-6" />
                </m.span>
                <h2 ref={heading} tabIndex={-1} className="font-display text-ink mt-6 scroll-mt-28 text-3xl focus:outline-none sm:text-4xl">
                    {content.success.pending_title}
                </h2>
                {done && <p className="text-teal-deep mt-3 font-semibold">Booking {done}</p>}
                <p className="text-ink-soft mt-3 max-w-xl leading-relaxed">{content.success.pending_body}</p>
                <Link href="/" className="text-teal-deep mt-6 inline-flex font-semibold hover:underline">
                    Back to the home page
                </Link>
            </m.div>
        );
    }

    const stepNotes = [content.guide.where_note, content.guide.home_note, content.guide.when_note, content.guide.details_note, ''];
    // Fixed (one wizard per page): the phone bar only renders in the browser, where `useId` can differ from the server-rendered form's.
    const formId = 'booking-wizard-form';

    const fieldProps = (name: keyof BookingForm) => ({
        id: `${id}-${name}`,
        'aria-invalid': fieldErrors[name] ? true : undefined,
        'aria-describedby': fieldErrors[name] ? `${id}-${name}-error` : undefined,
    });

    return (
        <div className="grid gap-8 lg:grid-cols-12 lg:gap-10">
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="border-line bg-paper relative min-w-0 rounded-[2rem] border p-5 sm:p-10 lg:col-span-8"
            >
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                    <ol className="flex flex-wrap gap-x-4 gap-y-2 text-sm" aria-label="Booking steps">
                        {STEPS.map((label, index) => (
                            <li
                                key={label}
                                aria-current={index === step ? 'step' : undefined}
                                className={cn('flex items-center gap-2', index === step ? 'text-ink font-semibold' : 'text-ink-soft')}
                            >
                                <span
                                    className={cn(
                                        'flex size-6 items-center justify-center rounded-full text-xs',
                                        index < step ? 'bg-teal text-white' : index === step ? 'bg-teal-deep text-white' : 'bg-linen',
                                    )}
                                >
                                    {index < step ? <Check aria-hidden="true" className="size-3.5" /> : index + 1}
                                </span>
                                <span className={cn(index !== step && 'sr-only sm:not-sr-only')}>{label}</span>
                            </li>
                        ))}
                    </ol>
                    {contact.phone && (
                        <a
                            href={`tel:${contact.phone.replace(/\s+/g, '')}`}
                            className="text-ink-soft hover:text-teal-deep inline-flex items-center gap-2 text-sm whitespace-nowrap"
                        >
                            <Phone aria-hidden="true" className="text-teal-deep size-4" />
                            {content.guide.help_label && <span>{content.guide.help_label}</span>}
                            <span className="text-ink font-semibold">{contact.phone}</span>
                        </a>
                    )}
                </div>

                <AnimatePresence mode="wait" initial={false}>
                    <m.div
                        key={step}
                        initial={reduceMotion ? { opacity: 0 } : { opacity: 0, x: 24 }}
                        animate={{ opacity: 1, x: 0 }}
                        exit={reduceMotion ? { opacity: 0 } : { opacity: 0, x: -24 }}
                        transition={{ duration: 0.3, ease: EASE_OUT }}
                        className="mt-8 space-y-7"
                    >
                        <h2 ref={heading} tabIndex={-1} className="font-display text-ink scroll-mt-28 text-3xl focus:outline-none">
                            {HEADINGS[step]}
                        </h2>
                        {stepNotes[step] && (
                            <p className="text-ink-soft -mt-4 flex items-start gap-2 text-sm leading-relaxed">
                                <ShieldCheck aria-hidden="true" className="text-teal-deep mt-0.5 size-4 shrink-0" />
                                {stepNotes[step]}
                            </p>
                        )}

                        {step === 0 && (
                            <>
                                <Field id={`${id}-suburb`} label="Your suburb" error={fieldErrors.suburb}>
                                    <input
                                        {...fieldProps('suburb')}
                                        list={`${id}-areas`}
                                        autoComplete="address-level2"
                                        value={data.suburb}
                                        onChange={(event) => {
                                            update('suburb', event.target.value);
                                            setUnserviced(false);
                                        }}
                                        className={inputClass}
                                    />
                                    <datalist id={`${id}-areas`}>
                                        {areas.map((area) => (
                                            <option key={`${area.suburb}-${area.postcode}`} value={area.suburb}>
                                                {area.postcode}
                                            </option>
                                        ))}
                                    </datalist>
                                </Field>
                                {unserviced && (
                                    <div role="alert" className="bg-linen rounded-2xl p-5">
                                        <p className="text-ink font-semibold">{content.unavailable.title}</p>
                                        <p className="text-ink-soft mt-1 text-sm">{content.unavailable.body}</p>
                                        <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm font-semibold">
                                            <Link href={askHref} className="text-teal-deep hover:underline">
                                                Request a quote
                                            </Link>
                                            <Link href="/contact" className="text-teal-deep hover:underline">
                                                Contact us
                                            </Link>
                                        </div>
                                    </div>
                                )}
                                <fieldset>
                                    <legend className={labelClass}>The clean</legend>
                                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                        {wizard.services.map((option) => (
                                            <label key={option.id} className="relative">
                                                <input
                                                    type="radio"
                                                    name={`${id}-service`}
                                                    checked={data.service_id === option.id}
                                                    onChange={() => {
                                                        // Another service has its own minimum: its hours start from the suggestion again.
                                                        setData((current) => ({ ...current, service_id: option.id, minutes: null }));
                                                        clearErrors('service_id', 'minutes');
                                                        setStepError(null);
                                                    }}
                                                    className="peer sr-only"
                                                />
                                                <span
                                                    className={cn(
                                                        'peer-focus-visible:ring-teal flex min-h-16 cursor-pointer items-center rounded-2xl border px-5 py-4 font-semibold transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2',
                                                        data.service_id === option.id
                                                            ? 'border-teal-deep bg-mint/40 text-ink'
                                                            : 'border-line text-ink hover:border-teal/60',
                                                    )}
                                                >
                                                    {option.title}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                    <FieldError message={fieldErrors.service_id} />
                                </fieldset>
                                {service?.asksFrequency && (
                                    <Choices
                                        legend="How often?"
                                        name={`${id}-frequency`}
                                        options={wizard.frequencies}
                                        value={data.frequency}
                                        onChange={(value) => {
                                            // Only a weekly clean happens more than once a week.
                                            setData((current) => ({
                                                ...current,
                                                frequency: value,
                                                visits_per_week: value === 'weekly' ? current.visits_per_week : 1,
                                            }));
                                            clearErrors('frequency', 'visits_per_week');
                                            setStepError(null);
                                        }}
                                    />
                                )}
                                {frequency === 'weekly' && (
                                    <Choices
                                        legend="How many days per week should the clean occur?"
                                        name={`${id}-visits`}
                                        options={Array.from({ length: MAX_VISITS_PER_WEEK }, (_, index) => ({
                                            value: String(index + 1),
                                            label: String(index + 1),
                                        }))}
                                        value={String(visits)}
                                        onChange={(value) => update('visits_per_week', Number(value))}
                                    />
                                )}
                            </>
                        )}

                        {step === 1 && (
                            <>
                                <Choices
                                    legend="Bedrooms"
                                    name={`${id}-bedrooms`}
                                    options={wizard.bedrooms.map((value) => ({ value, label: value }))}
                                    value={data.bedrooms}
                                    onChange={(value) => update('bedrooms', value)}
                                />
                                <Choices
                                    legend="Bathrooms"
                                    name={`${id}-bathrooms`}
                                    options={wizard.bathrooms.map((value) => ({ value, label: value }))}
                                    value={data.bathrooms}
                                    onChange={(value) => update('bathrooms', value)}
                                />
                                {service && (
                                    <Field id={`${id}-minutes`} label="How many hours?" error={fieldErrors.minutes}>
                                        <select
                                            {...fieldProps('minutes')}
                                            aria-describedby={[`${id}-minutes-hint`, fieldErrors.minutes && `${id}-minutes-error`]
                                                .filter(Boolean)
                                                .join(' ')}
                                            value={quote.booked}
                                            onChange={(event) => update('minutes', Number(event.target.value))}
                                            className={cn(inputClass, 'cursor-pointer')}
                                        >
                                            {service.hours.map((minutes) => (
                                                <option key={minutes} value={minutes}>
                                                    {hours(minutes)}
                                                    {minutes === suggested ? ' (suggested)' : ''}
                                                </option>
                                            ))}
                                        </select>
                                        <p id={`${id}-minutes-hint`} className="text-ink-soft mt-2 text-sm">
                                            Charged per cleaner-hour.{' '}
                                            {suggested !== undefined &&
                                                (data.minutes === null || data.minutes === suggested ? (
                                                    `We suggest ${hours(suggested)} for a home like yours.`
                                                ) : (
                                                    <button
                                                        type="button"
                                                        onClick={() => update('minutes', null)}
                                                        className="text-teal-deep cursor-pointer font-semibold hover:underline"
                                                    >
                                                        Use our suggestion ({hours(suggested)})
                                                    </button>
                                                ))}
                                        </p>
                                    </Field>
                                )}
                                {wizard.extras.length > 0 && (
                                    <fieldset>
                                        <legend className={labelClass}>
                                            Extras <span className="text-ink-soft font-normal">(optional)</span>
                                        </legend>
                                        <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                            {wizard.extras.map((extra) => {
                                                const checked = data.extras.includes(extra.id);

                                                return (
                                                    <label
                                                        key={extra.id}
                                                        className={cn(
                                                            'has-[:focus-visible]:ring-teal flex cursor-pointer items-start gap-3 rounded-2xl border p-4 text-sm transition-colors has-[:focus-visible]:ring-2',
                                                            checked ? 'border-teal-deep bg-mint/30' : 'border-line hover:border-teal/60',
                                                        )}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={checked}
                                                            onChange={() =>
                                                                update(
                                                                    'extras',
                                                                    checked
                                                                        ? data.extras.filter((value) => value !== extra.id)
                                                                        : [...data.extras, extra.id],
                                                                )
                                                            }
                                                            className="accent-teal-deep mt-0.5 size-4"
                                                        />
                                                        <span className="flex-1">
                                                            <span className="text-ink block font-semibold">{extra.name}</span>
                                                            {extra.description && <span className="text-ink-soft block">{extra.description}</span>}
                                                        </span>
                                                        {extra.minutes > 0 && <span className="text-ink-soft">+{duration(extra.minutes)}</span>}
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    </fieldset>
                                )}
                            </>
                        )}

                        {step === 2 && (
                            <>
                                <fieldset>
                                    <legend className={labelClass}>Which days suit you best?</legend>
                                    <p className="text-ink-soft mt-1 text-sm">
                                        {visits > 1 ? `Choose at least ${visits}, or “Any day”.` : 'Choose as many as you like.'}
                                    </p>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {(['any', ...wizard.days] as PreferredDay[]).map((day) => (
                                            <label key={day} className="relative">
                                                <input
                                                    type="checkbox"
                                                    checked={data.days.includes(day)}
                                                    onChange={() => toggleDay(day)}
                                                    className="peer sr-only"
                                                />
                                                <span className={pill(data.days.includes(day))}>
                                                    {day === 'any' ? 'Any day' : WEEKDAY_NAMES[day - 1]}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                    <FieldError
                                        message={fieldErrors.days ?? Object.entries(fieldErrors).find(([key]) => key.startsWith('days.'))?.[1]}
                                    />
                                </fieldset>

                                <fieldset>
                                    <legend className={labelClass}>Arrival time</legend>
                                    <div className="mt-3 grid gap-2 sm:grid-cols-3">
                                        {wizard.windows.map((window) => (
                                            <label key={window.key} className="relative">
                                                <input
                                                    type="radio"
                                                    name={`${id}-window`}
                                                    checked={data.window_key === window.key}
                                                    onChange={() => update('window_key', window.key)}
                                                    className="peer sr-only"
                                                />
                                                <span className={card(data.window_key === window.key)}>{window.label}</span>
                                            </label>
                                        ))}
                                    </div>
                                    <FieldError message={fieldErrors.window_key} />
                                </fieldset>

                                <fieldset>
                                    <legend className={labelClass}>When would you like your clean to start?</legend>
                                    <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                        {(
                                            [
                                                ['asap', 'As soon as possible'],
                                                ['date', 'Choose a date'],
                                            ] as const
                                        ).map(([value, label]) => (
                                            <label key={value} className="relative">
                                                <input
                                                    type="radio"
                                                    name={`${id}-start`}
                                                    checked={data.start === value}
                                                    onChange={() => {
                                                        update('start', value);
                                                        clearErrors('start_date');
                                                        setCalendarOpen(value === 'date' && !data.start_date);
                                                    }}
                                                    className="peer sr-only"
                                                />
                                                <span className={card(data.start === value)}>{label}</span>
                                            </label>
                                        ))}
                                    </div>
                                    {data.start === 'date' && (
                                        <div className="mt-3">
                                            <button
                                                type="button"
                                                aria-expanded={calendarOpen}
                                                aria-controls={`${id}-calendar`}
                                                onClick={() => setCalendarOpen((open) => !open)}
                                                className={cn(inputClass, 'flex cursor-pointer items-center justify-between text-left')}
                                            >
                                                <span className={data.start_date ? 'text-ink' : 'text-ink-soft'}>
                                                    {data.start_date ? longDay(data.start_date) : 'Choose a day'}
                                                </span>
                                                <ChevronDown
                                                    aria-hidden="true"
                                                    className={cn('text-ink-soft size-4 transition-transform', calendarOpen && 'rotate-180')}
                                                />
                                            </button>
                                            {calendarOpen && (
                                                <div id={`${id}-calendar`} className="border-line bg-paper mt-2 rounded-2xl border p-4 sm:max-w-md">
                                                    <p id={`${id}-start-days`} className="sr-only">
                                                        The day you’d like to start. You can use the arrow keys to move between days.
                                                    </p>
                                                    <CalendarPicker
                                                        open
                                                        month={month}
                                                        onMonthChange={setMonth}
                                                        days={null}
                                                        first={wizard.firstDay}
                                                        last={wizard.lastDay}
                                                        value={data.start_date}
                                                        onChange={(date) => {
                                                            update('start_date', date);
                                                            setCalendarOpen(false);
                                                        }}
                                                        loading={false}
                                                        labelledBy={`${id}-start-days`}
                                                    />
                                                </div>
                                            )}
                                            <FieldError message={fieldErrors.start_date} />
                                        </div>
                                    )}
                                    <p className="text-ink-soft mt-3 text-sm">
                                        We’ll call you to agree the exact day and your cleaner before anything is booked.
                                    </p>
                                </fieldset>
                            </>
                        )}

                        {step === 3 && (
                            <div className="grid gap-6 sm:grid-cols-2">
                                <Field id={`${id}-name`} label="Your name" error={fieldErrors.name}>
                                    <input
                                        {...fieldProps('name')}
                                        autoComplete="name"
                                        value={data.name}
                                        onChange={(event) => update('name', event.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <Field id={`${id}-email`} label="Email" error={fieldErrors.email}>
                                    <input
                                        {...fieldProps('email')}
                                        type="email"
                                        autoComplete="email"
                                        value={data.email}
                                        onChange={(event) => update('email', event.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <Field id={`${id}-phone`} label="Phone" error={fieldErrors.phone}>
                                    <input
                                        {...fieldProps('phone')}
                                        type="tel"
                                        autoComplete="tel"
                                        value={data.phone}
                                        onChange={(event) => update('phone', event.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <div className="hidden sm:block" />
                                <Field id={`${id}-line1`} label="Street address" error={fieldErrors.line1}>
                                    <input
                                        {...fieldProps('line1')}
                                        autoComplete="address-line1"
                                        value={data.line1}
                                        onChange={(event) => update('line1', event.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <Field id={`${id}-line2`} label="Unit or building" optional error={fieldErrors.line2}>
                                    <input
                                        {...fieldProps('line2')}
                                        autoComplete="address-line2"
                                        value={data.line2}
                                        onChange={(event) => update('line2', event.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <div>
                                    <p className={labelClass}>Suburb</p>
                                    <p className="text-ink mt-2 flex h-12 items-center">
                                        {data.suburb}
                                        <button
                                            type="button"
                                            onClick={() => goTo(0)}
                                            className="text-teal-deep ml-3 cursor-pointer text-sm font-semibold hover:underline"
                                        >
                                            Change<span className="sr-only"> suburb</span>
                                        </button>
                                    </p>
                                </div>
                                <Field id={`${id}-postcode`} label="Postcode" error={fieldErrors.postcode}>
                                    <input
                                        {...fieldProps('postcode')}
                                        inputMode="numeric"
                                        autoComplete="postal-code"
                                        maxLength={4}
                                        value={data.postcode}
                                        onChange={(event) => update('postcode', event.target.value.replace(/\D/g, ''))}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <div className="sm:col-span-2">
                                    <Field id={`${id}-access_instructions`} label="Getting in" optional error={fieldErrors.access_instructions}>
                                        <textarea
                                            {...fieldProps('access_instructions')}
                                            rows={2}
                                            maxLength={500}
                                            placeholder="Key safe, alarm, gate code… Only our team sees this."
                                            value={data.access_instructions}
                                            onChange={(event) => update('access_instructions', event.target.value)}
                                            className={textareaClass}
                                        />
                                    </Field>
                                </div>
                                <Field id={`${id}-parking`} label="Parking" optional error={fieldErrors.parking}>
                                    <input
                                        {...fieldProps('parking')}
                                        maxLength={200}
                                        value={data.parking}
                                        onChange={(event) => update('parking', event.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field id={`${id}-pets`} label="Pets" optional error={fieldErrors.pets}>
                                    <input
                                        {...fieldProps('pets')}
                                        maxLength={200}
                                        value={data.pets}
                                        onChange={(event) => update('pets', event.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <div className="sm:col-span-2">
                                    <Field
                                        id={`${id}-customer_notes`}
                                        label="Anything else we should know?"
                                        optional
                                        error={fieldErrors.customer_notes}
                                    >
                                        <textarea
                                            {...fieldProps('customer_notes')}
                                            rows={3}
                                            maxLength={2000}
                                            value={data.customer_notes}
                                            onChange={(event) => update('customer_notes', event.target.value)}
                                            className={textareaClass}
                                        />
                                    </Field>
                                </div>
                            </div>
                        )}

                        {step === 4 && (
                            <>
                                <dl className="divide-line border-line divide-y rounded-2xl border text-sm">
                                    {[
                                        ['Name', data.name],
                                        ['Email', data.email],
                                        ['Phone', data.phone],
                                        ['Address', [data.line2, data.line1, `${data.suburb} ${data.postcode}`].filter(Boolean).join(', ')],
                                    ].map(([label, value]) => (
                                        <div key={label} className="flex justify-between gap-4 px-4 py-3">
                                            <dt className="text-ink-soft">{label}</dt>
                                            <dd className="text-ink min-w-0 text-right break-words">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                                <p className="text-ink-soft text-sm leading-relaxed">{content.review.note}</p>
                                <div className="bg-linen rounded-2xl p-5">
                                    <p className="text-ink text-sm font-semibold">Booking terms</p>
                                    <p className="text-ink-soft mt-2 text-sm leading-relaxed whitespace-pre-line">{wizard.terms}</p>
                                    <label className="mt-4 flex items-start gap-3 text-sm">
                                        <input
                                            type="checkbox"
                                            {...fieldProps('accept_terms')}
                                            checked={data.accept_terms}
                                            onChange={(event) => update('accept_terms', event.target.checked)}
                                            className="accent-teal-deep mt-0.5 size-4"
                                        />
                                        <span className="text-ink">
                                            I accept the booking terms and the{' '}
                                            <Link href="/privacy-policy" className="text-teal-deep font-medium underline underline-offset-2">
                                                privacy policy
                                            </Link>
                                            .
                                        </span>
                                    </label>
                                    <FieldError id={`${id}-accept_terms-error`} message={fieldErrors.accept_terms} />
                                </div>
                                {fieldErrors.form && (
                                    <p role="alert" className="rounded-2xl bg-red-50 p-4 text-sm text-red-800">
                                        {fieldErrors.form}
                                        {contact.phone && ` ${contact.phone}`}
                                    </p>
                                )}
                            </>
                        )}
                    </m.div>
                </AnimatePresence>

                {/* Honeypot for bots; hidden from people and assistive technology. */}
                <div aria-hidden="true" className="absolute -left-[9999px] h-px w-px overflow-hidden">
                    <label>
                        Website
                        <input tabIndex={-1} autoComplete="off" value={data.website} onChange={(event) => setData('website', event.target.value)} />
                    </label>
                </div>

                {stepError && (
                    <p role="alert" className="mt-6 text-sm text-red-700">
                        {stepError}
                    </p>
                )}
                {previewNote && (
                    <p role="status" className="bg-mint text-ink mt-6 rounded-xl px-4 py-3 text-sm">
                        This is a preview: bookings are only made from the live page.
                    </p>
                )}

                <div className="mt-8 flex flex-wrap items-center justify-between gap-3">
                    {step > 0 ? (
                        <button
                            type="button"
                            onClick={() => goTo(step - 1)}
                            className="text-ink hover:text-teal-deep inline-flex h-12 cursor-pointer items-center gap-2 font-semibold"
                        >
                            <ArrowLeft aria-hidden="true" className="size-4" />
                            Back
                        </button>
                    ) : (
                        <span />
                    )}
                    <button
                        type="submit"
                        disabled={processing}
                        className="btn-shine bg-teal-deep hover:bg-teal-night focus-visible:outline-teal inline-flex h-12 cursor-pointer items-center gap-2 rounded-full px-7 font-semibold text-white transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-70"
                    >
                        {processing && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
                        {step < STEPS.length - 1 ? 'Continue' : 'Request booking'}
                        {step < STEPS.length - 1 && <ArrowRight aria-hidden="true" className="size-4" />}
                    </button>
                </div>
            </form>

            <div className="lg:col-span-4">
                <div ref={setSummaryNode} className="space-y-5 lg:sticky lg:top-28">
                    <BookingSummary form={{ ...data, frequency, visits_per_week: visits }} wizard={wizard} quote={quote} />
                    {content.trust.visible && content.trust.items.length > 0 && (
                        <aside className="border-line bg-paper rounded-[2rem] border p-6 sm:p-7">
                            <h2 className="font-display text-ink text-xl leading-tight">{content.trust.title}</h2>
                            <ul role="list" className="mt-4 space-y-3 text-sm">
                                {content.trust.items.map((item) => (
                                    <li key={item} className="text-ink flex items-start gap-3">
                                        <span className="bg-mint text-teal-deep mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full">
                                            <Check aria-hidden="true" className="size-3" strokeWidth={3} />
                                        </span>
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        </aside>
                    )}
                </div>
            </div>

            {/* Phones: the price and the next step stay in reach while the form scrolls (the summary sits below it). */}
            {!summaryInView && (
                <div className="border-line bg-paper/95 fixed inset-x-0 bottom-0 z-40 border-t px-4 py-3 shadow-[0_-12px_30px_-20px_rgba(15,59,53,0.45)] backdrop-blur lg:hidden">
                    <div className="mx-auto flex max-w-xl items-center justify-between gap-4">
                        <div className="min-w-0" aria-hidden="true">
                            {quote.price !== null ? (
                                <p className="font-display text-ink text-2xl leading-none tabular-nums">{money(quote.price)}</p>
                            ) : (
                                <p className="text-ink text-sm font-semibold">Your clean</p>
                            )}
                            <p className="text-ink-soft mt-1 truncate text-xs">
                                {[
                                    quote.booked ? duration(quote.booked) : null,
                                    visits > 1 ? `${visits} cleans a week` : null,
                                    `Step ${step + 1} of ${STEPS.length}`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <button
                            type="submit"
                            form={formId}
                            disabled={processing}
                            className="bg-teal-deep hover:bg-teal-night focus-visible:outline-teal inline-flex h-11 shrink-0 cursor-pointer items-center gap-2 rounded-full px-5 text-sm font-semibold text-white transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-70"
                        >
                            {processing && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
                            {step < STEPS.length - 1 ? 'Continue' : 'Request booking'}
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
