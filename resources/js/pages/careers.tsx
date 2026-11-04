import { FieldError, inputClass, labelClass, textareaClass } from '@/components/site/form-fields';
import { EASE_OUT, fadeUp, inView, ParallaxMedia, Reveal, riseStep, RiseWords, SPRING, stagger } from '@/components/site/motion';
import { usePagePreview } from '@/components/site/preview';
import { SiteImage } from '@/components/site/site-image';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { cn } from '@/lib/utils';
import { imageFor, type CareersContent, type ContentImages, type PageSeo } from '@/types/content';
import { type Contact, type Service } from '@/types/site';
import { Head, Link, useForm } from '@inertiajs/react';
import { Check, CircleCheck, FileText, LoaderCircle, Upload, X } from 'lucide-react';
import { m } from 'motion/react';
import { useCallback, useId, useState, type FormEventHandler, type ReactNode } from 'react';

interface CareersProps {
    content: CareersContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    preview?: boolean;
}

/** Mirrors `App\Models\JobApplication::DAYS` and `::SLOTS`. */
const DAYS = [
    { key: 'mon', label: 'Monday', short: 'Mon' },
    { key: 'tue', label: 'Tuesday', short: 'Tue' },
    { key: 'wed', label: 'Wednesday', short: 'Wed' },
    { key: 'thu', label: 'Thursday', short: 'Thu' },
    { key: 'fri', label: 'Friday', short: 'Fri' },
    { key: 'sat', label: 'Saturday', short: 'Sat' },
    { key: 'sun', label: 'Sunday', short: 'Sun' },
] as const;
const SLOTS = [
    { key: 'am', label: 'Morning' },
    { key: 'pm', label: 'Afternoon' },
] as const;

type Day = (typeof DAYS)[number]['key'];
type Slot = (typeof SLOTS)[number]['key'];
type YesNo = '' | '1' | '0';

/** Mirrors `App\Models\JobApplication::POLICE_CHECK`. */
const POLICE_CHECK = [
    { value: 'yes', label: 'Yes, a current one' },
    { value: 'willing', label: 'No, but happy to get one' },
    { value: 'no', label: 'No' },
];
const YES_NO = [
    { value: '1', label: 'Yes' },
    { value: '0', label: 'No' },
];

const STEPS = ['Your details', 'When you can work', 'Experience', 'Your CV'];

/** Mirrors the `cv` rule in `StoreJobApplicationRequest`. */
const CV_MAX_BYTES = 5 * 1024 * 1024;

/** Fields in page order, for moving focus to the first problem. */
const FIELDS = [
    'name',
    'email',
    'phone',
    'suburb',
    'availability',
    'experience',
    'right_to_work',
    'has_licence',
    'has_car',
    'police_check',
    'cv',
] as const;

function Step({ index, active, onFocus, children }: { index: number; active: boolean; onFocus: () => void; children: ReactNode }) {
    return (
        <fieldset onFocusCapture={onFocus} className="border-line border-t pt-8 first:border-t-0 first:pt-0">
            <legend className="float-left mb-6 flex w-full items-center gap-3">
                <span
                    aria-hidden="true"
                    className={cn(
                        'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold transition-colors',
                        active ? 'bg-teal-deep text-white' : 'bg-mint text-teal-deep',
                    )}
                >
                    {index + 1}
                </span>
                <span className="font-display text-ink text-2xl">
                    <span className="sr-only">
                        Step {index + 1} of {STEPS.length}:{' '}
                    </span>
                    {STEPS[index]}
                </span>
            </legend>
            <div className="clear-both space-y-6">{children}</div>
        </fieldset>
    );
}

