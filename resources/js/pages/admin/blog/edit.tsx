import { Field, FormSection } from '@/components/admin/form-section';
import { ImageField } from '@/components/admin/image-field';
import { PageHeader } from '@/components/admin/page-header';
import { SeoFields } from '@/components/admin/seo-fields';
import { PREVIEW_MESSAGE, PREVIEW_READY } from '@/components/site/preview';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useSaveShortcut } from '@/hooks/use-save-shortcut';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { type RichTextDoc } from '@/types/content';
import { type SiteImageData } from '@/types/media';
import { type PostArticle } from '@/types/site';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, Eye, LoaderCircle, Trash2 } from 'lucide-react';
import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState, type FormEventHandler } from 'react';

const RichTextField = lazy(() => import('@/components/admin/rich-text-field'));

type PostStatus = 'draft' | 'published';

interface EditablePost {
    id: number;
    slug: string;
    path: string;
    title: string;
    excerpt: string | null;
    body: RichTextDoc;
    cover: SiteImageData | null;
    category_id: number | null;
    status: PostStatus;
    /** `YYYY-MM-DDTHH:mm`, Adelaide time. */
    published_at: string | null;
    is_featured: boolean;
    seo_title: string | null;
    meta_description: string | null;
    state: 'draft' | 'scheduled' | 'published';
    images: Record<number, SiteImageData>;
}

interface PostEditProps {
    post: EditablePost | null;
    categories: { id: number; name: string; slug: string }[];
    reservedSlugs: string[];
    bodyMax: number;
}

type PostForm = {
    title: string;
    slug: string;
    excerpt: string;
    body: RichTextDoc;
    cover_image_id: number | null;
    category_id: number | null;
    status: PostStatus;
    published_at: string;
    is_featured: boolean;
    seo_title: string;
    meta_description: string;
};

const slugify = (text: string) =>
    text
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 120);

/** While typing: keep dashes so "deep-clean" can be typed key by key. */
const cleanSlugInput = (text: string) =>
    text
        .toLowerCase()
        .replace(/\s+/g, '-')
        .replace(/[^a-z0-9-]/g, '')
        .replace(/-{2,}/g, '-')
        .slice(0, 120);

/** The business's clock: the publish date is entered and saved in Adelaide time, wherever the editor is. */
const ADELAIDE = 'Australia/Adelaide';

/** Now in Adelaide as `YYYY-MM-DDTHH:mm`, comparable with a datetime-local value. */
function adelaideNow(): string {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            timeZone: ADELAIDE,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date())
            .map((part) => [part.type, part.value]),
    );

    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

/** A datetime-local value read as Adelaide time, as an ISO instant (for the preview's date). */
function adelaideIso(local: string): string {
    const offset = new Intl.DateTimeFormat('en-US', { timeZone: ADELAIDE, timeZoneName: 'longOffset' })
        .formatToParts(new Date(`${local}Z`))
        .find((part) => part.type === 'timeZoneName')
        ?.value.replace('GMT', '');

    return new Date(`${local}:00${offset || '+09:30'}`).toISOString();
}

const truncate = (text: string, max: number) => (text.length > max ? `${text.slice(0, max - 1).trimEnd()}…` : text);

/** Words in the body, for the preview's reading time (the server's count is the real one). */
function countWords(node: unknown): number {
    if (!node || typeof node !== 'object') return 0;
    const { text, content } = node as { text?: unknown; content?: unknown };
    const own = typeof text === 'string' ? (text.match(/[\p{L}\p{N}]+/gu)?.length ?? 0) : 0;

    return own + (Array.isArray(content) ? content.reduce((sum: number, child) => sum + countWords(child), 0) : 0);
}

/** Keyed by post so state like "slug edited by hand" resets after creating one. */
export default function PostEditPage(props: PostEditProps) {
    return <PostEdit key={props.post?.id ?? 'new'} {...props} />;
}

