import { Field } from '@/components/admin/form-section';
import { ImageField } from '@/components/admin/image-field';
import { PAGE_SECTIONS } from '@/components/admin/page-fields';
import { SectionForm } from '@/components/admin/section-form';
import { SeoFields } from '@/components/admin/seo-fields';
import { fadeUp, SPRING } from '@/components/site/motion';
import { PREVIEW_MESSAGE, PREVIEW_READY } from '@/components/site/preview';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useSaveShortcut } from '@/hooks/use-save-shortcut';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type ContentImages } from '@/types/content';
import { type SiteImageData } from '@/types/media';
import { Head, router, useForm } from '@inertiajs/react';
import { Eye, EyeOff, History, LoaderCircle, Monitor, PanelRightClose, PanelRightOpen, Search, Smartphone, Undo2 } from 'lucide-react';
import { AnimatePresence, m } from 'motion/react';
import { type FormEventHandler, type RefObject, useCallback, useEffect, useMemo, useRef, useState } from 'react';

interface Revision {
    id: number;
    createdAt: string | null;
    user: string | null;
}

/** Any page's sections, as the editor sees them; each page's own types live in `types/content.ts`. */
type PageContent = Record<string, Record<string, unknown>>;

interface PageEditorProps {
    pageKey: string;
    title: string;
    /** Public path of the page. */
    path: string;
    /** What still waits on the client's content. */
    pending: string[];
    page: {
        content: PageContent;
        images: ContentImages;
        hasDraft: boolean;
        publishedAt: string | null;
        updatedAt: string | null;
        updatedBy: string | null;
    };
    seo: { title: string | null; description: string | null; image: SiteImageData | null };
    seoDefaults: { title: string; description: string };
    revisions: Revision[];
    hideable: string[];
    /** Whether the whole page can be taken off the website, and whether it is now. */
    canHide: boolean;
    hidden: boolean;
    previewUrl: string;
}

type SaveState = 'idle' | 'saving' | 'saved' | 'error';

const AUTOSAVE_DELAY = 1500;

const formatTime = (iso: string | null) =>
    iso ? new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }).format(new Date(iso)) : '';

function SeoSheet({ pageKey, path, title, seo, seoDefaults }: Pick<PageEditorProps, 'path' | 'title' | 'seo' | 'seoDefaults'> & { pageKey: string }) {
    const [image, setImage] = useState<SiteImageData | null>(seo.image);
    const { data, setData, put, processing, errors, isDirty } = useForm({
        seo_title: seo.title ?? '',
        meta_description: seo.description ?? '',
        og_image_id: seo.image?.id ?? null,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('admin.pages.seo', pageKey), { preserveScroll: true, preserveState: true });
    };

    return (
        <form onSubmit={submit} className="space-y-6 px-6 pb-8">
            <p className="bg-sand text-ink rounded-xl px-4 py-3 text-sm">These changes go live as soon as you save.</p>
            <SeoFields
                path={path}
                title={data.seo_title}
                description={data.meta_description}
                fallbackTitle={seoDefaults.title}
                fallbackDescription={seoDefaults.description}
                onChange={(field, value) => setData(field, value)}
                errors={errors}
            />
            <Field
                id="og_image"
                label="Social sharing image"
                error={errors.og_image_id}
                hint={`Shown when the ${title.toLowerCase()} page is shared on Facebook, WhatsApp…`}
            >
                <ImageField
                    value={image}
                    onChange={(next) => {
                        setImage(next);
                        setData('og_image_id', next?.id ?? null);
                    }}
                />
            </Field>
            <Button type="submit" disabled={processing || !isDirty} className="rounded-full px-6">
                {processing && <LoaderCircle className="animate-spin" />}
                Save
            </Button>
        </form>
    );
}