/** A yes/no (or few-option) question as pill-shaped radios. */
function Choice({
    id,
    legend,
    value,
    options,
    error,
    onChange,
}: {
    id: string;
    legend: string;
    value: string;
    options: { value: string; label: string }[];
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <fieldset aria-describedby={error ? `${id}-error` : undefined}>
            <legend className={labelClass}>{legend}</legend>
            <div className="mt-3 flex flex-wrap gap-2.5">
                {options.map((option, index) => (
                    <label
                        key={option.value}
                        className={cn(
                            'border-line bg-linen/60 text-ink inline-flex h-11 cursor-pointer items-center gap-2 rounded-full border px-5 text-sm font-medium transition-colors',
                            'hover:border-teal-deep has-checked:border-teal-deep has-checked:bg-teal-deep has-checked:text-white',
                            'has-focus-visible:outline-teal has-focus-visible:outline-2 has-focus-visible:outline-offset-2',
                        )}
                    >
                        <input
                            type="radio"
                            id={index === 0 ? id : undefined}
                            name={id}
                            value={option.value}
                            checked={value === option.value}
                            onChange={() => onChange(option.value)}
                            aria-invalid={error ? true : undefined}
                            className="sr-only"
                        />
                        {value === option.value && <Check aria-hidden="true" className="size-4" />}
                        {option.label}
                    </label>
                ))}
            </div>
            <FieldError id={`${id}-error`} message={error} />
        </fieldset>
    );
}

