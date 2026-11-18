import { cn } from '@/lib/utils';
import { type HomeContent } from '@/types/content';
import { type Service } from '@/types/site';
import { useForm, usePage } from '@inertiajs/react';
import { Check, CircleHelp, LoaderCircle, ShieldCheck, type LucideIcon } from 'lucide-react';
import { AnimatePresence, m } from 'motion/react';
import { useEffect, useRef, useState, type FormEventHandler, type ReactNode } from 'react';
import { FieldError, inputClass, labelClass } from '../form-fields';
import { EASE_OUT, fadeUp, inView, SPRING, stagger } from '../motion';
import { onQuotePrefill, onQuoteServiceSelected, onQuoteSuburbFocus, quoteServiceFromUrl, type QuoteServiceChoice } from '../quote-events';
import { SERVICE_ICONS } from '../service-icons';
import { Eyebrow, SectionTitle, Sparkle } from '../ui';

type QuoteForm = {
    service: QuoteServiceChoice | '';
    frequency: string;
    suburb: string;
    bedrooms: string;
    bathrooms: string;
    preferred_date: string;
    priorities: string;
    name: string;
    email: string;
    phone: string;
    website: string;
};

type ServiceOption = { value: QuoteServiceChoice; label: string; icon: LucideIcon };

function serviceOptions(services: Service[]): ServiceOption[] {
    return [
        ...services.map((service) => ({ value: service.slug, label: service.shortTitle, icon: SERVICE_ICONS[service.icon] })),
        { value: 'unsure', label: 'Not sure yet', icon: CircleHelp },
    ];
}

/** The owner's choices in Forms settings (shared with the pages that show the form). */
interface QuoteFormOptions {
    askDate: boolean;
    askPriorities: boolean;
    phoneRequired: boolean;
    leadDays: number;
    /** The first date that can be picked (YYYY-MM-DD, the business's today plus the notice period). */
    minDate: string;
}

const DEFAULT_OPTIONS: QuoteFormOptions = { askDate: true, askPriorities: true, phoneRequired: false, leadDays: 0, minDate: '' };

function Field({ id, label, optional, error, children }: { id: string; label: string; optional?: boolean; error?: string; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className={labelClass}>
                {label} {optional && <span className="text-ink-soft font-normal">(optional)</span>}
            </label>
            {children}
            <FieldError message={error} />
        </div>
    );
}

function Segmented({
    name,
    options,
    value,
    onChange,
}: {
    name: string;
    options: [string, string][];
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="mt-2 flex flex-wrap gap-2">
            {options.map(([optionValue, label]) => (
                <label
                    key={optionValue}
                    className={cn(
                        'border-line relative flex h-11 min-w-11 cursor-pointer items-center justify-center rounded-xl border px-4 text-sm font-semibold transition-colors',
                        'has-[:focus-visible]:outline-teal has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2',
                        value === optionValue ? 'text-white' : 'text-ink hover:border-teal/60',
                    )}
                >
                    {value === optionValue && (
                        <m.span layoutId={`segment-${name}`} transition={SPRING} className="bg-teal-deep absolute -inset-px rounded-xl" />
                    )}
                    <input
                        type="radio"
                        name={name}
                        value={optionValue}
                        checked={value === optionValue}
                        onChange={() => onChange(optionValue)}
                        className="sr-only"
                    />
                    <span className="relative">{label}</span>
                </label>
            ))}
        </div>
    );
}

/** The quote form section (`#quote`), unless the owner has hidden it: quote buttons then lead to online booking or Contact. */
export function QuoteSection(props: { services: Service[]; content: HomeContent['quote']; defaultService?: string }) {
    if (!props.content.visible) return null;

    return <QuoteForm {...props} />;
}

