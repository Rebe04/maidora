import { FieldError, inputClass, labelClass, textareaClass } from '@/components/site/form-fields';
import { EASE_OUT, riseStep, RiseWords, SPRING } from '@/components/site/motion';
import { usePagePreview } from '@/components/site/preview';
import { mapsUrl } from '@/components/site/site-footer';
import { Eyebrow, SiteButton, Sparkle } from '@/components/site/ui';
import { useQuoteHref } from '@/components/site/use-site-navigation';
import SiteLayout from '@/layouts/site-layout';
import { type ContactContent, type ContentImages, type PageSeo } from '@/types/content';
import { type Contact, type Service } from '@/types/site';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Building2, Clock, LoaderCircle, Mail, MapPin, Phone } from 'lucide-react';
import { AnimatePresence, m } from 'motion/react';
import { useCallback, useId, useRef, useState, type FormEventHandler } from 'react';

interface ContactPageProps {
    content: ContactContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    preview?: boolean;
}

/** The visible fields, in page order. */
const FIELDS = ['name', 'email', 'phone', 'topic', 'message'] as const;

/** In the editor's preview the form looks real but never sends. */
function MessageForm({ content, preview }: { content: ContactContent['form']; preview: boolean }) {
    const id = useId();
    const [sent, setSent] = useState(false);
    const [previewNote, setPreviewNote] = useState(false);
    // Set by "Send another message", so focus lands on the form's first field when it returns.
    const returning = useRef(false);

    // The send button disappears with the form, so the confirmation takes focus once it mounts
    // (after the form's exit animation, hence a ref callback rather than an effect).
    const focusOnMount = useCallback((element: HTMLElement | null) => {
        element?.focus();
    }, []);
    const focusIfReturning = useCallback((element: HTMLInputElement | null) => {
        if (element && returning.current) {
            returning.current = false;
            element.focus();
        }
    }, []);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        name: '',
        email: '',
        phone: '',
        topic: '',
        message: '',
        website: '',
    });

    // A field's error goes away as soon as it is edited.
    const update = <K extends keyof typeof data>(key: K, value: (typeof data)[K]) => {
        setData(key, value);
        clearErrors(key);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        if (preview) {
            setPreviewNote(true);
            return;
        }
        post(route('contact.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setSent(true);
            },
            onError: (fieldErrors) => {
                // Takes keyboard and screen-reader users straight to the first problem.
                const first = FIELDS.find((name) => fieldErrors[name]);
                if (first) document.getElementById(`${id}-${first}`)?.focus();

                // The topics may have changed since the page loaded: fetch the current list,
                // keeping everything typed, and drop a choice that no longer exists.
                if (fieldErrors.topic) {
                    router.reload({
                        only: ['content'],
                        onSuccess: (page) => {
                            if (!(page.props.content as ContactContent).form.topics.includes(data.topic)) setData('topic', '');
                        },
                    });
                }
            },
        });
    };

    const field = (name: keyof typeof data) => ({
        id: `${id}-${name}`,
        'aria-invalid': errors[name] ? true : undefined,
        'aria-describedby': errors[name] ? `${id}-${name}-error` : undefined,
    });

    return (
        <div id="contact-form" className="border-line bg-paper scroll-mt-28 rounded-[2rem] border p-7 sm:p-10">
            <AnimatePresence mode="wait" initial={false}>
                {sent ? (
                    <m.div
                        key="sent"
                        initial={{ opacity: 0, y: 12 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: 0.4, ease: EASE_OUT }}
                        role="status"
                        className="flex flex-col items-start py-6"
                    >
                        <m.span
                            initial={{ scale: 0 }}
                            animate={{ scale: 1 }}
                            transition={SPRING}
                            className="bg-teal-deep flex size-14 items-center justify-center rounded-full text-white"
                        >
                            <Sparkle aria-hidden="true" className="size-6" />
                        </m.span>
                        <h2 ref={focusOnMount} tabIndex={-1} className="font-display text-ink mt-6 text-3xl focus:outline-none">
                            {content.success_title}
                        </h2>
                        <p className="text-ink-soft mt-3 max-w-md leading-relaxed">{content.success_body}</p>
                        <button
                            type="button"
                            onClick={() => {
                                clearErrors();
                                returning.current = true;
                                setSent(false);
                            }}
                            className="text-teal-deep mt-6 cursor-pointer font-semibold hover:underline"
                        >
                            Send another message
                        </button>
                    </m.div>
                ) : (
                    <m.form
                        key="form"
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        onSubmit={submit}
                        noValidate
                        className="relative space-y-6"
                    >
                        <h2 className="font-display text-ink text-3xl">{content.title}</h2>

                        <div className="grid gap-6 sm:grid-cols-2">
                            <div>
                                <label htmlFor={`${id}-name`} className={labelClass}>
                                    Your name
                                </label>
                                <input
                                    {...field('name')}
                                    ref={focusIfReturning}
                                    autoComplete="name"
                                    value={data.name}
                                    onChange={(event) => update('name', event.target.value)}
                                    className={inputClass}
                                    required
                                />
                                <FieldError id={`${id}-name-error`} message={errors.name} />
                            </div>
                            <div>
                                <label htmlFor={`${id}-email`} className={labelClass}>
                                    Email
                                </label>
                                <input
                                    {...field('email')}
                                    type="email"
                                    autoComplete="email"
                                    value={data.email}
                                    onChange={(event) => update('email', event.target.value)}
                                    className={inputClass}
                                    required
                                />
                                <FieldError id={`${id}-email-error`} message={errors.email} />
                            </div>
                            <div>
                                <label htmlFor={`${id}-phone`} className={labelClass}>
                                    Phone <span className="text-ink-soft font-normal">(optional)</span>
                                </label>
                                <input
                                    {...field('phone')}
                                    type="tel"
                                    autoComplete="tel"
                                    value={data.phone}
                                    onChange={(event) => update('phone', event.target.value)}
                                    className={inputClass}
                                />
                                <FieldError id={`${id}-phone-error`} message={errors.phone} />
                            </div>
                            <div>
                                <label htmlFor={`${id}-topic`} className={labelClass}>
                                    What is it about?
                                </label>
                                <select
                                    {...field('topic')}
                                    value={data.topic}
                                    onChange={(event) => update('topic', event.target.value)}
                                    className={inputClass}
                                    // Not `required`: a required select starting on the placeholder is announced as invalid on load.
                                    aria-required="true"
                                >
                                    <option value="" disabled>
                                        Choose a topic
                                    </option>
                                    {content.topics.map((topic) => (
                                        <option key={topic} value={topic}>
                                            {topic}
                                        </option>
                                    ))}
                                </select>
                                <FieldError id={`${id}-topic-error`} message={errors.topic} />
                            </div>
                        </div>

                        <div>
                            <label htmlFor={`${id}-message`} className={labelClass}>
                                Message
                            </label>
                            <textarea
                                {...field('message')}
                                rows={6}
                                maxLength={3000}
                                value={data.message}
                                onChange={(event) => update('message', event.target.value)}
                                className={textareaClass}
                                required
                            />
                            <FieldError id={`${id}-message-error`} message={errors.message} />
                        </div>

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
                            <p className="text-ink-soft text-sm">
                                {content.privacy_note}{' '}
                                <Link href="/privacy-policy" className="text-teal-deep font-medium underline underline-offset-2">
                                    Privacy policy
                                </Link>
                            </p>
                        </div>
                        {previewNote && (
                            <p role="status" className="bg-mint text-ink rounded-xl px-4 py-3 text-sm">
                                This is a preview: messages are only sent from the live page.
                            </p>
                        )}
                    </m.form>
                )}
            </AnimatePresence>
        </div>
    );
}