function ApplicationForm({ content, preview }: { content: CareersContent['form']; preview: boolean }) {
    const id = useId();
    const [sent, setSent] = useState(false);
    const [step, setStep] = useState(0);
    const [previewNote, setPreviewNote] = useState(false);
    const { data, setData, post, processing, progress, errors, setError, clearErrors, reset } = useForm<{
        name: string;
        email: string;
        phone: string;
        suburb: string;
        availability: Partial<Record<Day, Slot[]>>;
        experience: string;
        right_to_work: YesNo;
        has_licence: YesNo;
        has_car: YesNo;
        police_check: string;
        cv: File | null;
        website: string;
    }>({
        name: '',
        email: '',
        phone: '',
        suburb: '',
        availability: {},
        experience: '',
        right_to_work: '',
        has_licence: '',
        has_car: '',
        police_check: '',
        cv: null,
        website: '',
    });

    // A field's error goes away as soon as it is edited.
    const update = <K extends keyof typeof data>(key: K, value: (typeof data)[K]) => {
        setData(key, value);
        clearErrors(key);
    };

    // Laravel reports nested problems as `availability.mon.0`; show them all under the grid.
    const allErrors = errors as Record<string, string | undefined>;
    const availabilityError = allErrors.availability ?? Object.entries(allErrors).find(([key]) => key.startsWith('availability.'))?.[1];

    const focusOnMount = useCallback((element: HTMLElement | null) => {
        element?.focus();
    }, []);

    const toggleSlot = (day: Day, slot: Slot) => {
        const current = data.availability[day] ?? [];
        setData('availability', { ...data.availability, [day]: current.includes(slot) ? current.filter((s) => s !== slot) : [...current, slot] });
        clearErrors(...(Object.keys(errors).filter((key) => key === 'availability' || key.startsWith('availability.')) as (keyof typeof data)[]));
    };

    const chooseCv = (file: File | null) => {
        if (file && file.size > CV_MAX_BYTES) {
            setError('cv', 'Your CV must be 5 MB or smaller.');
            return;
        }
        clearErrors('cv');
        setData('cv', file);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        if (preview) {
            setPreviewNote(true);
            return;
        }
        post(route('careers.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setSent(true);
            },
            onError: (fieldErrors) => {
                // A rejected file is dropped, so the picker (and its focus target) comes back.
                if (fieldErrors.cv) setData('cv', null);

                const keys = Object.keys(fieldErrors);
                const first = FIELDS.find((name) => keys.some((key) => key === name || key.startsWith(`${name}.`)));
                // After the next paint, once the picker has re-rendered.
                if (first) requestAnimationFrame(() => document.getElementById(`${id}-${first}`)?.focus());
            },
        });
    };

    const field = (name: 'name' | 'email' | 'phone' | 'suburb' | 'experience') => ({
        id: `${id}-${name}`,
        value: data[name],
        onChange: (event: { target: { value: string } }) => update(name, event.target.value),
        'aria-invalid': errors[name] ? true : undefined,
        'aria-describedby': errors[name] ? `${id}-${name}-error` : undefined,
    });

    if (sent) {
        return (
            <m.div
                initial={{ opacity: 0, y: 12 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, ease: EASE_OUT }}
                role="status"
                className="border-line bg-paper flex flex-col items-start rounded-[2rem] border p-7 py-12 sm:p-10"
            >
                <m.span
                    initial={{ scale: 0 }}
                    animate={{ scale: 1 }}
                    transition={SPRING}
                    className="bg-teal-deep flex size-14 items-center justify-center rounded-full text-white"
                >
                    <Sparkle aria-hidden="true" className="size-6" />
                </m.span>
                <h3 ref={focusOnMount} tabIndex={-1} className="font-display text-ink mt-6 text-3xl focus:outline-none">
                    {content.success_title}
                </h3>
                <p className="text-ink-soft mt-3 max-w-md leading-relaxed">{content.success_body}</p>
            </m.div>
        );
    }

    return (
        <div className="lg:grid lg:grid-cols-12 lg:gap-10">
            {/* Visual progress only; each fieldset's legend tells assistive technology the step. */}
            <div aria-hidden="true" className="hidden lg:col-span-3 lg:block">
                <ol className="sticky top-28 space-y-1">
                    {STEPS.map((label, index) => (
                        <li
                            key={label}
                            className={cn(
                                'flex items-center gap-3 rounded-full px-4 py-2.5 text-sm transition-colors',
                                index === step ? 'bg-mint text-teal-deep font-semibold' : 'text-ink-soft',
                            )}
                        >
                            <span className="tabular-nums">0{index + 1}</span>
                            {label}
                        </li>
                    ))}
                </ol>
            </div>

            <form onSubmit={submit} noValidate className="border-line bg-paper relative space-y-10 rounded-[2rem] border p-7 sm:p-10 lg:col-span-9">
                <Step index={0} active={step === 0} onFocus={() => setStep(0)}>
                    <div className="grid gap-6 sm:grid-cols-2">
                        <div>
                            <label htmlFor={`${id}-name`} className={labelClass}>
                                Your name
                            </label>
                            <input {...field('name')} autoComplete="name" className={inputClass} required />
                            <FieldError id={`${id}-name-error`} message={errors.name} />
                        </div>
                        <div>
                            <label htmlFor={`${id}-email`} className={labelClass}>
                                Email
                            </label>
                            <input {...field('email')} type="email" autoComplete="email" className={inputClass} required />
                            <FieldError id={`${id}-email-error`} message={errors.email} />
                        </div>
                        <div>
                            <label htmlFor={`${id}-phone`} className={labelClass}>
                                Mobile
                            </label>
                            <input {...field('phone')} type="tel" autoComplete="tel" className={inputClass} required />
                            <FieldError id={`${id}-phone-error`} message={errors.phone} />
                        </div>
                        <div>
                            <label htmlFor={`${id}-suburb`} className={labelClass}>
                                Suburb you live in
                            </label>
                            <input {...field('suburb')} autoComplete="address-level2" className={inputClass} required />
                            <FieldError id={`${id}-suburb-error`} message={errors.suburb} />
                        </div>
                    </div>
                </Step>

                <Step index={1} active={step === 1} onFocus={() => setStep(1)}>
                    <p id={`${id}-availability-hint`} className="text-ink-soft -mt-2 text-sm">
                        Tick every time you could usually work. Mornings are roughly 8am – 12pm, afternoons 12pm – 5pm.
                    </p>
                    <div className="border-line overflow-hidden rounded-2xl border">
                        <table className="w-full text-sm" aria-describedby={`${id}-availability-hint`}>
                            <caption className="sr-only">Your availability</caption>
                            <thead className="bg-linen/70">
                                <tr>
                                    <th scope="col" className="text-ink-soft px-4 py-3 text-left font-medium">
                                        Day
                                    </th>
                                    {SLOTS.map((slot) => (
                                        <th key={slot.key} scope="col" className="text-ink-soft px-2 py-3 font-medium">
                                            {slot.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {DAYS.map((day, dayIndex) => (
                                    <tr key={day.key} className="border-line border-t">
                                        <th scope="row" className="text-ink px-4 py-2 text-left font-medium">
                                            <span className="sm:hidden">{day.short}</span>
                                            <span className="hidden sm:inline">{day.label}</span>
                                        </th>
                                        {SLOTS.map((slot, slotIndex) => {
                                            const checked = data.availability[day.key]?.includes(slot.key) ?? false;

                                            return (
                                                <td key={slot.key} className="px-2 py-2 text-center">
                                                    <label
                                                        className={cn(
                                                            'mx-auto flex h-10 w-full max-w-36 cursor-pointer items-center justify-center rounded-xl border transition-colors',
                                                            'has-focus-visible:outline-teal has-focus-visible:outline-2 has-focus-visible:outline-offset-2',
                                                            checked
                                                                ? 'border-teal-deep bg-teal-deep text-white'
                                                                : 'border-line bg-linen/60 text-ink-soft hover:border-teal-deep',
                                                        )}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            id={dayIndex === 0 && slotIndex === 0 ? `${id}-availability` : undefined}
                                                            checked={checked}
                                                            onChange={() => toggleSlot(day.key, slot.key)}
                                                            aria-invalid={availabilityError ? true : undefined}
                                                            aria-describedby={availabilityError ? `${id}-availability-error` : undefined}
                                                            className="sr-only"
                                                        />
                                                        <span className="sr-only">
                                                            {day.label} {slot.label.toLowerCase()}
                                                        </span>
                                                        {checked ? (
                                                            <Check aria-hidden="true" className="size-4" />
                                                        ) : (
                                                            <span aria-hidden="true" className="bg-line size-1.5 rounded-full" />
                                                        )}
                                                    </label>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <FieldError id={`${id}-availability-error`} message={availabilityError} />
                </Step>

                <Step index={2} active={step === 2} onFocus={() => setStep(2)}>
                    <div>
                        <label htmlFor={`${id}-experience`} className={labelClass}>
                            Tell us about your cleaning experience <span className="text-ink-soft font-normal">(optional)</span>
                        </label>
                        <textarea {...field('experience')} rows={4} maxLength={2000} className={textareaClass} />
                        <FieldError id={`${id}-experience-error`} message={errors.experience} />
                    </div>
                    <div className="grid gap-6 sm:grid-cols-2">
                        <Choice
                            id={`${id}-right_to_work`}
                            legend="Do you have the right to work in Australia?"
                            value={data.right_to_work}
                            options={YES_NO}
                            error={errors.right_to_work}
                            onChange={(value) => update('right_to_work', value as YesNo)}
                        />
                        <Choice
                            id={`${id}-has_licence`}
                            legend="Do you have a current driver’s licence?"
                            value={data.has_licence}
                            options={YES_NO}
                            error={errors.has_licence}
                            onChange={(value) => update('has_licence', value as YesNo)}
                        />
                        <Choice
                            id={`${id}-has_car`}
                            legend="Do you have your own car?"
                            value={data.has_car}
                            options={YES_NO}
                            error={errors.has_car}
                            onChange={(value) => update('has_car', value as YesNo)}
                        />
                    </div>
                    <Choice
                        id={`${id}-police_check`}
                        legend="Do you have a National Police Check?"
                        value={data.police_check}
                        options={POLICE_CHECK}
                        error={errors.police_check}
                        onChange={(value) => update('police_check', value)}
                    />
                </Step>

                <Step index={3} active={step === 3} onFocus={() => setStep(3)}>
                    <div>
                        <span className={labelClass}>
                            Your CV <span className="text-ink-soft font-normal">(optional, PDF or Word, up to 5 MB)</span>
                        </span>
                        {data.cv ? (
                            <div className="border-teal-deep/40 bg-mint/50 mt-2 flex items-center gap-3 rounded-xl border px-4 py-3">
                                <FileText aria-hidden="true" className="text-teal-deep size-5 shrink-0" />
                                <span className="text-ink min-w-0 flex-1 truncate text-sm font-medium">{data.cv.name}</span>
                                <button
                                    type="button"
                                    onClick={() => chooseCv(null)}
                                    className="text-ink-soft hover:text-ink focus-visible:outline-teal flex size-8 cursor-pointer items-center justify-center rounded-full focus-visible:outline-2"
                                >
                                    <X aria-hidden="true" className="size-4" />
                                    <span className="sr-only">Remove {data.cv.name}</span>
                                </button>
                            </div>
                        ) : (
                            <label
                                className={cn(
                                    'border-line bg-linen/60 hover:border-teal-deep mt-2 flex cursor-pointer flex-col items-center gap-2 rounded-xl border border-dashed px-4 py-8 text-center transition-colors',
                                    'has-focus-visible:outline-teal has-focus-visible:outline-2 has-focus-visible:outline-offset-2',
                                )}
                            >
                                <Upload aria-hidden="true" className="text-teal-deep size-6" />
                                <span className="text-ink text-sm font-semibold">Choose a file</span>
                                <span className="text-ink-soft text-xs">PDF, DOC or DOCX</span>
                                <input
                                    id={`${id}-cv`}
                                    type="file"
                                    accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                    onChange={(event) => chooseCv(event.target.files?.[0] ?? null)}
                                    aria-invalid={errors.cv ? true : undefined}
                                    aria-describedby={errors.cv ? `${id}-cv-error` : undefined}
                                    className="sr-only"
                                />
                            </label>
                        )}
                        <FieldError id={`${id}-cv-error`} message={errors.cv} />
                    </div>

                    <p className="bg-linen/70 text-ink-soft rounded-xl px-4 py-3 text-sm leading-relaxed">
                        {content.collection_notice}{' '}
                        <Link href="/privacy-policy" className="text-teal-deep font-medium underline underline-offset-2">
                            Privacy policy
                        </Link>
                    </p>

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

                    <div className="flex flex-wrap items-center gap-x-6 gap-y-4">
                        <button
                            type="submit"
                            disabled={processing}
                            className="btn-shine bg-teal-deep hover:bg-teal-night focus-visible:outline-teal inline-flex h-12 cursor-pointer items-center gap-2 rounded-full px-7 font-semibold text-white transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-70"
                        >
                            {processing && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
                            {content.submit}
                        </button>
                        {processing && progress?.percentage !== undefined && data.cv && (
                            <span className="text-ink-soft text-sm tabular-nums" aria-live="polite">
                                Uploading… {progress.percentage}%
                            </span>
                        )}
                    </div>
                    {previewNote && (
                        <p role="status" className="bg-mint text-ink rounded-xl px-4 py-3 text-sm">
                            This is a preview: applications are only sent from the live page.
                        </p>
                    )}
                </Step>
            </form>
        </div>
    );
}

export default function Careers({ content: published, images: publishedImages, seo, services, contact, preview = false }: CareersProps) {
    const { content, images } = usePagePreview(published, publishedImages, preview);
    const heroPhoto = imageFor(images, content.hero.image);

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="relative overflow-clip">
                {!heroPhoto && <Sparkle aria-hidden="true" className="text-teal/[0.08] absolute top-14 right-[5%] hidden size-64 lg:block" />}
                <div
                    className={cn(
                        'relative mx-auto grid max-w-7xl gap-12 px-5 pt-14 pb-20 sm:px-8 lg:pt-20 lg:pb-28',
                        heroPhoto && 'lg:grid-cols-12 lg:items-center lg:gap-10',
                    )}
                >
                    <div className={heroPhoto ? 'lg:col-span-7' : 'max-w-4xl'}>
                        <div className="rise-in">
                            <Eyebrow>{content.hero.eyebrow}</Eyebrow>
                        </div>
                        <h1 className="font-display text-ink mt-6 text-[clamp(2.7rem,6.2vw,5.6rem)] leading-[0.97] tracking-[-0.03em] text-balance">
                            <RiseWords text={content.hero.title} />{' '}
                            <em className="text-teal-deep">
                                <RiseWords text={content.hero.title_emphasis} start={content.hero.title.split(' ').length} />
                            </em>
                        </h1>
                        <p className="rise-in text-ink-soft mt-7 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                            {content.hero.intro}
                        </p>
                        <div className="rise-in mt-9" style={riseStep(3)}>
                            <SiteButton href="#apply">{content.hero.cta}</SiteButton>
                        </div>
                    </div>
                    {heroPhoto && (
                        <div className="lg:col-span-5">
                            <ParallaxMedia range={60} className="aspect-[4/5] rounded-[2.5rem]">
                                <SiteImage image={heroPhoto} priority sizes="(min-width: 1024px) 32rem, 100vw" frame={4 / 5} className="size-full" />
                            </ParallaxMedia>
                        </div>
                    )}
                </div>
            </section>

            <section id="why-work-with-us" className="border-line/70 bg-paper scroll-mt-24 border-t py-24 lg:py-32">
                <div className="mx-auto max-w-7xl px-5 sm:px-8">
                    <Reveal className="max-w-2xl">
                        <Eyebrow>{content.why.eyebrow}</Eyebrow>
                        <SectionTitle>{content.why.title}</SectionTitle>
                    </Reveal>
                    <m.ul {...inView} variants={stagger(0.1)} role="list" className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        {content.why.items.map((item, index) => (
                            <m.li key={index} variants={fadeUp} className="border-line bg-linen/50 rounded-[1.75rem] border p-7">
                                <span aria-hidden="true" className="font-display text-teal-deep text-3xl italic tabular-nums">
                                    0{index + 1}
                                </span>
                                <h3 className="font-display text-ink mt-5 text-xl leading-snug">{item.title}</h3>
                                <p className="text-ink-soft mt-3 text-sm leading-relaxed">{item.body}</p>
                            </m.li>
                        ))}
                    </m.ul>
                </div>
            </section>

            <section id="requirements" className="scroll-mt-24 px-3 sm:px-4">
                <div className="bg-teal-night text-linen relative overflow-hidden rounded-[2.5rem] px-5 py-20 sm:px-8 lg:py-28">
                    <Sparkle aria-hidden="true" className="absolute -top-16 -right-16 size-80 text-white/[0.04]" />
                    <div className="relative mx-auto grid max-w-7xl gap-12 lg:grid-cols-12 lg:gap-10">
                        <Reveal className="lg:col-span-5">
                            <Eyebrow tone="light">{content.requirements.eyebrow}</Eyebrow>
                            <SectionTitle className="text-white">{content.requirements.title}</SectionTitle>
                            {content.requirements.note && <p className="text-linen/75 mt-6 max-w-md leading-relaxed">{content.requirements.note}</p>}
                        </Reveal>
                        <m.ul {...inView} variants={stagger(0.07)} role="list" className="space-y-3 lg:col-span-7">
                            {content.requirements.items.map((item, index) => (
                                <m.li key={index} variants={fadeUp} className="flex items-start gap-4 rounded-2xl bg-white/[0.06] px-5 py-4">
                                    <CircleCheck aria-hidden="true" className="text-mint mt-0.5 size-5 shrink-0" />
                                    <span className="leading-relaxed text-white">{item}</span>
                                </m.li>
                            ))}
                        </m.ul>
                    </div>
                </div>
            </section>

            <section id="apply" className="mx-auto max-w-7xl scroll-mt-24 px-5 py-24 sm:px-8 lg:py-32">
                <Reveal className="mb-12 max-w-2xl lg:ml-[25%] lg:pl-2">
                    <SectionTitle>{content.form.title}</SectionTitle>
                    <p className="text-ink-soft mt-5 text-lg leading-relaxed">{content.form.intro}</p>
                </Reveal>
                <ApplicationForm content={content.form} preview={preview} />
            </section>
        </SiteLayout>
    );
}