function QuoteForm({ services, content, defaultService }: { services: Service[]; content: HomeContent['quote']; defaultService?: string }) {
    const options = serviceOptions(services);
    const form = usePage<{ quoteForm?: QuoteFormOptions }>().props.quoteForm ?? DEFAULT_OPTIONS;
    const { data, setData, post, processing, errors, reset, transform } = useForm<QuoteForm>({
        service: defaultService ?? '',
        frequency: '',
        suburb: '',
        bedrooms: '',
        bathrooms: '',
        preferred_date: '',
        priorities: '',
        name: '',
        email: '',
        phone: '',
        website: '',
    });
    const [sent, setSent] = useState(false);
    const suburbInput = useRef<HTMLInputElement>(null);
    const formError = (errors as Record<string, string | undefined>).form;

    // A link from another page may carry a choice in the URL (`/?service=unsure#quote`).
    useEffect(() => {
        const service = quoteServiceFromUrl();
        if (service !== null && serviceOptions(services).some((option) => option.value === service)) {
            setData('service', service);
        }
        // Only on arrival: later changes are the visitor's own.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(
        () =>
            onQuoteServiceSelected((service) => {
                setSent(false);
                setData('service', service);
            }),
        [setData],
    );

    useEffect(
        () =>
            onQuotePrefill((prefill) => {
                setSent(false);
                setData((current) => ({ ...current, ...prefill }));
            }),
        [setData],
    );

    // Wait for the smooth scroll to settle before moving focus.
    useEffect(
        () =>
            onQuoteSuburbFocus((suburb) => {
                if (suburb) {
                    setSent(false);
                    setData('suburb', suburb);
                }
                window.setTimeout(() => suburbInput.current?.focus({ preventScroll: true }), 500);
            }),
        [setData],
    );

    const asksFrequency = services.find((service) => service.slug === data.service)?.asksFrequency ?? false;

    transform((form) => ({ ...form, frequency: asksFrequency ? form.frequency : '' }));

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('quote.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setSent(true);
            },
        });
    };

    return (
        <section id="quote" className="px-3 py-3 sm:px-4 sm:py-4">
            <div className="bg-mint rounded-[2.5rem] px-5 py-20 sm:px-8 lg:py-28">
                <div className="mx-auto grid max-w-7xl gap-12 lg:grid-cols-12 lg:gap-16">
                    <m.div {...inView} variants={stagger(0.1)} className="self-start lg:sticky lg:top-28 lg:col-span-5">
                        <m.div variants={fadeUp}>
                            <Eyebrow>{content.eyebrow}</Eyebrow>
                            <SectionTitle>{content.title}</SectionTitle>
                            <p className="text-ink-soft mt-6 text-lg leading-relaxed">{content.intro}</p>
                        </m.div>

                        <ol className="mt-10 space-y-5">
                            {content.next_steps.map((step, index) => (
                                <m.li key={index} variants={fadeUp} className="flex items-start gap-4">
                                    <span className="bg-paper font-display text-teal-deep flex size-8 shrink-0 items-center justify-center rounded-full">
                                        {index + 1}
                                    </span>
                                    <span className="text-ink pt-1">{step}</span>
                                </m.li>
                            ))}
                        </ol>

                        <m.p variants={fadeUp} className="text-ink-soft mt-10 flex items-start gap-3 text-sm">
                            <ShieldCheck className="text-teal-deep size-4 shrink-0" />
                            {content.privacy_note}
                        </m.p>
                    </m.div>

                    <m.div
                        {...inView}
                        variants={{
                            hidden: { opacity: 0, y: 40 },
                            visible: { opacity: 1, y: 0, transition: { duration: 0.9, ease: EASE_OUT, delay: 0.15 } },
                        }}
                        className="lg:col-span-7"
                    >
                        <m.div className="bg-paper overflow-hidden rounded-[1.75rem] p-6 shadow-[0_24px_60px_-35px_rgba(15,59,53,0.45)] sm:p-10">
                            <AnimatePresence mode="wait" initial={false}>
                                {sent ? (
                                    <m.div
                                        key="sent"
                                        role="status"
                                        initial={{ opacity: 0, y: 16 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: -16 }}
                                        transition={{ duration: 0.45, ease: EASE_OUT }}
                                        className="flex flex-col items-start py-6"
                                    >
                                        <m.span
                                            initial={{ scale: 0, rotate: -120 }}
                                            animate={{ scale: 1, rotate: 0 }}
                                            transition={{ type: 'spring', stiffness: 220, damping: 14, delay: 0.15 }}
                                            className="bg-teal-deep flex size-14 items-center justify-center rounded-full text-white"
                                        >
                                            <Sparkle className="size-6" />
                                        </m.span>
                                        <h3 className="font-display mt-6 text-3xl">{content.success_title}</h3>
                                        <p className="text-ink-soft mt-3 max-w-md leading-relaxed">{content.success_body}</p>
                                        <button
                                            type="button"
                                            onClick={() => setSent(false)}
                                            className="text-teal-deep mt-8 cursor-pointer text-sm font-semibold underline underline-offset-4"
                                        >
                                            Send another request
                                        </button>
                                    </m.div>
                                ) : (
                                    <m.form
                                        key="form"
                                        initial={{ opacity: 0, y: 16 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: -16 }}
                                        transition={{ duration: 0.45, ease: EASE_OUT }}
                                        onSubmit={submit}
                                        noValidate
                                        className="relative space-y-8"
                                    >
                                        {formError && (
                                            <p role="alert" className="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">
                                                {formError}
                                            </p>
                                        )}

                                        <fieldset>
                                            <legend className={labelClass}>Which service are you interested in?</legend>
                                            <div className="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                                                {options.map((option) => {
                                                    const selected = data.service === option.value;

                                                    return (
                                                        <label
                                                            key={option.value}
                                                            className={cn(
                                                                'border-line relative flex cursor-pointer flex-col gap-3 rounded-2xl border p-4 transition-colors',
                                                                'has-[:focus-visible]:outline-teal has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2',
                                                                !selected && 'hover:border-teal/60',
                                                            )}
                                                        >
                                                            {selected && (
                                                                <m.span
                                                                    layoutId="service-highlight"
                                                                    transition={SPRING}
                                                                    className="border-teal-deep bg-mint/70 absolute -inset-px rounded-2xl border"
                                                                />
                                                            )}
                                                            <input
                                                                type="radio"
                                                                name="service"
                                                                value={option.value}
                                                                checked={selected}
                                                                onChange={() => setData('service', option.value)}
                                                                className="sr-only"
                                                            />
                                                            <option.icon className="text-teal-deep relative size-5" strokeWidth={1.75} />
                                                            <span className="text-ink relative text-sm font-semibold">{option.label}</span>
                                                            <AnimatePresence>
                                                                {selected && (
                                                                    <m.span
                                                                        initial={{ scale: 0 }}
                                                                        animate={{ scale: 1 }}
                                                                        exit={{ scale: 0 }}
                                                                        transition={{ type: 'spring', stiffness: 500, damping: 22 }}
                                                                        className="bg-teal-deep absolute top-3 right-3 flex size-5 items-center justify-center rounded-full text-white"
                                                                    >
                                                                        <Check className="size-3" strokeWidth={3} />
                                                                    </m.span>
                                                                )}
                                                            </AnimatePresence>
                                                        </label>
                                                    );
                                                })}
                                            </div>
                                            <FieldError message={errors.service} />
                                        </fieldset>

                                        <AnimatePresence initial={false}>
                                            {asksFrequency && (
                                                <m.fieldset
                                                    key="frequency"
                                                    initial={{ height: 0, opacity: 0, marginBottom: 0 }}
                                                    animate={{ height: 'auto', opacity: 1, marginBottom: 32 }}
                                                    exit={{ height: 0, opacity: 0, marginBottom: 0 }}
                                                    transition={{ duration: 0.4, ease: EASE_OUT }}
                                                    className="-mx-1 -mt-1 overflow-hidden px-1 pt-1"
                                                >
                                                    <legend className={labelClass}>How often?</legend>
                                                    <Segmented
                                                        name="frequency"
                                                        options={[
                                                            ['weekly', 'Weekly'],
                                                            ['fortnightly', 'Fortnightly'],
                                                        ]}
                                                        value={data.frequency}
                                                        onChange={(value) => setData('frequency', value)}
                                                    />
                                                </m.fieldset>
                                            )}
                                        </AnimatePresence>

                                        <div className={cn('grid gap-6', form.askDate && 'sm:grid-cols-2')}>
                                            <Field id="quote-suburb" label="Suburb" error={errors.suburb}>
                                                <input
                                                    id="quote-suburb"
                                                    ref={suburbInput}
                                                    value={data.suburb}
                                                    onChange={(event) => setData('suburb', event.target.value)}
                                                    autoComplete="address-level2"
                                                    placeholder="e.g. Norwood"
                                                    required
                                                    className={inputClass}
                                                />
                                            </Field>
                                            {form.askDate && (
                                                <Field
                                                    id="quote-date"
                                                    label={asksFrequency ? 'Preferred start date' : 'Preferred date'}
                                                    optional
                                                    error={errors.preferred_date}
                                                >
                                                    <input
                                                        id="quote-date"
                                                        type="date"
                                                        min={form.minDate || undefined}
                                                        value={data.preferred_date}
                                                        onChange={(event) => setData('preferred_date', event.target.value)}
                                                        className={inputClass}
                                                    />
                                                </Field>
                                            )}
                                        </div>

                                        <div className="grid gap-6 sm:grid-cols-2">
                                            <fieldset>
                                                <legend className={labelClass}>Bedrooms</legend>
                                                <Segmented
                                                    name="bedrooms"
                                                    options={['1', '2', '3', '4', '5+'].map((value) => [value, value])}
                                                    value={data.bedrooms}
                                                    onChange={(value) => setData('bedrooms', value)}
                                                />
                                            </fieldset>
                                            <fieldset>
                                                <legend className={labelClass}>Bathrooms</legend>
                                                <Segmented
                                                    name="bathrooms"
                                                    options={['1', '2', '3', '4+'].map((value) => [value, value])}
                                                    value={data.bathrooms}
                                                    onChange={(value) => setData('bathrooms', value)}
                                                />
                                            </fieldset>
                                        </div>

                                        {form.askPriorities && (
                                            <Field id="quote-priorities" label="What matters most?" optional error={errors.priorities}>
                                                <textarea
                                                    id="quote-priorities"
                                                    rows={4}
                                                    value={data.priorities}
                                                    onChange={(event) => setData('priorities', event.target.value)}
                                                    placeholder="Rooms or tasks that need the most attention, pets, access details, or your agent’s checklist requirements."
                                                    className={cn(inputClass, 'h-auto py-3 leading-relaxed')}
                                                />
                                            </Field>
                                        )}

                                        <div className="grid gap-6 sm:grid-cols-2">
                                            <Field id="quote-name" label="Your name" error={errors.name}>
                                                <input
                                                    id="quote-name"
                                                    value={data.name}
                                                    onChange={(event) => setData('name', event.target.value)}
                                                    autoComplete="name"
                                                    required
                                                    className={inputClass}
                                                />
                                            </Field>
                                            <Field id="quote-phone" label="Phone" optional={!form.phoneRequired} error={errors.phone}>
                                                <input
                                                    id="quote-phone"
                                                    type="tel"
                                                    value={data.phone}
                                                    onChange={(event) => setData('phone', event.target.value)}
                                                    autoComplete="tel"
                                                    required={form.phoneRequired}
                                                    className={inputClass}
                                                />
                                            </Field>
                                        </div>

                                        <Field id="quote-email" label="Email" error={errors.email}>
                                            <input
                                                id="quote-email"
                                                type="email"
                                                value={data.email}
                                                onChange={(event) => setData('email', event.target.value)}
                                                autoComplete="email"
                                                required
                                                className={inputClass}
                                            />
                                        </Field>

                                        {/* Honeypot for bots; hidden from people and assistive technology. */}
                                        <div aria-hidden="true" className="absolute -left-[9999px] h-px w-px overflow-hidden">
                                            <label>
                                                Website
                                                <input
                                                    tabIndex={-1}
                                                    autoComplete="off"
                                                    value={data.website}
                                                    onChange={(event) => setData('website', event.target.value)}
                                                />
                                            </label>
                                        </div>

                                        <div className="border-line flex flex-col gap-4 border-t pt-6 sm:flex-row sm:items-center sm:justify-between">
                                            <p className="text-ink-soft text-sm">We’ll reply with a quote tailored to your home.</p>
                                            <button
                                                type="submit"
                                                disabled={processing}
                                                className="bg-teal-deep hover:bg-teal-night focus-visible:outline-teal inline-flex h-12 cursor-pointer items-center justify-center gap-2 rounded-full px-7 font-semibold text-white transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-wait disabled:opacity-70"
                                            >
                                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                                Get My Tailored Quote
                                            </button>
                                        </div>
                                    </m.form>
                                )}
                            </AnimatePresence>
                        </m.div>
                    </m.div>
                </div>
            </div>
        </section>
    );
}