export default function ContactUs({ content: published, images, seo, services, contact, preview = false }: ContactPageProps) {
    const { content } = usePagePreview(published, images, preview);
    // The quote card points at the quote form or online booking; with neither on the site it steps aside.
    const quoteHref = useQuoteHref('/#quote');

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="relative overflow-clip">
                <Sparkle aria-hidden="true" className="text-teal/[0.08] absolute top-14 right-[5%] hidden size-64 lg:block" />
                <div className="relative mx-auto max-w-7xl px-5 pt-14 pb-14 sm:px-8 lg:pt-20 lg:pb-16">
                    <div className="rise-in">
                        <Eyebrow>{content.hero.eyebrow}</Eyebrow>
                    </div>
                    <h1 className="font-display text-ink mt-6 max-w-4xl text-[clamp(2.7rem,6.2vw,5.6rem)] leading-[0.97] tracking-[-0.03em] text-balance">
                        <RiseWords text={content.hero.title} />{' '}
                        <em className="text-teal-deep">
                            <RiseWords text={content.hero.title_emphasis} start={content.hero.title.split(' ').length} />
                        </em>
                    </h1>
                    <p className="rise-in text-ink-soft mt-7 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                        {content.hero.intro}
                    </p>
                </div>
            </section>

            <div className="mx-auto grid max-w-7xl gap-8 px-5 pb-24 sm:px-8 lg:grid-cols-12 lg:gap-10 lg:pb-32">
                <div className="lg:col-span-7">
                    <MessageForm content={content.form} preview={preview} />
                </div>

                <aside id="contact-details" className="scroll-mt-28 space-y-6 lg:col-span-5">
                    <div className="border-line rounded-[2rem] border p-7 sm:p-8">
                        <h2 className="font-display text-ink text-2xl">{content.details.title}</h2>
                        <ul role="list" className="mt-6 space-y-4">
                            {contact.email && (
                                <li className="flex items-start gap-3">
                                    <Mail aria-hidden="true" className="text-teal-deep mt-0.5 size-5 shrink-0" />
                                    <a href={`mailto:${contact.email}`} className="text-ink hover:text-teal-deep font-medium break-all">
                                        {contact.email}
                                    </a>
                                </li>
                            )}
                            {contact.phone && (
                                <li className="flex items-start gap-3">
                                    <Phone aria-hidden="true" className="text-teal-deep mt-0.5 size-5 shrink-0" />
                                    <a href={`tel:${contact.phone.replace(/\s+/g, '')}`} className="text-ink hover:text-teal-deep font-medium">
                                        {contact.phone}
                                    </a>
                                </li>
                            )}
                            {contact.address && (
                                <li className="flex items-start gap-3">
                                    <Building2 aria-hidden="true" className="text-teal-deep mt-0.5 size-5 shrink-0" />
                                    <a
                                        href={mapsUrl(contact.address)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="text-ink hover:text-teal-deep font-medium"
                                    >
                                        {contact.address}
                                    </a>
                                </li>
                            )}
                            <li className="flex items-start gap-3">
                                <Clock aria-hidden="true" className="text-teal-deep mt-0.5 size-5 shrink-0" />
                                <span className="text-ink">{content.details.hours}</span>
                            </li>
                            <li className="flex items-start gap-3">
                                <MapPin aria-hidden="true" className="text-teal-deep mt-0.5 size-5 shrink-0" />
                                <span>
                                    <span className="text-ink block font-medium">{content.details.area_title}</span>
                                    <span className="text-ink-soft mt-1 block text-sm leading-relaxed">{content.details.area_body}</span>
                                </span>
                            </li>
                        </ul>
                    </div>

                    {quoteHref !== '/contact' && (
                        <div className="bg-teal-night text-linen relative overflow-hidden rounded-[2rem] p-7 sm:p-8">
                            <Sparkle aria-hidden="true" className="absolute -right-8 -bottom-10 size-40 text-white/[0.06]" />
                            <h2 className="font-display relative text-2xl text-white">{content.quote.title}</h2>
                            <p className="text-linen/80 relative mt-3 leading-relaxed">{content.quote.body}</p>
                            <SiteButton href={quoteHref} inertia variant="light" className="relative mt-6">
                                {content.quote.cta}
                            </SiteButton>
                        </div>
                    )}
                </aside>
            </div>
        </SiteLayout>
    );
}
