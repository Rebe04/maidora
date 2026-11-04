import { FaqPicker, type FaqOption } from '@/components/admin/faq-picker';
import { Field, FormSection } from '@/components/admin/form-section';
import { IconPicker } from '@/components/admin/icon-picker';
import { ImageField } from '@/components/admin/image-field';
import { ListField } from '@/components/admin/list-field';
import { PageHeader } from '@/components/admin/page-header';
import { SeoFields } from '@/components/admin/seo-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useSaveShortcut } from '@/hooks/use-save-shortcut';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { type SiteImageData } from '@/types/media';
import { type ServiceIconName } from '@/types/site';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, LoaderCircle, Trash2 } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

interface EditableService {
    id: number;
    slug: string;
    path: string;
    title: string;
    short_title: string;
    heading: string;
    tag: string;
    summary: string;
    cta: string;
    icon: ServiceIconName;
    asks_frequency: boolean;
    /** Dollars per cleaner-hour; null when not set. */
    hourly_rate: number | null;
    /** The fewest minutes a booking can have. */
    min_minutes: number | null;
    /** Dollars for the minimum; null charges it at the hourly rate. */
    price_from: number | null;
    booking_fee: number;
    highlights: string[];
    checklist: string[];
    image: SiteImageData | null;
    before_image: SiteImageData | null;
    after_image: SiteImageData | null;
    faq_ids: number[];
    seo_title: string | null;
    meta_description: string | null;
    is_published: boolean;
    is_bookable: boolean;
    /** Minutes a home usually takes one cleaner (they suggest the hours to book); null when not set. */
    duration_base: number | null;
    duration_per_bedroom: number | null;
    duration_per_bathroom: number | null;
}

interface ServiceEditProps {
    service: EditableService | null;
    allFaqs: FaqOption[];
    icons: ServiceIconName[];
    reservedSlugs: string[];
}

type ServiceForm = {
    slug: string;
    title: string;
    short_title: string;
    heading: string;
    tag: string;
    summary: string;
    cta: string;
    icon: ServiceIconName;
    asks_frequency: boolean;
    /** Dollars as typed ("" = not set). */
    hourly_rate: string;
    /** Minutes, as chosen ("" = not set). */
    min_minutes: string;
    price_from: string;
    booking_fee: string;
    highlights: string[];
    checklist: string[];
    image_asset_id: number | null;
    before_image_id: number | null;
    after_image_id: number | null;
    faq_ids: number[];
    seo_title: string;
    meta_description: string;
    is_published: boolean;
    is_bookable: boolean;
    /** Minutes as typed ("" = not set). */
    duration_base: string;
    duration_per_bedroom: string;
    duration_per_bathroom: string;
};

/** "4 h 30 min" */
const formatMinutes = (minutes: number) => {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [hours > 0 ? `${hours} h` : '', rest > 0 ? `${rest} min` : ''].filter(Boolean).join(' ') || '0 min';
};

/** The minimum hours the owner can choose: half an hour to 8 hours. */
const MINIMUM_OPTIONS = Array.from({ length: 16 }, (_, index) => (index + 1) * 30);

/** Whole minutes, up to three digits. */
function MinutesInput({ id, value, onChange }: { id: string; value: string; onChange: (value: string) => void }) {
    return (
        <div className="relative">
            <Input
                id={id}
                inputMode="numeric"
                value={value}
                onChange={(event) => onChange(event.target.value.replace(/\D/g, '').slice(0, 3))}
                className="pr-12"
                placeholder="Not set"
            />
            <span aria-hidden="true" className="text-ink-soft pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm">
                min
            </span>
        </div>
    );
}

const slugify = (text: string) =>
    text
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 80);

const truncate = (text: string, max: number) => (text.length > max ? `${text.slice(0, max - 1).trimEnd()}…` : text);

/** While typing: keep dashes (even trailing ones) so "deep-clean" can be typed key by key. */
const cleanSlugInput = (text: string) =>
    text
        .toLowerCase()
        .replace(/\s+/g, '-')
        .replace(/[^a-z0-9-]/g, '')
        .replace(/-{2,}/g, '-')
        .slice(0, 80);

