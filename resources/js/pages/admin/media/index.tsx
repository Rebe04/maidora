import { FocalPointPicker } from '@/components/admin/focal-point-picker';
import { Field } from '@/components/admin/form-section';
import { PageHeader } from '@/components/admin/page-header';
import { fadeUp, stagger } from '@/components/site/motion';
import { Sparkle } from '@/components/site/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { type LibraryAsset } from '@/types/media';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ImageUp, LoaderCircle, Replace, Search, Trash2, Upload } from 'lucide-react';
import { m } from 'motion/react';
import { type DragEvent, type FormEventHandler, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    next_page_url: string | null;
    prev_page_url: string | null;
    total: number;
}

interface MediaProps {
    assets: Paginated<LibraryAsset>;
    filters: { search: string };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Media library', href: '/admin/media' }];

/** Upload/replace errors arrive as page props keyed `files.0`, `file`…; show the first one. */
function toastFirstError(errors: Record<string, string>) {
    const message = Object.values(errors)[0];
    if (message) toast.error(message);
}

function AssetDetails({ asset, onClose }: { asset: LibraryAsset; onClose: () => void }) {
    const { auth } = usePage<SharedData>().props;
    const usages = asset.usageCount;
    const [replacing, setReplacing] = useState(false);
    const replaceInput = useRef<HTMLInputElement>(null);
    const { data, setData, put, processing, errors, isDirty } = useForm({
        title: asset.title ?? '',
        alt: asset.alt,
        focal_x: asset.focal.x,
        focal_y: asset.focal.y,
    });

    const save: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('admin.media.update', asset.id), { preserveScroll: true, preserveState: true });
    };

    const replace = (file: File | undefined) => {
        if (!file) return;
        router.post(
            route('admin.media.replace', asset.id),
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onStart: () => setReplacing(true),
                onError: toastFirstError,
                onFinish: () => {
                    setReplacing(false);
                    if (replaceInput.current) replaceInput.current.value = '';
                },
            },
        );
    };

    const destroy = () => {
        if (!window.confirm('Delete this image permanently?')) return;
        router.delete(route('admin.media.destroy', asset.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <form onSubmit={save} className="space-y-6 px-6 pb-8">
            <FocalPointPicker
                src={asset.url}
                value={{ x: data.focal_x, y: data.focal_y }}
                onChange={({ x, y }) => setData((current) => ({ ...current, focal_x: x, focal_y: y }))}
            />

            <div className="grid gap-5">
                <Field
                    id="alt"
                    label="Alt text"
                    error={errors.alt}
                    counter={{ value: data.alt, max: 200 }}
                    hint="Describe what the photo shows, e.g. “Freshly made bed with linen throw”."
                >
                    <Input id="alt" value={data.alt} onChange={(event) => setData('alt', event.target.value)} required />
                </Field>
                <Field id="title" label="Title" error={errors.title} hint="Only used to find the image in the library.">
                    <Input id="title" value={data.title} onChange={(event) => setData('title', event.target.value)} />
                </Field>
            </div>

            <p className="text-ink-soft text-xs">
                {asset.width} × {asset.height} px
            </p>

            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={processing || !isDirty} className="rounded-full px-5">
                    {processing && <LoaderCircle className="animate-spin" />}
                    Save
                </Button>
                <input
                    ref={replaceInput}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    tabIndex={-1}
                    aria-hidden="true"
                    onChange={(event) => replace(event.target.files?.[0])}
                />
                <Button type="button" variant="outline" className="rounded-full" onClick={() => replaceInput.current?.click()} disabled={replacing}>
                    {replacing ? <LoaderCircle className="animate-spin" /> : <Replace />}
                    Replace file
                </Button>
                {auth.can.deleteContent && (
                    <Button
                        type="button"
                        variant="ghost"
                        className="rounded-full text-red-700 hover:text-red-800"
                        onClick={destroy}
                        disabled={usages > 0}
                    >
                        <Trash2 />
                        Delete
                    </Button>
                )}
            </div>
            {usages > 0 && (
                <p className="text-ink-soft text-xs">Used in {usages === 1 ? 'one place' : `${usages} places`}, so it can’t be deleted.</p>
            )}
        </form>
    );
}

export default function MediaLibrary({ assets, filters }: MediaProps) {
    const [search, setSearch] = useState(filters.search);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [dragging, setDragging] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const selected = assets.data.find((asset) => asset.id === selectedId) ?? null;

    useEffect(() => {
        if (search === filters.search) return;
        const timer = window.setTimeout(() => {
            router.get(route('admin.media.index'), search ? { search } : {}, { preserveState: true, preserveScroll: true, replace: true });
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search, filters.search]);

    const upload = (files: FileList | null) => {
        if (!files?.length) return;
        router.post(
            route('admin.media.store'),
            { files: Array.from(files) },
            {
                forceFormData: true,
                preserveScroll: true,
                onProgress: (event) => setProgress(event?.percentage ?? null),
                onError: toastFirstError,
                onFinish: () => {
                    setProgress(null);
                    if (fileInput.current) fileInput.current.value = '';
                },
            },
        );
    };

    const onDrop = (event: DragEvent) => {
        event.preventDefault();
        setDragging(false);
        upload(event.dataTransfer.files);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Media library" />

            <div className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Content"
                    title="Media library"
                    description="Photos used across the website. Every image needs a short description (alt text) before it can be placed."
                    actions={
                        <Button type="button" className="h-11 rounded-full px-6" onClick={() => fileInput.current?.click()}>
                            <Upload />
                            Upload images
                        </Button>
                    }
                />
                <input
                    ref={fileInput}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    className="hidden"
                    tabIndex={-1}
                    aria-hidden="true"
                    onChange={(event) => upload(event.target.files)}
                />

                <div
                    onDragOver={(event) => {
                        event.preventDefault();
                        setDragging(true);
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={onDrop}
                    className={cn(
                        'mt-8 flex flex-col items-center justify-center rounded-[1.5rem] border-2 border-dashed px-6 py-8 text-center transition-colors',
                        dragging ? 'border-teal-deep bg-mint/60' : 'border-line bg-paper',
                    )}
                >
                    <ImageUp className="text-teal-deep size-6" />
                    <p className="text-ink mt-2 font-medium">Drop photos here to upload</p>
                    <p className="text-ink-soft text-sm">JPG, PNG or WebP · at least 800 px wide · up to 10 MB each</p>
                    {progress !== null && (
                        <div className="bg-line mt-4 h-1.5 w-full max-w-xs overflow-hidden rounded-full">
                            <div className="bg-teal-deep h-full transition-[width]" style={{ width: `${progress}%` }} />
                        </div>
                    )}
                </div>

                <div className="relative mt-6 max-w-sm">
                    <Search className="text-ink-soft pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search images…"
                        className="pl-9"
                        aria-label="Search images"
                    />
                </div>

                {assets.data.length === 0 ? (
                    <div className="border-line bg-paper mt-8 flex flex-col items-center rounded-[1.5rem] border px-6 py-16 text-center">
                        <Sparkle className="text-teal size-8" />
                        <h2 className="font-display text-ink mt-4 text-2xl">{filters.search ? 'No images found' : 'No photos yet'}</h2>
                        <p className="text-ink-soft mt-2 max-w-sm">
                            {filters.search ? 'Try a different search.' : 'Upload your first photos to start using them on the website.'}
                        </p>
                        {!filters.search && (
                            <Button type="button" className="mt-6 rounded-full px-6" onClick={() => fileInput.current?.click()}>
                                Upload your first photos
                            </Button>
                        )}
                    </div>
                ) : (
                    <m.ul
                        initial="hidden"
                        animate="visible"
                        variants={stagger(0.03)}
                        className="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4"
                    >
                        {assets.data.map((asset) => (
                            <m.li key={asset.id} variants={fadeUp}>
                                <button
                                    type="button"
                                    onClick={() => setSelectedId(asset.id)}
                                    className="group border-line bg-paper hover:border-teal/60 focus-visible:ring-teal block w-full overflow-hidden rounded-2xl border text-left transition-colors focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <div className="relative">
                                        <img
                                            src={asset.thumb}
                                            alt={asset.alt}
                                            loading="lazy"
                                            style={{ objectPosition: `${asset.focal.x}% ${asset.focal.y}%` }}
                                            className="aspect-[4/3] w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]"
                                        />
                                        <div className="absolute top-2 left-2 flex flex-wrap gap-1">
                                            {!asset.alt && (
                                                <span className="bg-sand text-ink rounded-full px-2 py-0.5 text-[0.7rem] font-semibold">
                                                    Alt text missing
                                                </span>
                                            )}
                                            {asset.usageCount > 0 && (
                                                <span className="bg-mint text-teal-deep rounded-full px-2 py-0.5 text-[0.7rem] font-semibold">
                                                    Used ×{asset.usageCount}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    <span className="text-ink block truncate px-3 py-2 text-sm">{asset.title || 'Untitled'}</span>
                                </button>
                            </m.li>
                        ))}
                    </m.ul>
                )}

                {assets.last_page > 1 && (
                    <nav className="mt-8 flex items-center justify-between" aria-label="Pagination">
                        <Button variant="outline" asChild={!!assets.prev_page_url} disabled={!assets.prev_page_url} className="rounded-full">
                            {assets.prev_page_url ? (
                                <Link href={assets.prev_page_url} preserveScroll>
                                    Previous
                                </Link>
                            ) : (
                                <span>Previous</span>
                            )}
                        </Button>
                        <span className="text-ink-soft text-sm">
                            Page {assets.current_page} of {assets.last_page}
                        </span>
                        <Button variant="outline" asChild={!!assets.next_page_url} disabled={!assets.next_page_url} className="rounded-full">
                            {assets.next_page_url ? (
                                <Link href={assets.next_page_url} preserveScroll>
                                    Next
                                </Link>
                            ) : (
                                <span>Next</span>
                            )}
                        </Button>
                    </nav>
                )}
            </div>

            <Sheet open={selected !== null} onOpenChange={(open) => !open && setSelectedId(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader className="px-6 pt-6">
                        <SheetTitle className="font-display text-2xl">Image details</SheetTitle>
                        <SheetDescription>Alt text, focal point and file.</SheetDescription>
                    </SheetHeader>
                    {selected && <AssetDetails key={selected.id} asset={selected} onClose={() => setSelectedId(null)} />}
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
