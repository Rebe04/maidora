import { PageHeader } from '@/components/admin/page-header';
import { DragHandle, SortableList } from '@/components/admin/sortable';
import { SERVICE_ICONS } from '@/components/site/service-icons';
import { Sparkle } from '@/components/site/ui';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type ServiceIconName } from '@/types/site';
import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

interface ServiceRow {
    id: number;
    title: string;
    slug: string;
    path: string;
    tag: string;
    icon: ServiceIconName;
    is_published: boolean;
    thumb: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Services', href: '/admin/services' }];

export default function ServicesIndex({ services }: { services: ServiceRow[] }) {
    const [rows, setRows] = useState(services);
    useEffect(() => setRows(services), [services]);

    // Optimistic updates; on failure, fall back to what the server last sent.
    const rollback = () => {
        setRows(services);
        toast.error('That change could not be saved. Please try again.');
    };

    const reorder = (ids: number[]) => {
        setRows(ids.map((id) => rows.find((row) => row.id === id)!));
        router.put(route('admin.services.reorder'), { ids }, { preserveScroll: true, preserveState: true, onError: rollback });
    };

    const togglePublished = (row: ServiceRow, isPublished: boolean) => {
        setRows((current) => current.map((item) => (item.id === row.id ? { ...item, is_published: isPublished } : item)));
        router.patch(
            route('admin.services.publish', row.id),
            { is_published: isPublished },
            { preserveScroll: true, preserveState: true, onError: rollback },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Services" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Content"
                    title="Services"
                    description="What you offer, in the order it appears on the website. Drag to reorder."
                    actions={
                        <Button asChild className="h-11 rounded-full px-6">
                            <Link href={route('admin.services.create')}>
                                <Plus />
                                New service
                            </Link>
                        </Button>
                    }
                />

                {rows.length === 0 ? (
                    <div className="border-line bg-paper mt-8 flex flex-col items-center rounded-[1.5rem] border px-6 py-16 text-center">
                        <Sparkle className="text-teal size-8" />
                        <h2 className="font-display text-ink mt-4 text-2xl">No services yet</h2>
                        <Button asChild className="mt-6 rounded-full px-6">
                            <Link href={route('admin.services.create')}>Add your first service</Link>
                        </Button>
                    </div>
                ) : (
                    <div className="border-line bg-paper mt-8 rounded-[1.5rem] border p-2 sm:p-3">
                        <SortableList
                            items={rows}
                            onReorder={reorder}
                            className="divide-line divide-y"
                            renderItem={(row, handle) => {
                                const Icon = SERVICE_ICONS[row.icon];

                                return (
                                    <div className="flex items-center gap-3 px-2 py-3 sm:gap-4">
                                        <DragHandle {...handle} />
                                        {row.thumb ? (
                                            <img src={row.thumb} alt="" className="size-14 shrink-0 rounded-xl object-cover" />
                                        ) : (
                                            <span className="bg-mint text-teal-deep flex size-14 shrink-0 items-center justify-center rounded-xl">
                                                <Icon className="size-5" strokeWidth={1.75} />
                                            </span>
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <Link
                                                href={route('admin.services.edit', row.id)}
                                                className="font-display text-ink hover:text-teal-deep block truncate text-lg"
                                            >
                                                {row.title}
                                            </Link>
                                            <p className="text-ink-soft truncate text-sm">
                                                {row.tag} · <span className="font-mono text-xs">{row.path}</span>
                                            </p>
                                        </div>
                                        <label className="text-ink-soft hidden items-center gap-2 text-sm sm:flex">
                                            <Switch
                                                checked={row.is_published}
                                                onCheckedChange={(checked) => togglePublished(row, checked)}
                                                aria-label={`Publish ${row.title}`}
                                            />
                                            {row.is_published ? 'Live' : 'Hidden'}
                                        </label>
                                        <Switch
                                            className="sm:hidden"
                                            checked={row.is_published}
                                            onCheckedChange={(checked) => togglePublished(row, checked)}
                                            aria-label={`Publish ${row.title}`}
                                        />
                                        {row.is_published && (
                                            <a
                                                href={row.path}
                                                target="_blank"
                                                rel="noopener"
                                                className="text-ink-soft hover:text-teal-deep hidden p-1 sm:block"
                                                aria-label={`View ${row.title} on the website`}
                                            >
                                                <ExternalLink className="size-4" />
                                            </a>
                                        )}
                                    </div>
                                );
                            }}
                        />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