/** The live preview only fits beside the form on wide screens; elsewhere it opens in a new tab. */
function useIsWide() {
    const [wide, setWide] = useState(false);

    useEffect(() => {
        const query = window.matchMedia('(min-width: 1280px)');
        const update = () => setWide(query.matches);
        update();
        query.addEventListener('change', update);

        return () => query.removeEventListener('change', update);
    }, []);

    return wide;
}

/** A laptop's width: the narrowest at which the site shows its full desktop layout and effects. */
const DESKTOP_WIDTH = 1280;

/**
 * The preview at a phone's width, or laid out at a laptop's and scaled down to fit beside
 * the form (a narrower iframe would show the tablet layout instead).
 */
function PreviewFrame({
    frameRef,
    src,
    title,
    device,
}: {
    frameRef: RefObject<HTMLIFrameElement | null>;
    src: string;
    title: string;
    device: 'desktop' | 'mobile';
}) {
    const box = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState<{ width: number; height: number } | null>(null);

    useEffect(() => {
        const observer = new ResizeObserver(([entry]) => setSize({ width: entry.contentRect.width, height: entry.contentRect.height }));
        observer.observe(box.current!);

        return () => observer.disconnect();
    }, []);

    const scale = size ? Math.min(1, size.width / DESKTOP_WIDTH) : 1;
    const scaled = device === 'desktop' && size !== null;

    return (
        <div ref={box} className="border-line bg-linen relative flex h-[calc(100vh-9rem)] justify-center overflow-hidden rounded-[1.25rem] border">
            <iframe
                ref={frameRef}
                src={src}
                title={title}
                style={scaled ? { width: DESKTOP_WIDTH, height: size.height / scale, transform: `scale(${scale})` } : undefined}
                className={cn(
                    'bg-white',
                    scaled ? 'absolute top-0 left-0 origin-top-left' : device === 'mobile' ? 'h-full w-[390px]' : 'h-full w-full',
                )}
            />
        </div>
    );
}

/**
 * Keyed by page, so moving between two editors (e.g. browser back) starts
 * fresh instead of keeping one page's content and autosaving it into another.
 */
export default function PageEditor(props: PageEditorProps) {
    return <PageEditorBody key={props.pageKey} {...props} />;
}