function PostEdit({ post, categories, reservedSlugs, bodyMax }: PostEditProps) {
    const { auth } = usePage<SharedData>().props;
    const creating = post === null;
    const [cover, setCover] = useState<SiteImageData | null>(post?.cover ?? null);
    const [slugTouched, setSlugTouched] = useState(!creating);
    const [previewOpen, setPreviewOpen] = useState(false);
    // Images in the body: the ones the server sent plus any inserted since.
    const [bodyImages, setBodyImages] = useState<Record<number, SiteImageData>>(post?.images ?? {});
    const iframe = useRef<HTMLIFrameElement>(null);

    const {
        data,
        setData,
        setDefaults,
        post: submitPost,
        put,
        processing,
        errors,
        isDirty,
    } = useForm<PostForm>({
        title: post?.title ?? '',
        slug: post?.slug ?? '',
        excerpt: post?.excerpt ?? '',
        body: post?.body ?? { type: 'doc', content: [] },
        cover_image_id: post?.cover?.id ?? null,
        category_id: post?.category_id ?? null,
        status: post?.status ?? 'draft',
        published_at: post?.published_at ?? '',
        is_featured: post?.is_featured ?? false,
        seo_title: post?.seo_title ?? '',
        meta_description: post?.meta_description ?? '',
    });

    useUnsavedChanges(isDirty);

    const save = () => {
        if (processing || (!creating && !isDirty)) return;
        if (creating) submitPost(route('admin.blog.store'), { preserveScroll: true });
        // Saved: what's in the form is the new baseline, so it's no longer "unsaved".
        else put(route('admin.blog.update', post.id), { preserveScroll: true, onSuccess: () => setDefaults() });
    };
    useSaveShortcut(save);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        save();
    };

    const destroy = () => {
        if (!post || !window.confirm(`Delete “${post.title}”? Its page will stop working.`)) return;
        router.delete(route('admin.blog.destroy', post.id));
    };

    // Compared as Adelaide wall-clock strings, like the server saves it.
    const scheduled = data.status === 'published' && data.published_at !== '' && data.published_at > adelaideNow();
    const reserved = reservedSlugs.includes(data.slug);
    const slugChanged = !creating && data.slug !== post.slug;
    const title = creating ? 'New article' : post.title;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Blog', href: '/admin/blog' },
        { title, href: creating ? '/admin/blog/create' : `/admin/blog/${post.id}/edit` },
    ];

    // What the preview frame shows: the article page's post, built from the form.
    const previewPost = useMemo<PostArticle>(() => {
        const category = categories.find((item) => item.id === data.category_id);

        return {
            id: post?.id ?? 0,
            slug: data.slug,
            path: `/blog/${data.slug}`,
            title: data.title || 'Untitled article',
            excerpt: data.excerpt,
            cover,
            category: category ? { ...category, path: `/blog/category/${category.slug}` } : null,
            publishedAt: data.published_at ? adelaideIso(data.published_at) : null,
            readingMinutes: Math.max(1, Math.ceil(countWords(data.body) / 220)),
            isFeatured: data.is_featured,
            body: data.body,
            images: bodyImages,
            author: null,
            updatedAt: null,
            seoTitle: data.seo_title || data.title,
            metaDescription: data.meta_description || data.excerpt,
        };
    }, [data, cover, bodyImages, categories, post?.id]);

    const sendPreview = useCallback(() => {
        iframe.current?.contentWindow?.postMessage(
            { type: PREVIEW_MESSAGE, content: { content: previewPost, images: bodyImages } },
            window.location.origin,
        );
    }, [previewPost, bodyImages]);

    useEffect(() => {
        if (previewOpen) sendPreview();
    }, [previewOpen, sendPreview]);

    useEffect(() => {
        if (!previewOpen) return;
        const onMessage = (event: MessageEvent) => {
            const fromPreview = event.origin === window.location.origin && event.source === iframe.current?.contentWindow;
            if (fromPreview && event.data?.type === PREVIEW_READY) sendPreview();
        };
        window.addEventListener('message', onMessage);

        return () => window.removeEventListener('message', onMessage);
    }, [previewOpen, sendPreview]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <form onSubmit={submit} className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Blog"
                    title={title}
                    description="Write and format the article, then publish it now or schedule it for later."
                    actions={
                        <Button type="button" variant="outline" className="h-11 rounded-full px-5" onClick={() => setPreviewOpen(true)}>
                            <Eye />
                            Preview
                        </Button>
                    }
                />

                <div className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="border-line bg-paper rounded-[1.5rem] border px-6 sm:px-8">
                        <FormSection title="Basics" description="The headline, its web address and the short summary shown in lists.">
                            <Field id="title" label="Headline" error={errors.title} counter={{ value: data.title, max: 150 }} wide>
                                <Input
                                    id="title"
                                    value={data.title}
                                    onChange={(event) =>
                                        setData((current) => ({
                                            ...current,
                                            title: event.target.value,
                                            slug: slugTouched ? current.slug : slugify(event.target.value),
                                        }))
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                id="slug"
                                label="Web address"
                                error={errors.slug ?? (reserved ? 'This address is used by another part of the blog.' : undefined)}
                                hint={
                                    slugChanged
                                        ? 'Changing the address creates an automatic redirect from the old one.'
                                        : 'Lowercase letters, numbers and dashes.'
                                }
                                wide
                            >
                                <div className="border-input focus-within:ring-ring flex items-center rounded-md border focus-within:ring-2 focus-within:ring-offset-2">
                                    <span className="text-ink-soft pl-3 text-sm whitespace-nowrap">maidora.com.au/blog/</span>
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
                            <Field
                                id="excerpt"
                                label="Summary"
                                error={errors.excerpt}
                                counter={{ value: data.excerpt, max: 300 }}
                                hint="One or two sentences. Shown in article lists, under the headline and when the article is shared."
                                wide
                            >
                                <Textarea id="excerpt" rows={3} value={data.excerpt} onChange={(event) => setData('excerpt', event.target.value)} />
                            </Field>
                        </FormSection>

                        <FormSection
                            title="Cover photo"
                            description="Shown at the top of the article, in lists and when the article is shared. Landscape photos work best."
                        >
                            <Field id="cover" label="Photo" error={errors.cover_image_id} wide>
                                <ImageField
                                    value={cover}
                                    onChange={(next) => {
                                        setCover(next);
                                        setData('cover_image_id', next?.id ?? null);
                                    }}
                                />
                            </Field>
                        </FormSection>

                        <FormSection
                            title="Article"
                            description="Use headings to split it into sections: they become the “On this page” list. Add photos and a quote card from the toolbar."
                        >
                            <div className="sm:col-span-2">
                                <span className="text-ink mb-2 block text-sm font-medium">Text</span>
                                <Suspense fallback={<div className="border-input bg-paper min-h-96 animate-pulse rounded-md border" />}>
                                    <RichTextField
                                        id="body"
                                        label="Article text"
                                        value={data.body}
                                        onChange={(body) => setData('body', body)}
                                        max={bodyMax}
                                        invalid={Boolean(errors.body)}
                                        features={['images', 'cta']}
                                        images={post?.images}
                                        onImagePicked={(image) => setBodyImages((current) => ({ ...current, [image.id]: image }))}
                                    />
                                </Suspense>
                                {errors.body && <p className="mt-1 text-sm text-red-700">{errors.body}</p>}
                            </div>
                        </FormSection>
                    </div>

                    <aside className="space-y-6 lg:sticky lg:top-24 lg:self-start">
                        <section className="border-line bg-paper rounded-[1.5rem] border p-6">
                            <h2 className="font-display text-ink text-xl">Publish</h2>
                            <div role="group" aria-label="Status" className="bg-linen mt-4 grid grid-cols-2 gap-1 rounded-full p-1">
                                {(['draft', 'published'] as const).map((status) => (
                                    <button
                                        key={status}
                                        type="button"
                                        aria-pressed={data.status === status}
                                        onClick={() => setData('status', status)}
                                        className={cn(
                                            'h-9 cursor-pointer rounded-full text-sm font-medium transition-colors',
                                            data.status === status ? 'bg-teal-deep text-white' : 'text-ink hover:bg-paper',
                                        )}
                                    >
                                        {status === 'draft' ? 'Draft' : 'Publish'}
                                    </button>
                                ))}
                            </div>
                            <div className="mt-4">
                                <label htmlFor="published_at" className="text-ink text-sm font-medium">
                                    Publish date
                                </label>
                                <Input
                                    id="published_at"
                                    type="datetime-local"
                                    value={data.published_at}
                                    onChange={(event) => setData('published_at', event.target.value)}
                                    className="mt-1.5"
                                />
                                <p className="text-ink-soft mt-1.5 text-xs">
                                    {data.status === 'draft'
                                        ? 'Drafts are never shown on the website.'
                                        : scheduled
                                          ? 'Scheduled: it appears on the website on this date (Adelaide time).'
                                          : 'Leave empty to publish now. A future date schedules it.'}
                                </p>
                                {errors.published_at && <p className="mt-1 text-sm text-red-700">{errors.published_at}</p>}
                            </div>
                            <label className="mt-4 flex items-start gap-3">
                                <Switch
                                    checked={data.is_featured}
                                    onCheckedChange={(checked) => setData('is_featured', checked)}
                                    className="mt-0.5"
                                />
                                <span>
                                    <span className="text-ink block text-sm font-medium">Feature at the top of the blog</span>
                                    <span className="text-ink-soft block text-xs">The newest featured article gets the large card.</span>
                                </span>
                            </label>
                            {!creating && post.state === 'published' && (
                                <a
                                    href={post.path}
                                    target="_blank"
                                    rel="noopener"
                                    className="text-teal-deep mt-4 inline-flex items-center gap-1.5 text-sm font-semibold"
                                >
                                    View on site
                                    <ExternalLink className="size-3.5" />
                                </a>
                            )}
                            <Button type="submit" disabled={processing || (!creating && !isDirty)} className="mt-5 h-11 w-full rounded-full">
                                {processing && <LoaderCircle className="animate-spin" />}
                                {data.status === 'draft'
                                    ? 'Save draft'
                                    : scheduled
                                      ? 'Schedule'
                                      : creating || post.state !== 'published'
                                        ? 'Publish'
                                        : 'Save changes'}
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
                                    Delete article
                                </Button>
                            )}
                        </section>

                        <section className="border-line bg-paper rounded-[1.5rem] border p-6">
                            <h2 className="font-display text-ink text-xl">Category</h2>
                            <label htmlFor="category_id" className="sr-only">
                                Category
                            </label>
                            <select
                                id="category_id"
                                value={data.category_id ?? ''}
                                onChange={(event) => setData('category_id', event.target.value ? Number(event.target.value) : null)}
                                className="border-input bg-paper text-ink mt-4 h-10 w-full rounded-md border px-3 text-sm"
                            >
                                <option value="">No category</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            {errors.category_id && <p className="mt-1 text-sm text-red-700">{errors.category_id}</p>}
                            <Link
                                href={route('admin.blog.categories.index')}
                                className="text-teal-deep mt-3 inline-block text-sm font-semibold hover:underline"
                            >
                                Manage categories
                            </Link>
                        </section>

                        <section className="border-line bg-paper rounded-[1.5rem] border p-6">
                            <h2 className="font-display text-ink text-xl">Search & sharing</h2>
                            <div className="mt-4">
                                <SeoFields
                                    path={`/blog/${data.slug}`}
                                    title={data.seo_title}
                                    description={data.meta_description}
                                    fallbackTitle={`${truncate(data.title || 'Article', 52)} | Maidora Blog`}
                                    fallbackDescription={truncate(data.excerpt, 155)}
                                    onChange={(field, value) => setData(field, value)}
                                    errors={{ seo_title: errors.seo_title, meta_description: errors.meta_description }}
                                />
                            </div>
                        </section>
                    </aside>
                </div>
            </form>

            <Dialog open={previewOpen} onOpenChange={setPreviewOpen}>
                <DialogContent className="flex h-[92vh] w-[96vw] max-w-[96vw] flex-col gap-0 overflow-hidden p-0 sm:max-w-[96vw]">
                    <DialogHeader className="border-line border-b px-5 py-3">
                        <DialogTitle className="font-display text-lg">Preview</DialogTitle>
                        <DialogDescription className="text-xs">Updates as you type. Nothing is saved until you save the article.</DialogDescription>
                    </DialogHeader>
                    <iframe
                        ref={iframe}
                        title="Article preview"
                        src={route('admin.blog.preview', post ? { post: post.id } : {})}
                        className="bg-linen min-h-0 w-full flex-1"
                    />
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