/** A dollar amount: digits with up to two decimals. */
function MoneyInput({ id, value, onChange }: { id: string; value: string; onChange: (value: string) => void }) {
    return (
        <div className="relative">
            <span aria-hidden="true" className="text-ink-soft pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">
                $
            </span>
            <Input
                id={id}
                inputMode="decimal"
                value={value}
                // Digits with up to two decimals; anything else is ignored as it is typed.
                onChange={(event) => /^\d*\.?\d{0,2}$/.test(event.target.value) && onChange(event.target.value)}
                className="pl-7"
                placeholder="Not set"
            />
        </div>
    );
}

/** Keyed by service so state like "slug edited by hand" resets after creating a service (same component, new record). */
export default function ServiceEditPage(props: ServiceEditProps) {
    return <ServiceEdit key={props.service?.id ?? 'new'} {...props} />;
}

function ServiceEdit({ service, allFaqs, icons, reservedSlugs }: ServiceEditProps) {
    const { auth } = usePage<SharedData>().props;
    const creating = service === null;
    const [image, setImage] = useState<SiteImageData | null>(service?.image ?? null);
    const [beforeImage, setBeforeImage] = useState<SiteImageData | null>(service?.before_image ?? null);
    const [afterImage, setAfterImage] = useState<SiteImageData | null>(service?.after_image ?? null);
    const [slugTouched, setSlugTouched] = useState(!creating);

    const { data, setData, setDefaults, post, put, processing, errors, isDirty } = useForm<ServiceForm>({
        slug: service?.slug ?? '',
        title: service?.title ?? '',
        short_title: service?.short_title ?? '',
        heading: service?.heading ?? '',
        tag: service?.tag ?? '',
        summary: service?.summary ?? '',
        cta: service?.cta ?? '',
        icon: service?.icon ?? 'sparkles',
        asks_frequency: service?.asks_frequency ?? false,
        hourly_rate: service?.hourly_rate?.toString() ?? '',
        min_minutes: service?.min_minutes?.toString() ?? '',
        price_from: service?.price_from?.toString() ?? '',
        booking_fee: service?.booking_fee ? service.booking_fee.toString() : '',
        highlights: service?.highlights ?? [''],
        checklist: service?.checklist ?? [],
        image_asset_id: service?.image?.id ?? null,
        before_image_id: service?.before_image?.id ?? null,
        after_image_id: service?.after_image?.id ?? null,
        faq_ids: service?.faq_ids ?? [],
        seo_title: service?.seo_title ?? '',
        meta_description: service?.meta_description ?? '',
        is_published: service?.is_published ?? false,
        is_bookable: service?.is_bookable ?? false,
        duration_base: service?.duration_base?.toString() ?? '',
        duration_per_bedroom: service?.duration_per_bedroom?.toString() ?? '',
        duration_per_bathroom: service?.duration_per_bathroom?.toString() ?? '',
    });
    // A typical 3-bedroom, 2-bathroom home, to check the numbers make sense (whole half hours, never under the minimum, like bookings).
    const sampleMinutes =
        data.duration_base === ''
            ? null
            : Math.max(
                  Number(data.min_minutes || 30),
                  Math.ceil(
                      (Number(data.duration_base) + 2 * Number(data.duration_per_bedroom || 0) + Number(data.duration_per_bathroom || 0)) / 30,
                  ) * 30,
              );
    const fieldErrors = errors as Record<string, string | undefined>;

    useUnsavedChanges(isDirty);

    const save = () => {
        if (processing || (!creating && !isDirty)) return;
        if (creating) post(route('admin.services.store'), { preserveScroll: true });
        // Saved: what's in the form is the new baseline, so it's no longer "unsaved".
        else put(route('admin.services.update', service.id), { preserveScroll: true, onSuccess: () => setDefaults() });
    };
    useSaveShortcut(save);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        save();
    };

    const setTitle = (title: string) => {
        setData((current) => ({ ...current, title, slug: slugTouched ? current.slug : slugify(title) }));
    };

    const destroy = () => {
        if (!service || !window.confirm(`Delete “${service.title}”? Its page will stop working.`)) return;
        router.delete(route('admin.services.destroy', service.id));
    };

    const reserved = reservedSlugs.includes(data.slug);
    const slugChanged = !creating && data.slug !== service.slug;
    const title = creating ? 'New service' : service.title;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Services', href: '/admin/services' },
        { title, href: creating ? '/admin/services/create' : `/admin/services/${service.id}/edit` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <form onSubmit={submit} className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8">
                <PageHeader eyebrow="Services" title={title} description="Changes appear on the website as soon as you save a published service." />

                <div className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="border-line bg-paper rounded-[1.5rem] border px-6 sm:px-8">
                        <FormSection title="Basics" description="The service name and its web address.">
                            <Field id="title" label="Name" error={errors.title} counter={{ value: data.title, max: 80 }}>
                                <Input id="title" value={data.title} onChange={(event) => setTitle(event.target.value)} required />
                            </Field>
                            <Field
                                id="short_title"
                                label="Short name"
                                error={errors.short_title}
                                counter={{ value: data.short_title, max: 40 }}
                                hint="Used in the quote form and menus."
                            >
                                <Input
                                    id="short_title"
                                    value={data.short_title}
                                    onChange={(event) => setData('short_title', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field
                                id="slug"
                                label="Web address"
                                error={errors.slug ?? (reserved ? 'This address is reserved for another page.' : undefined)}
                                hint={
                                    slugChanged
                                        ? 'Changing the address creates an automatic redirect from the old one.'
                                        : 'Lowercase letters, numbers and dashes.'
                                }
                                wide
                            >
                                <div className="border-input focus-within:ring-ring flex items-center rounded-md border focus-within:ring-2 focus-within:ring-offset-2">
                                    <span className="text-ink-soft pl-3 text-sm whitespace-nowrap">maidora.com.au/</span>
                                    <input
                                        id="slug"
                                        value={data.slug}
                                        onChange={(event) => {
                                            setSlugTouched(true);
                                            setData('slug', cleanSlugInput(event.target.value));
                                        }}
                                        onBlur={() => setData('slug', data.slug.replace(/^-+|-+$/g, ''))}
                                        className="h-10 w-full min-w-0 bg-transparent px-1 text-sm focus:outline-none"
                                        required
                                    />
                                </div>
                            </Field>
                        </FormSection>

                        <FormSection
                            title="Card & page header"
                            description="How the service is introduced on the home page and at the top of its own page."
                        >
                            <Field
                                id="tag"
                                label="Tag line"
                                error={errors.tag}
                                counter={{ value: data.tag, max: 60 }}
                                hint="E.g. “Weekly or fortnightly”."
                            >
                                <Input id="tag" value={data.tag} onChange={(event) => setData('tag', event.target.value)} required />
                            </Field>
                            <Field id="cta" label="Card link text" error={errors.cta} counter={{ value: data.cta, max: 60 }}>
                                <Input id="cta" value={data.cta} onChange={(event) => setData('cta', event.target.value)} required />
                            </Field>
                            <Field id="heading" label="Page headline" error={errors.heading} counter={{ value: data.heading, max: 120 }} wide>
                                <Input id="heading" value={data.heading} onChange={(event) => setData('heading', event.target.value)} required />
                            </Field>
                            <Field id="summary" label="Summary" error={errors.summary} counter={{ value: data.summary, max: 600 }} wide>
                                <Textarea
                                    id="summary"
                                    value={data.summary}
                                    rows={4}
                                    onChange={(event) => setData('summary', event.target.value)}
                                    required
                                />
                            </Field>
                            <Field id="icon" label="Icon" error={errors.icon} wide>
                                <IconPicker icons={icons} value={data.icon} onChange={(icon) => setData('icon', icon)} />
                            </Field>
                        </FormSection>

                        <FormSection title="Ideal for" description="Short reasons shown in the dark card beside the headline.">
                            <Field id="highlights" label="Reasons" wide>
                                <ListField
                                    id="highlights"
                                    value={data.highlights}
                                    onChange={(highlights) => setData('highlights', highlights)}
                                    max={6}
                                    itemMax={120}
                                    addLabel="Add reason"
                                    errors={fieldErrors}
                                    errorKey="highlights"
                                />
                            </Field>
                        </FormSection>

                        <FormSection
                            title="Cleaner checklist"
                            description="What the cleaner checks off at every visit of this service, on their “My jobs”. Only cleaners see it."
                        >
                            <Field id="checklist" label="Tasks" wide>
                                <ListField
                                    id="checklist"
                                    value={data.checklist}
                                    onChange={(checklist) => setData('checklist', checklist)}
                                    max={20}
                                    itemMax={120}
                                    addLabel="Add task"
                                    errors={fieldErrors}
                                    errorKey="checklist"
                                />
                            </Field>
                        </FormSection>

                        <FormSection title="Quote form" description="How this service behaves when it is chosen in the quote form.">
                            <label className="flex items-start gap-3 sm:col-span-2">
                                <Switch
                                    checked={data.asks_frequency}
                                    onCheckedChange={(checked) => setData('asks_frequency', checked)}
                                    className="mt-0.5"
                                />
                                <span>
                                    <span className="text-ink block text-sm font-medium">Ask how often (weekly / fortnightly)</span>
                                    <span className="text-ink-soft block text-xs">For recurring services.</span>
                                </span>
                            </label>
                        </FormSection>

                        <FormSection
                            title="Pricing"
                            description="Charged per cleaner-hour: two cleaners for one hour count as two hours. Used for online bookings, the “From $X” prices and the Prices page estimator. Leave the hourly rate empty to show no price for this service."
                        >
                            <Field
                                id="hourly_rate"
                                label="Hourly rate"
                                hint="Per cleaner-hour. Empty means no price is shown."
                                error={errors.hourly_rate}
                            >
                                <MoneyInput id="hourly_rate" value={data.hourly_rate} onChange={(value) => setData('hourly_rate', value)} />
                            </Field>
                            <Field id="min_minutes" label="Minimum hours" hint="The fewest hours a booking can have." error={errors.min_minutes}>
                                <select
                                    id="min_minutes"
                                    value={data.min_minutes}
                                    onChange={(event) => setData('min_minutes', event.target.value)}
                                    className="border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm"
                                >
                                    <option value="">Not set</option>
                                    {MINIMUM_OPTIONS.map((minutes) => (
                                        <option key={minutes} value={minutes}>
                                            {formatMinutes(minutes)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field
                                id="price_from"
                                label="Price for the minimum (optional)"
                                hint="When the first hours cost more than the rate, e.g. $260 for the first 3 hours. Empty: minimum × hourly rate."
                                error={errors.price_from}
                            >
                                <MoneyInput id="price_from" value={data.price_from} onChange={(value) => setData('price_from', value)} />
                            </Field>
                            <Field
                                id="booking_fee"
                                label="Booking fee (optional)"
                                hint="Added to each new booking: a one-off clean, or a regular clean’s first visit."
                                error={errors.booking_fee}
                            >
                                <MoneyInput id="booking_fee" value={data.booking_fee} onChange={(value) => setData('booking_fee', value)} />
                            </Field>
                            <p className="text-ink-soft text-xs sm:col-span-2">
                                Weekly and fortnightly discounts, and whether prices show at all, are set in{' '}
                                <Link href="/admin/prices" className="text-teal-deep font-semibold hover:underline">
                                    Prices
                                </Link>
                                .
                            </p>
                        </FormSection>

                        <FormSection
                            title="Online booking"
                            description="Whether customers can book this service online (it needs an hourly rate), and the time a home usually takes one cleaner. That time only suggests how many hours to book; customers can choose more or fewer, down to the minimum."
                        >
                            <label className="flex items-start gap-3 sm:col-span-2">
                                <Switch
                                    checked={data.is_bookable}
                                    onCheckedChange={(checked) => setData('is_bookable', checked)}
                                    className="mt-0.5"
                                />
                                <span>
                                    <span className="text-ink block text-sm font-medium">Customers can book this service online</span>
                                    <span className="text-ink-soft block text-xs">
                                        Off, it stays quote-only. Online booking itself is switched on in Online booking settings.
                                    </span>
                                </span>
                            </label>
                            <Field
                                id="duration_base"
                                label="Suggested time for 1 bedroom, 1 bathroom"
                                error={errors.duration_base}
                                hint="For one cleaner, travel not included. Empty suggests the minimum."
                            >
                                <MinutesInput id="duration_base" value={data.duration_base} onChange={(value) => setData('duration_base', value)} />
                            </Field>
                            <span className="hidden sm:block" />
                            <Field id="duration_per_bedroom" label="Each extra bedroom" error={errors.duration_per_bedroom}>
                                <MinutesInput
                                    id="duration_per_bedroom"
                                    value={data.duration_per_bedroom}
                                    onChange={(value) => setData('duration_per_bedroom', value)}
                                />
                            </Field>
                            <Field id="duration_per_bathroom" label="Each extra bathroom" error={errors.duration_per_bathroom}>
                                <MinutesInput
                                    id="duration_per_bathroom"
                                    value={data.duration_per_bathroom}
                                    onChange={(value) => setData('duration_per_bathroom', value)}
                                />
                            </Field>
                            {sampleMinutes !== null && (
                                <p className="text-ink-soft text-xs sm:col-span-2" aria-live="polite">
                                    A 3-bedroom, 2-bathroom home would be suggested{' '}
                                    <strong className="text-ink">{formatMinutes(sampleMinutes)}</strong>, plus any extras.
                                </p>
                            )}
                        </FormSection>

                        <FormSection
                            title="Photo"
                            description="Shown on the service card, the menu, the top of the service page and when the page is shared."
                        >
                            <Field id="image" label="Image" error={errors.image_asset_id} wide>
                                <ImageField
                                    value={image}
                                    onChange={(next) => {
                                        setImage(next);
                                        setData('image_asset_id', next?.id ?? null);
                                    }}
                                />
                            </Field>
                        </FormSection>

                        <FormSection
                            title="Before & after"
                            description="A slider visitors drag to compare. Use real photos of the same spot, taken from the same angle. Hidden until both are set."
                        >
                            <Field id="before_image" label="Before" error={errors.before_image_id}>
                                <ImageField
                                    value={beforeImage}
                                    onChange={(next) => {
                                        setBeforeImage(next);
                                        setData('before_image_id', next?.id ?? null);
                                    }}
                                />
                            </Field>
                            <Field id="after_image" label="After" error={errors.after_image_id}>
                                <ImageField
                                    value={afterImage}
                                    onChange={(next) => {
                                        setAfterImage(next);
                                        setData('after_image_id', next?.id ?? null);
                                    }}
                                />
                            </Field>
                        </FormSection>

                        <FormSection title="FAQs" description="Questions shown on this service’s page, in this order.">
                            <Field id="faqs" label="Questions" error={errors.faq_ids} wide>
                                <FaqPicker all={allFaqs} value={data.faq_ids} onChange={(ids) => setData('faq_ids', ids)} />
                            </Field>
                        </FormSection>
                    </div>

                    <aside className="space-y-6 lg:sticky lg:top-24 lg:self-start">
                        <section className="border-line bg-paper rounded-[1.5rem] border p-6">
                            <h2 className="font-display text-ink text-xl">Publish</h2>
                            <label className="mt-4 flex items-center gap-3">
                                <Switch checked={data.is_published} onCheckedChange={(checked) => setData('is_published', checked)} />
                                <span className="text-ink text-sm font-medium">{data.is_published ? 'Live on the website' : 'Hidden'}</span>
                            </label>
                            {!creating && service.is_published && (
                                <a
                                    href={service.path}
                                    target="_blank"
                                    rel="noopener"
                                    className="text-teal-deep mt-3 inline-flex items-center gap-1.5 text-sm font-semibold"
                                >
                                    View on site
                                    <ExternalLink className="size-3.5" />
                                </a>
                            )}
                            <Button type="submit" disabled={processing || (!creating && !isDirty)} className="mt-5 h-11 w-full rounded-full">
                                {processing && <LoaderCircle className="animate-spin" />}
                                {creating ? 'Create service' : 'Save changes'}
                            </Button>
                            <p className="text-ink-soft mt-2 text-center text-xs">Ctrl / ⌘ + S</p>
                            {!creating && auth.can.deleteContent && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={destroy}
                                    className="mt-3 w-full rounded-full text-red-700 hover:text-red-800"
                                >
                                    <Trash2 />
                                    Delete service
                                </Button>
                            )}
                        </section>

                        <section className="border-line bg-paper rounded-[1.5rem] border p-6">
                            <h2 className="font-display text-ink text-xl">Search & sharing</h2>
                            <div className="mt-4">
                                <SeoFields
                                    path={`/${data.slug}`}
                                    title={data.seo_title}
                                    description={data.meta_description}
                                    fallbackTitle={`${data.heading || 'Service'} | Maidora Cleaning Services`}
                                    fallbackDescription={truncate(data.summary, 155)}
                                    onChange={(field, value) => setData(field, value)}
                                    errors={{ seo_title: errors.seo_title, meta_description: errors.meta_description }}
                                />
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </AppLayout>
    );
}
