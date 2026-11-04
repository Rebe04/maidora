import { Field } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, MapPin, Plus, Search, Trash2 } from 'lucide-react';
import { AnimatePresence, m } from 'motion/react';
import { type FormEventHandler, useRef, useState } from 'react';

type RegionValue = 'north' | 'east' | 'south' | 'west' | 'central';

interface Area {
    id: number;
    suburb: string;
    postcode: string;
    region: RegionValue;
    is_serviced: boolean;
}

interface RegionGroup {
    value: RegionValue;
    label: string;
    areas: Area[];
}

type AreaForm = { suburb: string; postcode: string; region: RegionValue; is_serviced: boolean };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Service areas', href: '/admin/service-areas' }];

function RegionSelect({
    id,
    regions,
    value,
    onChange,
}: {
    id: string;
    regions: RegionGroup[];
    value: RegionValue;
    onChange: (value: RegionValue) => void;
}) {
    return (
        <Select value={value} onValueChange={(next) => onChange(next as RegionValue)}>
            <SelectTrigger id={id} className="w-full">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {regions.map((region) => (
                    <SelectItem key={region.value} value={region.value}>
                        {region.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function EditAreaDialog({ area, regions, onClose }: { area: Area; regions: RegionGroup[]; onClose: () => void }) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, put, processing, errors } = useForm<AreaForm>({
        suburb: area.suburb,
        postcode: area.postcode,
        region: area.region,
        is_serviced: area.is_serviced,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('admin.areas.update', area.id), { preserveScroll: true, onSuccess: onClose });
    };

    const destroy = () => {
        if (!window.confirm(`Remove ${area.suburb} from the list?`)) return;
        router.delete(route('admin.areas.destroy', area.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <div className="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <Field id="edit-suburb" label="Suburb" error={errors.suburb}>
                    <Input id="edit-suburb" value={data.suburb} onChange={(event) => setData('suburb', event.target.value)} required />
                </Field>
                <Field id="edit-postcode" label="Postcode" error={errors.postcode}>
                    <Input
                        id="edit-postcode"
                        inputMode="numeric"
                        maxLength={4}
                        value={data.postcode}
                        onChange={(event) => setData('postcode', event.target.value)}
                        required
                    />
                </Field>
            </div>
            <Field id="edit-region" label="Region" error={errors.region}>
                <RegionSelect id="edit-region" regions={regions} value={data.region} onChange={(region) => setData('region', region)} />
            </Field>
            <label className="flex items-center gap-3">
                <Switch checked={data.is_serviced} onCheckedChange={(checked) => setData('is_serviced', checked)} />
                <span className="text-ink text-sm font-medium">We currently service this suburb</span>
            </label>
            <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
                {auth.can.deleteContent ? (
                    <Button type="button" variant="ghost" onClick={destroy} className="rounded-full text-red-700 hover:text-red-800">
                        <Trash2 />
                        Remove
                    </Button>
                ) : (
                    <span />
                )}
                <Button type="submit" disabled={processing} className="rounded-full px-6">
                    {processing && <LoaderCircle className="animate-spin" />}
                    Save
                </Button>
            </div>
        </form>
    );
}

export default function ServiceAreas({ regions }: { regions: RegionGroup[] }) {
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<Area | null>(null);
    // Kept separately so the dialog keeps its content while it animates closed.
    const [editOpen, setEditOpen] = useState(false);
    const openEditor = (area: Area) => {
        setEditing(area);
        setEditOpen(true);
    };
    const suburbInput = useRef<HTMLInputElement>(null);
    const { data, setData, post, processing, errors, reset } = useForm<AreaForm>({
        suburb: '',
        postcode: '',
        region: regions[0]?.value ?? 'east',
        is_serviced: true,
    });

    const add: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('admin.areas.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset('suburb', 'postcode');
                suburbInput.current?.focus();
            },
        });
    };

    const query = search.trim().toLowerCase();
    const matches = (area: Area) => !query || area.suburb.toLowerCase().includes(query) || area.postcode.startsWith(query);
    const total = regions.reduce((sum, region) => sum + region.areas.length, 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Service areas" />

            <div className="mx-auto w-full max-w-7xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Content"
                    title="Service areas"
                    description="Suburbs Maidora covers. Soon this list powers the suburb checker on the website."
                />

                <form
                    onSubmit={add}
                    className="border-line bg-paper mt-8 grid gap-4 rounded-[1.5rem] border p-5 sm:grid-cols-[1fr_8rem_12rem_auto] sm:items-end sm:p-6"
                >
                    <Field id="suburb" label="Suburb" error={errors.suburb}>
                        <Input
                            ref={suburbInput}
                            id="suburb"
                            value={data.suburb}
                            onChange={(event) => setData('suburb', event.target.value)}
                            placeholder="e.g. Norwood"
                            required
                        />
                    </Field>
                    <Field id="postcode" label="Postcode" error={errors.postcode}>
                        <Input
                            id="postcode"
                            inputMode="numeric"
                            maxLength={4}
                            value={data.postcode}
                            onChange={(event) => setData('postcode', event.target.value)}
                            placeholder="5067"
                            required
                        />
                    </Field>
                    <Field id="region" label="Region" error={errors.region}>
                        <RegionSelect id="region" regions={regions} value={data.region} onChange={(region) => setData('region', region)} />
                    </Field>
                    <Button type="submit" disabled={processing} className="h-10 rounded-full px-5">
                        {processing ? <LoaderCircle className="animate-spin" /> : <Plus />}
                        Add suburb
                    </Button>
                </form>

                <div className="mt-6 flex flex-wrap items-center justify-between gap-3">
                    <div className="relative w-full max-w-sm">
                        <Search className="text-ink-soft pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Find a suburb or postcode…"
                            className="pl-9"
                            aria-label="Find a suburb"
                        />
                    </div>
                    <p className="text-ink-soft text-sm">{total === 1 ? '1 suburb' : `${total} suburbs`}</p>
                </div>

                <div className="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                    {regions.map((region) => {
                        const areas = region.areas.filter(matches);

                        return (
                            <section key={region.value} className="border-line bg-paper rounded-[1.5rem] border p-5">
                                <h2 className="font-display text-ink flex items-baseline justify-between gap-2 text-lg">
                                    {region.label}
                                    <span className="text-ink-soft font-sans text-xs">{region.areas.length}</span>
                                </h2>
                                {areas.length === 0 ? (
                                    <p className="text-ink-soft mt-4 text-sm">{query ? 'No matches.' : 'No suburbs yet.'}</p>
                                ) : (
                                    <ul className="mt-4 flex flex-wrap gap-2">
                                        <AnimatePresence initial={false}>
                                            {areas.map((area) => (
                                                <m.li
                                                    key={area.id}
                                                    layout
                                                    initial={{ opacity: 0, scale: 0.9 }}
                                                    animate={{ opacity: 1, scale: 1 }}
                                                    exit={{ opacity: 0, scale: 0.9 }}
                                                >
                                                    <button
                                                        type="button"
                                                        onClick={() => openEditor(area)}
                                                        title={area.is_serviced ? undefined : 'Paused'}
                                                        className={cn(
                                                            'focus-visible:ring-teal inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                                            area.is_serviced
                                                                ? 'bg-mint text-teal-deep hover:bg-mint/70'
                                                                : 'bg-sand text-ink-soft line-through',
                                                        )}
                                                    >
                                                        <MapPin className="size-3.5 shrink-0" />
                                                        {area.suburb}
                                                        <span className="text-xs opacity-70">{area.postcode}</span>
                                                    </button>
                                                </m.li>
                                            ))}
                                        </AnimatePresence>
                                    </ul>
                                )}
                            </section>
                        );
                    })}
                </div>
            </div>

            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="font-display text-2xl">{editing?.suburb}</DialogTitle>
                        <DialogDescription>Edit the suburb or pause it while you can’t take bookings there.</DialogDescription>
                    </DialogHeader>
                    {editing && <EditAreaDialog key={editing.id} area={editing} regions={regions} onClose={() => setEditOpen(false)} />}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
