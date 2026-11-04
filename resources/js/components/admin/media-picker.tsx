import { Sparkle } from '@/components/site/ui';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { getJson, postForm, ValidationError } from '@/lib/http';
import { cn } from '@/lib/utils';
import { type LibraryAsset } from '@/types/media';
import { Link } from '@inertiajs/react';
import { LoaderCircle, Upload } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type Page = { data: LibraryAsset[]; next_page_url: string | null };

/** Choose (or upload) a library image. Images without alt text can't be chosen. */
export function MediaPicker({
    open,
    onOpenChange,
    onSelect,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSelect: (asset: LibraryAsset) => void;
}) {
    const [search, setSearch] = useState('');
    const [assets, setAssets] = useState<LibraryAsset[]>([]);
    const [next, setNext] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [needsAlt, setNeedsAlt] = useState<number | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!open) return;
        const timer = window.setTimeout(() => {
            setLoading(true);
            getJson<Page>(route('admin.media.picker', search ? { search } : {}))
                .then((page) => {
                    setAssets(page.data);
                    setNext(page.next_page_url);
                })
                .catch(() => setError('Could not load the media library.'))
                .finally(() => setLoading(false));
        }, 300);

        return () => window.clearTimeout(timer);
    }, [open, search]);

    const loadMore = () => {
        if (!next) return;
        setLoading(true);
        getJson<Page>(next)
            .then((page) => {
                setAssets((current) => [...current, ...page.data]);
                setNext(page.next_page_url);
            })
            .finally(() => setLoading(false));
    };

    const upload = (files: FileList | null) => {
        if (!files?.length) return;
        const body = new FormData();
        Array.from(files).forEach((file) => body.append('files[]', file));
        setUploading(true);
        setError(null);
        postForm<{ data: LibraryAsset[] }>(route('admin.media.store'), body)
            .then((result) => setAssets((current) => [...result.data, ...current]))
            .catch((reason) => setError(reason instanceof ValidationError ? reason.message : 'Upload failed. Please try again.'))
            .finally(() => {
                setUploading(false);
                if (fileInput.current) fileInput.current.value = '';
            });
    };

    const choose = (asset: LibraryAsset) => {
        if (!asset.alt) {
            setNeedsAlt(asset.id);
            return;
        }
        onSelect(asset);
        onOpenChange(false);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Choose an image</DialogTitle>
                    <DialogDescription>Pick a photo from the library or upload new ones.</DialogDescription>
                </DialogHeader>

                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search by title or description…"
                        className="flex-1"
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
                    <Button type="button" variant="outline" onClick={() => fileInput.current?.click()} disabled={uploading}>
                        {uploading ? <LoaderCircle className="animate-spin" /> : <Upload />}
                        Upload
                    </Button>
                </div>
                {error && <p className="text-sm text-red-700">{error}</p>}

                {assets.length === 0 && !loading ? (
                    <div className="border-line flex flex-col items-center rounded-2xl border border-dashed py-12 text-center">
                        <Sparkle className="text-teal size-6" />
                        <p className="text-ink-soft mt-3 text-sm">
                            {search ? 'No images match your search.' : 'The library is empty. Upload your first photos.'}
                        </p>
                    </div>
                ) : (
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {assets.map((asset) => (
                            <li key={asset.id}>
                                <button
                                    type="button"
                                    onClick={() => choose(asset)}
                                    className={cn(
                                        'group focus-visible:ring-teal block w-full overflow-hidden rounded-xl border text-left focus-visible:ring-2 focus-visible:outline-none',
                                        needsAlt === asset.id ? 'border-red-400' : 'border-line hover:border-teal/60',
                                    )}
                                >
                                    <img
                                        src={asset.thumb}
                                        alt={asset.alt}
                                        style={{ objectPosition: `${asset.focal.x}% ${asset.focal.y}%` }}
                                        className="aspect-[4/3] w-full object-cover transition-transform duration-300 group-hover:scale-[1.03]"
                                    />
                                    <span className="text-ink block truncate px-2 py-1.5 text-xs">{asset.title || 'Untitled'}</span>
                                </button>
                                {needsAlt === asset.id && (
                                    <p className="mt-1 text-xs text-red-700">
                                        Add alt text first in the{' '}
                                        <Link href={route('admin.media.index')} className="underline">
                                            Media library
                                        </Link>
                                        .
                                    </p>
                                )}
                                {!asset.alt && needsAlt !== asset.id && <p className="text-ink-soft mt-1 text-xs">Alt text missing</p>}
                            </li>
                        ))}
                    </ul>
                )}

                {(loading || next) && (
                    <div className="flex justify-center">
                        <Button type="button" variant="ghost" onClick={loadMore} disabled={loading}>
                            {loading && <LoaderCircle className="animate-spin" />}
                            {loading ? 'Loading…' : 'Load more'}
                        </Button>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
