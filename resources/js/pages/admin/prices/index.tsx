import { Field } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { DragHandle, SortableList } from '@/components/admin/sortable';
import { Sparkle } from '@/components/site/ui';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';
import { toast } from 'sonner';

interface PriceSettings {
    public: boolean;
    weekly_discount: number;
    fortnightly_discount: number;
}

interface ExtraRow {
    id: number;
    name: string;
    description: string | null;
    unit: string | null;
    is_published: boolean;
    /** Added to the booked time and charged at the service's hourly rate. */
    duration_minutes: number;
}

interface ServicePrice {
    id: number;
    title: string;
    is_published: boolean;
    /** Dollars; null without an hourly rate. */
    hourly_rate: number | null;
    min_minutes: number | null;
    /** The price for the minimum hours (its own, or minimum × rate). */
    price_from: number | null;
    booking_fee: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Prices', href: '/admin/prices' }];

const money = (dollars: number | null) =>
    dollars === null
        ? '—'
        : new Intl.NumberFormat('en-AU', { style: 'currency', currency: 'AUD', minimumFractionDigits: dollars % 1 ? 2 : 0 }).format(dollars);

/** "2 h", "2.5 h". */
const hours = (minutes: number | null) => (minutes === null ? '—' : `${minutes / 60} h`);

function SettingsCard({ settings, anyPriced }: { settings: PriceSettings; anyPriced: boolean }) {
    const { auth } = usePage<SharedData>().props;
    const canEdit = auth.can.manageSettings;
    const { data, setData, put, processing, errors, isDirty } = useForm({
        public: settings.public,
        weekly_discount: String(settings.weekly_discount),
        fortnightly_discount: String(settings.fortnightly_discount),
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('admin.prices.settings'), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="border-line bg-paper rounded-[1.5rem] border p-6 sm:p-7">
            <h2 className="font-display text-ink text-2xl">On the website</h2>
            {!canEdit && <p className="text-ink-soft mt-1 text-sm">Only the owner can change these settings.</p>}
            <label className="mt-5 flex items-start gap-3">
                <Switch checked={data.public} onCheckedChange={(checked) => setData('public', checked)} disabled={!canEdit} className="mt-0.5" />
                <span>
                    <span className="text-ink block text-sm font-medium">Show prices</span>
                    <span className="text-ink-soft block text-sm">
                        Prices on service cards, the Prices page estimator and online booking. Cards show each service’s lowest price for its minimum
                        hours, weekly discount included. Off, the website invites visitors to request a quote instead.
                    </span>
                </span>
            </label>
            {data.public && !anyPriced && (
                <p className="bg-sand text-ink mt-4 rounded-xl px-4 py-2.5 text-sm">No service has an hourly rate yet, so no amounts will show.</p>
            )}

            <div className="mt-6 grid gap-5 sm:grid-cols-2">
                <Field id="weekly_discount" label="Weekly discount" error={errors.weekly_discount} hint="Percent off recurring weekly visits.">
                    <div className="relative">
                        <Input
                            id="weekly_discount"
                            inputMode="numeric"
                            disabled={!canEdit}
                            value={data.weekly_discount}
                            onChange={(event) => setData('weekly_discount', event.target.value.replace(/\D/g, '').slice(0, 2))}
                            className="pr-8"
                        />
                        <span aria-hidden="true" className="text-ink-soft absolute top-1/2 right-3 -translate-y-1/2 text-sm">
                            %
                        </span>
                    </div>
                </Field>
                <Field
                    id="fortnightly_discount"
                    label="Fortnightly discount"
                    error={errors.fortnightly_discount}
                    hint="Percent off fortnightly visits."
                >
                    <div className="relative">
                        <Input
                            id="fortnightly_discount"
                            inputMode="numeric"
                            disabled={!canEdit}
                            value={data.fortnightly_discount}
                            onChange={(event) => setData('fortnightly_discount', event.target.value.replace(/\D/g, '').slice(0, 2))}
                            className="pr-8"
                        />
                        <span aria-hidden="true" className="text-ink-soft absolute top-1/2 right-3 -translate-y-1/2 text-sm">
                            %
                        </span>
                    </div>
                </Field>
            </div>

            <Button type="submit" disabled={processing || !isDirty || !canEdit} className="mt-6 rounded-full px-6">
                {processing && <LoaderCircle className="animate-spin" />}
                Save
            </Button>
        </form>
    );
}

function ExtraDialog({ extra, open, onOpenChange }: { extra: ExtraRow | null; open: boolean; onOpenChange: (open: boolean) => void }) {
    const { auth } = usePage<SharedData>().props;
    const blank = (row: ExtraRow | null) => ({
        name: row?.name ?? '',
        description: row?.description ?? '',
        unit: row?.unit ?? '',
        is_published: row?.is_published ?? true,
        duration_minutes: row ? String(row.duration_minutes) : '0',
    });
    const { data, setData, post, put, processing, errors, clearErrors } = useForm(blank(extra));

    useEffect(() => {
        if (!open) return;
        clearErrors();
        setData(blank(extra));
        // Only when the dialog opens for a (possibly different) extra.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, extra?.id]);

    const close = () => onOpenChange(false);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: close };
        if (extra) put(route('admin.prices.extras.update', extra.id), options);
        else post(route('admin.prices.extras.store'), options);
    };

    const destroy = () => {
        if (!extra || !window.confirm('Delete this extra?')) return;
        router.delete(route('admin.prices.extras.destroy', extra.id), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">{extra ? 'Edit extra' : 'Add extra'}</DialogTitle>
                    <DialogDescription>
                        Something visitors can add to a clean. Its time is added to the booking and charged at the service’s hourly rate.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <Field id="extra-name" label="Name" error={errors.name} counter={{ value: data.name, max: 80 }}>
                        <Input id="extra-name" value={data.name} onChange={(event) => setData('name', event.target.value)} required />
                    </Field>
                    <Field id="extra-description" label="Description" error={errors.description} counter={{ value: data.description, max: 200 }}>
                        <Input id="extra-description" value={data.description} onChange={(event) => setData('description', event.target.value)} />
                    </Field>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field
                            id="extra-minutes"
                            label="Extra time"
                            error={errors.duration_minutes}
                            hint="Minutes added to the booking, in steps of 15. They’re charged at the hourly rate."
                        >
                            <div className="relative">
                                <Input
                                    id="extra-minutes"
                                    inputMode="numeric"
                                    value={data.duration_minutes}
                                    onChange={(event) => setData('duration_minutes', event.target.value.replace(/\D/g, '').slice(0, 3))}
                                    className="pr-12"
                                />
                                <span aria-hidden="true" className="text-ink-soft absolute top-1/2 right-3 -translate-y-1/2 text-sm">
                                    min
                                </span>
                            </div>
                        </Field>
                        <Field id="extra-unit" label="Unit" error={errors.unit} hint="e.g. per oven, per window">
                            <Input id="extra-unit" value={data.unit} onChange={(event) => setData('unit', event.target.value)} />
                        </Field>
                    </div>
                    <label className="flex items-center gap-3">
                        <Switch checked={data.is_published} onCheckedChange={(checked) => setData('is_published', checked)} />
                        <span className="text-ink text-sm font-medium">Show on the Prices page</span>
                    </label>
                    <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
                        {extra && auth.can.deleteContent ? (
                            <Button type="button" variant="ghost" onClick={destroy} className="rounded-full text-red-700 hover:text-red-800">
                                <Trash2 />
                                Delete
                            </Button>
                        ) : (
                            <span />
                        )}
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            {extra ? 'Save extra' : 'Add extra'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function PricesIndex({ settings, extras, services }: { settings: PriceSettings; extras: ExtraRow[]; services: ServicePrice[] }) {
    const [rows, setRows] = useState(extras);
    const [editing, setEditing] = useState<ExtraRow | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);

    useEffect(() => setRows(extras), [extras]);

    const reorder = (ids: number[]) => {
        setRows(ids.map((id) => rows.find((row) => row.id === id)!));
        router.put(
            route('admin.prices.extras.reorder'),
            { ids },
            {
                preserveScroll: true,
                preserveState: true,
                onError: () => {
                    setRows(extras);
                    toast.error('The new order could not be saved. Please try again.');
                },
            },
        );
    };

    const open = (extra: ExtraRow | null) => {
        setEditing(extra);
        setDialogOpen(true);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Prices" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Content"
                    title="Prices"
                    description="Hourly rates, discounts and extras. Online bookings are priced from them when they’re made."
                />

                <div className="mt-8 grid gap-6 lg:grid-cols-5">
                    <div className="lg:col-span-2">
                        <SettingsCard settings={settings} anyPriced={services.some((service) => service.hourly_rate !== null)} />
                    </div>

                    <section className="border-line bg-paper rounded-[1.5rem] border p-6 sm:p-7 lg:col-span-3">
                        <h2 className="font-display text-ink text-2xl">Hourly rates</h2>
                        <p className="text-ink-soft mt-1 text-sm">Per cleaner-hour, set on each service under Pricing.</p>
                        <div className="mt-5 overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-ink-soft text-xs tracking-[0.12em] whitespace-nowrap uppercase">
                                    <tr>
                                        <th className="py-2 pr-3 font-semibold">Service</th>
                                        <th className="px-3 py-2 font-semibold">Per hour</th>
                                        <th className="px-3 py-2 font-semibold">Minimum</th>
                                        <th className="px-3 py-2 font-semibold">For the minimum</th>
                                        <th className="px-3 py-2 font-semibold">Booking fee</th>
                                        <th className="py-2 pl-3">
                                            <span className="sr-only">Edit</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-line divide-y">
                                    {services.map((service) => (
                                        <tr key={service.id}>
                                            <td className="text-ink py-3 pr-3 font-medium">
                                                {service.title}
                                                {!service.is_published && <span className="text-ink-soft ml-2 text-xs">(hidden)</span>}
                                            </td>
                                            <td className="px-3 py-3">{money(service.hourly_rate)}</td>
                                            <td className="px-3 py-3">{hours(service.min_minutes)}</td>
                                            <td className="px-3 py-3">{money(service.price_from)}</td>
                                            <td className="px-3 py-3">{service.booking_fee > 0 ? money(service.booking_fee) : '—'}</td>
                                            <td className="py-3 pl-3 text-right">
                                                <Link
                                                    href={`/admin/services/${service.id}/edit`}
                                                    className="text-teal-deep font-semibold hover:underline"
                                                    aria-label={`Edit prices for ${service.title}`}
                                                >
                                                    Edit
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <section className="mt-6">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="font-display text-ink text-2xl">Extras</h2>
                            <p className="text-ink-soft mt-1 text-sm">Add-ons listed on the Prices page, in this order. Drag to reorder.</p>
                        </div>
                        <Button type="button" className="h-11 rounded-full px-6" onClick={() => open(null)}>
                            <Plus />
                            Add extra
                        </Button>
                    </div>

                    <div className="border-line bg-paper mt-4 rounded-[1.5rem] border p-2 sm:p-3">
                        {rows.length === 0 ? (
                            <div className="flex flex-col items-center px-6 py-14 text-center">
                                <Sparkle className="text-teal size-7" />
                                <p className="text-ink-soft mt-3">No extras yet. Add things like inside the oven or windows.</p>
                            </div>
                        ) : (
                            <SortableList
                                items={rows}
                                onReorder={reorder}
                                className="divide-line divide-y"
                                renderItem={(extra, handle) => (
                                    <div className="flex items-center gap-3 px-2 py-4">
                                        <DragHandle {...handle} />
                                        <div className="min-w-0 flex-1">
                                            <button
                                                type="button"
                                                onClick={() => open(extra)}
                                                className="font-display text-ink hover:text-teal-deep text-left text-lg leading-snug"
                                            >
                                                {extra.name}
                                            </button>
                                            <p className="text-ink-soft text-sm">
                                                {extra.duration_minutes > 0 ? `+${extra.duration_minutes} min` : 'No extra time'}
                                                {extra.unit && ` ${extra.unit}`}
                                                {!extra.is_published && (
                                                    <span className="bg-sand text-ink ml-2 rounded-full px-2 py-0.5 text-[0.7rem] font-semibold">
                                                        Hidden
                                                    </span>
                                                )}
                                            </p>
                                        </div>
                                        <Button type="button" variant="ghost" size="sm" onClick={() => open(extra)} aria-label={`Edit ${extra.name}`}>
                                            <Pencil />
                                        </Button>
                                    </div>
                                )}
                            />
                        )}
                    </div>
                </section>
            </div>

            <ExtraDialog extra={editing} open={dialogOpen} onOpenChange={setDialogOpen} />
        </AppLayout>
    );
}
