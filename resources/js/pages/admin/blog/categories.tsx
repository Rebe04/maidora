import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Pencil, Plus, Trash2, X } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

interface CategoryRow {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    path: string;
    posts_count: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Blog', href: '/admin/blog' },
    { title: 'Categories', href: '/admin/blog/categories' },
];

const slugify = (text: string) =>
    text
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 80);

/** Add or edit one category; the slug follows the name until it is edited by hand. */
function CategoryForm({ category, onDone }: { category: CategoryRow | null; onDone: () => void }) {
    const [slugTouched, setSlugTouched] = useState(category !== null);
    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: category?.name ?? '',
        slug: category?.slug ?? '',
        description: category?.description ?? '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setSlugTouched(false);
                onDone();
            },
        };
        if (category) put(route('admin.blog.categories.update', category.id), options);
        else post(route('admin.blog.categories.store'), options);
    };

    const id = category ? `category-${category.id}` : 'category-new';

    return (
        <form onSubmit={submit} className="grid gap-3 sm:grid-cols-[1fr_1fr] sm:items-start">
            <div>
                <label htmlFor={`${id}-name`} className="text-ink text-sm font-medium">
                    Name
                </label>
                <Input
                    id={`${id}-name`}
                    value={data.name}
                    maxLength={60}
                    onChange={(event) =>
                        setData((current) => ({
                            ...current,
                            name: event.target.value,
                            slug: slugTouched ? current.slug : slugify(event.target.value),
                        }))
                    }
                    className="mt-1.5"
                    required
                />
                {errors.name && <p className="mt-1 text-sm text-red-700">{errors.name}</p>}
            </div>
            <div>
                <label htmlFor={`${id}-slug`} className="text-ink text-sm font-medium">
                    Web address <span className="text-ink-soft font-normal">/blog/category/…</span>
                </label>
                <Input
                    id={`${id}-slug`}
                    value={data.slug}
                    maxLength={80}
                    onChange={(event) => {
                        setSlugTouched(true);
                        setData('slug', event.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''));
                    }}
                    className="mt-1.5"
                    required
                />
                {errors.slug && <p className="mt-1 text-sm text-red-700">{errors.slug}</p>}
            </div>
            <div className="sm:col-span-2">
                <label htmlFor={`${id}-description`} className="text-ink text-sm font-medium">
                    Description <span className="text-ink-soft font-normal">(optional, used for search engines)</span>
                </label>
                <Input
                    id={`${id}-description`}
                    value={data.description}
                    maxLength={300}
                    onChange={(event) => setData('description', event.target.value)}
                    className="mt-1.5"
                />
                {errors.description && <p className="mt-1 text-sm text-red-700">{errors.description}</p>}
            </div>
            <div className="flex gap-2 sm:col-span-2">
                <Button type="submit" disabled={processing} className="rounded-full px-5">
                    {processing ? <LoaderCircle className="animate-spin" /> : category ? null : <Plus />}
                    {category ? 'Save' : 'Add category'}
                </Button>
                {category && (
                    <Button type="button" variant="ghost" onClick={onDone} className="rounded-full">
                        <X />
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}

export default function Categories({ categories }: { categories: CategoryRow[] }) {
    const { auth } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<number | null>(null);

    const destroy = (category: CategoryRow) => {
        const note = category.posts_count > 0 ? ` Its ${category.posts_count} article(s) will stay, without a category.` : '';
        if (!window.confirm(`Delete “${category.name}”?${note}`)) return;
        router.delete(route('admin.blog.categories.destroy', category.id), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Blog categories" />

            <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Blog"
                    title="Categories"
                    description="Group articles by topic. Each category gets its own page, filtered on the blog."
                />

                <section className="border-line bg-paper mt-8 rounded-[1.5rem] border p-6">
                    <h2 className="font-display text-ink text-xl">New category</h2>
                    <div className="mt-4">
                        <CategoryForm category={null} onDone={() => undefined} />
                    </div>
                </section>

                {categories.length > 0 && (
                    <ul className="border-line bg-paper divide-line mt-6 divide-y rounded-[1.5rem] border">
                        {categories.map((category) => (
                            <li key={category.id} className="p-5">
                                {editing === category.id ? (
                                    <CategoryForm category={category} onDone={() => setEditing(null)} />
                                ) : (
                                    <div className="flex items-start gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-display text-ink text-lg">{category.name}</p>
                                            <p className="text-ink-soft text-sm">
                                                <span className="font-mono text-xs">{category.path}</span> · {category.posts_count} article
                                                {category.posts_count === 1 ? '' : 's'}
                                            </p>
                                            {category.description && <p className="text-ink-soft mt-1 text-sm">{category.description}</p>}
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => setEditing(category.id)}
                                            aria-label={`Edit ${category.name}`}
                                        >
                                            <Pencil />
                                        </Button>
                                        {auth.can.deleteContent && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => destroy(category)}
                                                aria-label={`Delete ${category.name}`}
                                                className="text-red-700 hover:text-red-800"
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
