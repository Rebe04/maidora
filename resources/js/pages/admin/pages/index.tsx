import { PageHeader } from '@/components/admin/page-header';
import { fadeUp, stagger } from '@/components/site/motion';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, ExternalLink, EyeOff } from 'lucide-react';
import { m } from 'motion/react';

interface PageRow {
    key: string;
    title: string;
    path: string;
    hasDraft: boolean;
    publishedAt: string | null;
    updatedAt: string | null;
    updatedBy: string | null;
    /** What still waits on the client's content. */
    pending: string[];
    canHide: boolean;
    /** Taken off the website (404, out of the menus) from its editor. */
    hidden: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pages', href: '/admin/pages' }];

const formatDate = (iso: string | null) =>
    iso ? new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(iso)) : null;

export default function PagesIndex({ pages }: { pages: PageRow[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pages" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Content"
                    title="Pages"
                    description="The text and photos of each page on the website. Changes stay in a draft until you publish them."
                />

                <m.ul initial="hidden" animate="visible" variants={stagger(0.05)} className="mt-8 grid gap-4 sm:grid-cols-2">
                    {pages.map((page) => {
                        const edited = formatDate(page.updatedAt);

                        return (
                            <m.li
                                key={page.key}
                                variants={fadeUp}
                                className="border-line bg-paper hover:border-teal/60 has-[a:focus-visible]:ring-teal relative flex flex-col rounded-[1.5rem] border p-6 transition-colors has-[a:focus-visible]:ring-2"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 className="font-display text-ink text-2xl">
                                            {/* The whole card opens the editor; the "view" link sits above the stretched link. */}
                                            <Link href={`/admin/pages/${page.key}`} className="after:absolute after:inset-0 after:rounded-[1.5rem]">
                                                {page.title}
                                            </Link>
                                        </h2>
                                        <p className="text-ink-soft mt-1 text-sm">{page.path}</p>
                                    </div>
                                    <span className="flex shrink-0 flex-col items-end gap-1.5">
                                        <span
                                            className={cn(
                                                'rounded-full px-3 py-1 text-xs font-semibold',
                                                page.hasDraft ? 'bg-sand text-ink' : 'bg-mint text-teal-deep',
                                            )}
                                        >
                                            {page.hasDraft ? 'Unpublished changes' : 'Published'}
                                        </span>
                                        {page.hidden && (
                                            <span className="bg-ink inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-semibold text-white">
                                                <EyeOff aria-hidden="true" className="size-3" />
                                                Hidden from the website
                                            </span>
                                        )}
                                    </span>
                                </div>

                                {page.pending.length > 0 && (
                                    <div className="bg-sand/70 text-ink mt-4 rounded-xl px-4 py-3 text-sm">
                                        <p className="font-semibold">Waiting for your content</p>
                                        <ul className="text-ink-soft mt-1 list-disc space-y-0.5 pl-5">
                                            {page.pending.map((item) => (
                                                <li key={item}>{item}</li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                <div className="text-ink-soft mt-auto flex items-center justify-between gap-3 pt-5 text-sm">
                                    <span>{edited ? `Edited ${edited}${page.updatedBy ? ` by ${page.updatedBy}` : ''}` : 'Not edited yet'}</span>
                                    <span className="flex items-center gap-3">
                                        <a
                                            href={page.path}
                                            target="_blank"
                                            rel="noopener"
                                            className="hover:text-teal-deep relative z-10 inline-flex items-center gap-1"
                                            aria-label={`View the ${page.title.toLowerCase()} page`}
                                        >
                                            <ExternalLink className="size-4" />
                                            View
                                        </a>
                                        <ArrowRight aria-hidden="true" className="text-teal-deep size-4" />
                                    </span>
                                </div>
                            </m.li>
                        );
                    })}
                </m.ul>
            </div>
        </AppLayout>
    );
}