function PageEditorBody({
    pageKey,
    title,
    path,
    pending,
    page,
    seo,
    seoDefaults,
    revisions,
    hideable,
    canHide,
    hidden: pageHidden,
    previewUrl,
}: PageEditorProps) {
    const sections = PAGE_SECTIONS[pageKey] ?? [];
    const label = `${title} page`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pages', href: '/admin/pages' },
        { title: label, href: `/admin/pages/${pageKey}` },
    ];
    const [content, setContent] = useState<PageContent>(page.content);
    // Every image the editor has seen (server-resolved or freshly picked), keyed by asset id.
    const [images, setImages] = useState<ContentImages>(page.images);
    const [savedJson, setSavedJson] = useState(() => JSON.stringify(page.content));
    const [hasDraft, setHasDraft] = useState(page.hasDraft);
    const [saveState, setSaveState] = useState<SaveState>('idle');
    const [savedAt, setSavedAt] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [publishing, setPublishing] = useState(false);
    const [active, setActive] = useState<string>(sections[0]?.key ?? '');
    const [showPreview, setShowPreview] = useState(true);
    const wide = useIsWide();
    const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
    const [historyOpen, setHistoryOpen] = useState(false);
    const [seoOpen, setSeoOpen] = useState(false);
    const [togglingPage, setTogglingPage] = useState(false);
    // Hiding the page is saved at once (no publish needed) and keeps its content.
    const togglePage = () => {
        setTogglingPage(true);
        router.put(
            route('admin.pages.visibility', pageKey),
            { hidden: !pageHidden },
            { preserveScroll: true, preserveState: true, only: ['hidden', 'flash'], onFinish: () => setTogglingPage(false) },
        );
    };
    const iframe = useRef<HTMLIFrameElement>(null);
    const saving = useRef(false);
    // Publish, discard and restore lock autosave: a new Inertia visit cancels the one in flight.
    const locked = useRef(false);

    const contentJson = useMemo(() => JSON.stringify(content), [content]);
    const dirty = contentJson !== savedJson;
    const section = sections.find((item) => item.key === active) ?? sections[0];
    const sectionsWithErrors = new Set(Object.keys(errors).map((key) => key.split('.')[1]));

    useUnsavedChanges(dirty);

    const rememberImage = useCallback((image: SiteImageData) => setImages((current) => ({ ...current, [image.id]: image })), []);

    /** Loads fresh server content into the editor (after restore/discard). */
    const adopt = (next: PageEditorProps['page'], draft: boolean) => {
        setImages((current) => ({ ...current, ...next.images }));
        setContent(next.content);
        setSavedJson(JSON.stringify(next.content));
        setHasDraft(draft);
        setErrors({});
        setSavedAt(null);
        setSaveState('idle');
    };

    // Content that last failed to save: autosave waits for the next edit instead of retrying in a loop.
    const [failedJson, setFailedJson] = useState<string | null>(null);

    const saveDraft = useCallback(() => {
        if (saving.current || locked.current || contentJson === savedJson) return;
        saving.current = true;
        const sent = contentJson;
        let settled = false;
        setSaveState('saving');
        router.put(
            route('admin.pages.draft', pageKey),
            { content: JSON.parse(sent) },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['page', 'flash'],
                onSuccess: () => {
                    settled = true;
                    setSavedJson(sent);
                    setFailedJson(null);
                    setHasDraft(true);
                    setErrors({});
                    setSaveState('saved');
                    setSavedAt(new Date().toISOString());
                },
                onError: (next) => {
                    settled = true;
                    setFailedJson(sent);
                    setErrors(next);
                    setSaveState('error');
                },
                onCancel: () => {
                    settled = true;
                    setSaveState('idle');
                },
                onFinish: () => {
                    saving.current = false;
                    // Server errors and lost connections call neither onSuccess nor onError.
                    if (!settled) {
                        setFailedJson(sent);
                        setSaveState('error');
                    }
                },
            },
        );
    }, [contentJson, savedJson, pageKey]);

    // Autosave a moment after the last change; edits made while saving re-arm it via `savedJson`.
    useEffect(() => {
        if (!dirty || contentJson === failedJson) return;
        const timer = window.setTimeout(saveDraft, AUTOSAVE_DELAY);

        return () => window.clearTimeout(timer);
    }, [dirty, saveDraft, contentJson, failedJson]);

    useSaveShortcut(saveDraft);

    // Stream unsaved edits into the preview iframe.
    const sendPreview = useCallback(() => {
        iframe.current?.contentWindow?.postMessage({ type: PREVIEW_MESSAGE, content: { content, images } }, window.location.origin);
    }, [content, images]);

    useEffect(() => {
        const timer = window.setTimeout(sendPreview, 150);

        return () => window.clearTimeout(timer);
    }, [sendPreview]);

    useEffect(() => {
        const onMessage = (event: MessageEvent) => {
            const fromPreview = event.origin === window.location.origin && event.source === iframe.current?.contentWindow;
            if (fromPreview && event.data?.type === PREVIEW_READY) sendPreview();
        };
        window.addEventListener('message', onMessage);

        return () => window.removeEventListener('message', onMessage);
    }, [sendPreview]);

    const goTo = (key: string) => {
        setActive(key);
        const anchor = sections.find((item) => item.key === key)?.anchor;
        const doc = iframe.current?.contentWindow?.document;
        if (doc) {
            const target = anchor ? doc.getElementById(anchor) : key === 'hero' ? doc.body : null;
            if (target === doc.body) iframe.current?.contentWindow?.scrollTo({ top: 0, behavior: 'smooth' });
            else target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    const setSection = (key: string, value: Record<string, unknown>) => setContent((current) => ({ ...current, [key]: value }));

    const toggleVisible = (key: string) => {
        const current = content[key] as { visible: boolean };
        setSection(key, { ...current, visible: !current.visible });
    };

    const publish = () => {
        locked.current = true;
        setPublishing(true);
        router.post(
            route('admin.pages.publish', pageKey),
            { content: JSON.parse(contentJson) },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setSavedJson(contentJson);
                    setHasDraft(false);
                    setErrors({});
                    setSaveState('idle');
                },
                onError: (next) => {
                    setErrors(next);
                    const first = Object.keys(next)[0]?.split('.')[1];
                    if (first) setActive(first);
                },
                onFinish: () => {
                    locked.current = false;
                    setPublishing(false);
                },
            },
        );
    };

    const discard = () => {
        if (!window.confirm('Discard your unpublished changes and go back to what is live?')) return;
        locked.current = true;
        router.delete(route('admin.pages.discard', pageKey), {
            preserveScroll: true,
            onFinish: () => {
                locked.current = false;
            },
            onSuccess: (response) => adopt(response.props.page as PageEditorProps['page'], false),
        });
    };

    const restore = (revision: Revision) => {
        if (dirty && !window.confirm('Replace your current edits with this revision?')) return;
        locked.current = true;
        router.post(
            route('admin.pages.restore', [pageKey, revision.id]),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    locked.current = false;
                },
                onSuccess: (response) => {
                    adopt(response.props.page as PageEditorProps['page'], true);
                    setHistoryOpen(false);
                },
            },
        );
    };

    const status = (() => {
        if (saveState === 'saving') return { label: 'Saving…', tone: 'bg-line text-ink' };
        if (saveState === 'error') return { label: 'Draft has errors', tone: 'bg-red-50 text-red-800' };
        if (dirty) return { label: 'Unsaved edits', tone: 'bg-sand text-ink' };
        if (hasDraft) return { label: savedAt ? `Draft saved ${formatTime(savedAt)}` : 'Unpublished changes', tone: 'bg-sand text-ink' };

        return { label: 'Published', tone: 'bg-mint text-teal-deep' };
    })();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={label} />

            <div className="flex min-h-0 flex-1 flex-col">
                <header className="border-line bg-paper/95 sticky top-0 z-20 flex flex-wrap items-center gap-3 border-b px-4 py-3 backdrop-blur sm:px-6">
                    <div className="mr-auto flex items-center gap-3">
                        <h1 className="font-display text-ink text-2xl">{label}</h1>
                        <AnimatePresence mode="wait" initial={false}>
                            <m.span
                                key={status.label}
                                initial={{ opacity: 0, y: -4 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: 4 }}
                                className={cn('rounded-full px-3 py-1 text-xs font-semibold', status.tone)}
                                role="status"
                            >
                                {status.label}
                            </m.span>
                        </AnimatePresence>
                    </div>
                    {canHide && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={togglePage}
                            disabled={togglingPage}
                            title={pageHidden ? 'Put this page back on the website' : 'Take this page off the website (its content is kept)'}
                        >
                            {togglingPage ? <LoaderCircle className="animate-spin" /> : pageHidden ? <Eye /> : <EyeOff />}
                            <span className="hidden sm:inline">{pageHidden ? 'Show page' : 'Hide page'}</span>
                        </Button>
                    )}
                    <Button type="button" variant="ghost" size="sm" onClick={() => setSeoOpen(true)}>
                        <Search />
                        <span className="hidden sm:inline">Search & sharing</span>
                    </Button>
                    <Button type="button" variant="ghost" size="sm" onClick={() => setHistoryOpen(true)}>
                        <History />
                        <span className="hidden sm:inline">History</span>
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="hidden xl:inline-flex"
                        onClick={() => setShowPreview((value) => !value)}
                    >
                        {showPreview ? <PanelRightClose /> : <PanelRightOpen />}
                        Preview
                    </Button>
                    <Button type="button" variant="ghost" size="sm" className="xl:hidden" asChild>
                        <a href={previewUrl} target="_blank" rel="noopener">
                            <Eye />
                            Preview
                        </a>
                    </Button>
                    {hasDraft && (
                        <Button type="button" variant="ghost" size="sm" onClick={discard}>
                            <Undo2 />
                            <span className="hidden sm:inline">Discard draft</span>
                        </Button>
                    )}
                    <Button type="button" onClick={publish} disabled={publishing || (!hasDraft && !dirty)} className="rounded-full px-5">
                        {publishing && <LoaderCircle className="animate-spin" />}
                        Publish
                    </Button>
                </header>

                {pageHidden && (
                    <div
                        role="status"
                        className="bg-sand text-ink mx-4 mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl px-4 py-3 text-sm sm:mx-6"
                    >
                        <EyeOff aria-hidden="true" className="size-4 shrink-0" />
                        <p className="flex-1">
                            <span className="font-semibold">This page is hidden from the website.</span> Visitors get “page not found” and it is left
                            out of the menus. You can keep editing it; nothing is lost.
                        </p>
                        <Button type="button" size="sm" variant="outline" onClick={togglePage} disabled={togglingPage} className="rounded-full">
                            Show it again
                        </Button>
                    </div>
                )}

                <div
                    className={cn(
                        'grid flex-1 gap-6 p-4 sm:p-6',
                        showPreview
                            ? 'lg:grid-cols-[14rem_minmax(0,1fr)] xl:grid-cols-[13rem_minmax(0,1fr)_minmax(0,40%)]'
                            : 'lg:grid-cols-[14rem_minmax(0,1fr)]',
                    )}
                >
                    <nav aria-label="Sections" className="lg:sticky lg:top-20 lg:self-start">
                        <ul className="flex gap-1 overflow-x-auto pb-1 lg:flex-col lg:overflow-visible">
                            {sections.map((item) => {
                                const canHide = hideable.includes(item.key);
                                const hidden = canHide && !(content[item.key] as { visible: boolean }).visible;

                                return (
                                    <li key={item.key} className="relative flex shrink-0 items-center">
                                        {active === item.key && (
                                            <m.span layoutId="page-section" transition={SPRING} className="bg-mint absolute inset-0 rounded-xl" />
                                        )}
                                        <button
                                            type="button"
                                            onClick={() => goTo(item.key)}
                                            aria-current={active === item.key ? 'true' : undefined}
                                            className={cn(
                                                'relative flex flex-1 items-center gap-2 rounded-xl px-3 py-2 text-left text-sm whitespace-nowrap',
                                                active === item.key ? 'text-teal-deep font-semibold' : 'text-ink hover:text-teal-deep',
                                                hidden && 'opacity-50',
                                            )}
                                        >
                                            {item.label}
                                            {hidden && <span className="text-ink-soft text-[0.65rem] font-semibold uppercase">Hidden</span>}
                                            {sectionsWithErrors.has(item.key) && (
                                                <span className="size-2 rounded-full bg-red-600" aria-label="Has errors" />
                                            )}
                                        </button>
                                        {canHide && (
                                            <button
                                                type="button"
                                                onClick={() => toggleVisible(item.key)}
                                                aria-label={hidden ? `Show ${item.label}` : `Hide ${item.label}`}
                                                title={hidden ? 'Show on the website' : 'Hide from the website'}
                                                className="text-ink-soft hover:text-teal-deep relative rounded-lg p-1.5"
                                            >
                                                {hidden ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                            </button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>

                    <AnimatePresence mode="wait" initial={false}>
                        <m.section
                            key={active}
                            variants={fadeUp}
                            initial="hidden"
                            animate="visible"
                            exit={{ opacity: 0, transition: { duration: 0.1 } }}
                            className="border-line bg-paper self-start rounded-[1.5rem] border p-5 sm:p-7"
                        >
                            {pending.length > 0 && (
                                <div className="bg-sand text-ink mb-6 rounded-xl px-4 py-3 text-sm">
                                    <p className="font-semibold">Waiting for your content</p>
                                    <p className="text-ink-soft mt-1">Some of this page is placeholder copy until you send:</p>
                                    <ul className="mt-2 list-disc space-y-0.5 pl-5">
                                        {pending.map((item) => (
                                            <li key={item}>{item}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                            <h2 className="font-display text-ink text-2xl">{section.label}</h2>
                            <p className="text-ink-soft mt-1 text-sm">{section.description}</p>
                            {hideable.includes(section.key) && !(content[section.key] as { visible: boolean }).visible && (
                                <p className="bg-sand text-ink mt-4 rounded-xl px-4 py-2 text-sm">This section is hidden from the website.</p>
                            )}
                            <div className="mt-6">
                                <SectionForm
                                    section={section}
                                    value={content[section.key]}
                                    onChange={(next) => setSection(section.key, next)}
                                    errors={errors}
                                    images={images}
                                    onImagePicked={rememberImage}
                                />
                            </div>
                        </m.section>
                    </AnimatePresence>

                    {showPreview && wide && (
                        <div className="sticky top-20 self-start">
                            <div className="mb-2 flex items-center justify-between">
                                <p className="text-ink-soft text-xs font-semibold tracking-[0.16em] uppercase">Live preview</p>
                                <div className="border-line bg-paper flex rounded-full border p-0.5">
                                    {(['desktop', 'mobile'] as const).map((option) => (
                                        <button
                                            key={option}
                                            type="button"
                                            onClick={() => setDevice(option)}
                                            aria-pressed={device === option}
                                            aria-label={option === 'desktop' ? 'Desktop width' : 'Mobile width'}
                                            className={cn('rounded-full p-1.5', device === option ? 'bg-teal-deep text-white' : 'text-ink-soft')}
                                        >
                                            {option === 'desktop' ? <Monitor className="size-4" /> : <Smartphone className="size-4" />}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            <PreviewFrame frameRef={iframe} src={previewUrl} title={`${label} preview`} device={device} />
                        </div>
                    )}
                </div>
            </div>

            <Sheet open={historyOpen} onOpenChange={setHistoryOpen}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                    <SheetHeader className="px-6 pt-6">
                        <SheetTitle className="font-display text-2xl">History</SheetTitle>
                        <SheetDescription>Every publish is kept. Restoring loads it into your draft; publish to make it live.</SheetDescription>
                    </SheetHeader>
                    <ul className="divide-line divide-y px-6 pb-8">
                        {revisions.length === 0 && <li className="text-ink-soft py-4 text-sm">Nothing published from the editor yet.</li>}
                        {revisions.map((revision, index) => (
                            <li key={revision.id} className="flex items-center justify-between gap-3 py-3">
                                <div>
                                    <p className="text-ink text-sm font-medium">
                                        Published {formatTime(revision.createdAt)}
                                        {index === 0 && (
                                            <span className="bg-mint text-teal-deep ml-2 rounded-full px-2 py-0.5 text-[0.7rem] font-semibold">
                                                Live
                                            </span>
                                        )}
                                    </p>
                                    {revision.user && <p className="text-ink-soft text-xs">by {revision.user}</p>}
                                </div>
                                {index > 0 && (
                                    <Button type="button" variant="outline" size="sm" className="rounded-full" onClick={() => restore(revision)}>
                                        Restore
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </SheetContent>
            </Sheet>

            <Sheet open={seoOpen} onOpenChange={setSeoOpen}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                    <SheetHeader className="px-6 pt-6">
                        <SheetTitle className="font-display text-2xl">Search & sharing</SheetTitle>
                        <SheetDescription>How the {title.toLowerCase()} page appears on Google and social media.</SheetDescription>
                    </SheetHeader>
                    <SeoSheet pageKey={pageKey} path={path} title={title} seo={seo} seoDefaults={seoDefaults} />
                </SheetContent>
            </Sheet>
        </AppLayout>
    );
}
