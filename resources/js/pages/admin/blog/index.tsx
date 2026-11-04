import { PageHeader } from '@/components/admin/page-header';
import { Sparkle } from '@/components/site/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Plus, Search, Star, Tags } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type PostState = 'draft' | 'scheduled' | 'published';

interface PostRow {
    id: number;
    title: string;
    path: string;
    state: PostState;
    published_at: string | null;
    category: string | null;
    thumb: string | null;
    is_featured: boolean;
    updated_at: string | null;
}

interface BlogIndexProps {
    posts: { data: PostRow[]; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null; total: number };
    filters: { state: PostState | null; category: number | null; search: string };
    categories: { id: number; name: string }[];
    counts: Record<'all' | PostState, number>;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Blog', href: '/admin/blog' }];

const STATE_LABELS: Record<PostState, string> = { draft: 'Draft', scheduled: 'Scheduled', published: 'Published' };

const STATE_STYLES: Record<PostState, string> = {
    draft: 'bg-sand text-ink',
    scheduled: 'bg-amber-100 text-amber-900',
    published: 'bg-mint text-teal-deep',
};

const dateFormat = new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Australia/Adelaide' });

export default function BlogIndex({ posts, filters, categories, counts }: BlogIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const first = useRef(true);

    const visit = (next: Partial<BlogIndexProps['filters']>) => {
        const query = { ...filters, ...next };
        router.get(
            route('admin.blog.index'),
            { state: query.state ?? undefined, category: query.category ?? undefined, search: query.search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    // Search as the owner types, once they pause.
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const timer = window.setTimeout(() => visit({ search }), 350);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const tabs: { key: PostState | null; label: string; count: number }[] = [
        { key: null, label: 'All', count: counts.all },
        { key: 'draft', label: 'Drafts', count: counts.draft },
        { key: 'scheduled', label: 'Scheduled', count: counts.scheduled },
        { key: 'published', label: 'Published', count: counts.published },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Blog" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Content"
                    title="Blog"
                    description="Articles for the website’s blog. Drafts stay private; a future date schedules an article."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" className="h-11 rounded-full px-5">
                                <Link href={route('admin.blog.categories.index')}>
                                    <Tags />
                                    Categories
                                </Link>
                            </Button>
                            <Button asChild className="h-11 rounded-full px-6">
                                <Link href={route('admin.blog.create')}>
                                    <Plus />
                                    New article
                                </Link>
                            </Button>
                        </div>
                    }
                />

                <div className="mt-8 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <nav aria-label="Filter by status" className="flex flex-wrap gap-1.5">
                        {tabs.map((tab) => (
                            <button
                                key={tab.label}
                                type="button"
                                aria-pressed={filters.state === tab.key}
                                onClick={() => visit({ state: tab.key })}
                                className={cn(
                                    'inline-flex h-9 cursor-pointer items-center gap-2 rounded-full px-4 text-sm font-medium transition-colors',
                                    filters.state === tab.key ? 'bg-teal-deep text-white' : 'text-ink hover:bg-paper',
                                )}
                            >
                                {tab.label}
                                <span className={cn('text-xs tabular-nums', filters.state === tab.key ? 'text-white/80' : 'text-ink-soft')}>
                                    {tab.count}
                                </span>
                            </button>
                        ))}
                    </nav>
                    <div className="flex flex-wrap gap-2">
                        <label className="relative">
                            <span className="sr-only">Search articles</span>
                            <Search
                                aria-hidden="true"
                                className="text-ink-soft pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                            />
                            <Input
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search titles"
                                className="w-56 pl-9"
                            />
                        </label>
                        {categories.length > 0 && (
                            <label>
                                <span className="sr-only">Category</span>
                                <select
                                    value={filters.category ?? ''}
                                    onChange={(event) => visit({ category: event.target.value ? Number(event.target.value) : null })}
                                    className="border-input bg-paper text-ink h-10 rounded-md border px-3 text-sm"
                                >
                                    <option value="">All categories</option>
                                    {categories.map((category) => (
                                        <option key={category.id} value={category.id}>
                                            {category.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                    </div>
                </div>

                {posts.data.length === 0 ? (
                    <div className="border-line bg-paper mt-6 flex flex-col items-center rounded-[1.5rem] border px-6 py-16 text-center">
                        <Sparkle className="text-teal size-8" />
                        <h2 className="font-display text-ink mt-4 text-2xl">{counts.all === 0 ? 'No articles yet' : 'No articles match'}</h2>
                        {counts.all === 0 && (
                            <Button asChild className="mt-6 rounded-full px-6">
                                <Link href={route('admin.blog.create')}>Write your first article</Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <ul className="border-line bg-paper divide-line mt-6 divide-y rounded-[1.5rem] border p-2 sm:p-3">
                        {posts.data.map((post) => (
                            <li key={post.id} className="flex items-center gap-3 px-2 py-3 sm:gap-4">
                                {post.thumb ? (
                                    <img src={post.thumb} alt="" className="h-14 w-20 shrink-0 rounded-xl object-cover" />
                                ) : (
                                    <span className="bg-mint h-14 w-20 shrink-0 rounded-xl" />
                                )}
                                <div className="min-w-0 flex-1">
                                    <Link
                                        href={route('admin.blog.edit', post.id)}
                                        className="font-display text-ink hover:text-teal-deep block truncate text-lg"
                                    >
                                        {post.title}
                                    </Link>
                                    <p className="text-ink-soft truncate text-sm">
                                        {post.category ?? 'No category'}
                                        {post.published_at && post.state !== 'draft' && <> · {dateFormat.format(new Date(post.published_at))}</>}
                                    </p>
                                </div>
                                {post.is_featured && <Star aria-label="Featured" className="size-4 shrink-0 fill-amber-400 text-amber-500" />}
                                <span className={cn('shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold', STATE_STYLES[post.state])}>
                                    {STATE_LABELS[post.state]}
                                </span>
                                {post.state === 'published' && (
                                    <a
                                        href={post.path}
                                        target="_blank"
                                        rel="noopener"
                                        className="text-ink-soft hover:text-teal-deep hidden p-1 sm:block"
                                        aria-label={`View ${post.title} on the website`}
                                    >
                                        <ExternalLink className="size-4" />
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {posts.last_page > 1 && (
                    <nav aria-label="Pages" className="mt-6 flex items-center justify-between text-sm">
                        {posts.prev_page_url ? (
                            <Link href={posts.prev_page_url} preserveScroll className="text-teal-deep font-semibold hover:underline">
                                ← Newer
                            </Link>
                        ) : (
                            <span />
                        )}
                        <span className="text-ink-soft">
                            Page {posts.current_page} of {posts.last_page}
                        </span>
                        {posts.next_page_url ? (
                            <Link href={posts.next_page_url} preserveScroll className="text-teal-deep font-semibold hover:underline">
                                Older →
                            </Link>
                        ) : (
                            <span />
                        )}
                    </nav>
                )}
            </div>
        </AppLayout>
    );
}
