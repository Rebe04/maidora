import { fadeUp, inView, ParallaxMedia, ParallaxSparkle, Reveal, riseStep, RiseWords, stagger } from '@/components/site/motion';
import { PostCard, PostMeta } from '@/components/site/post-card';
import { usePagePreview } from '@/components/site/preview';
import { headingAnchors, RichText } from '@/components/site/rich-text';
import { FinalCta } from '@/components/site/sections/final-cta';
import { SiteImage } from '@/components/site/site-image';
import { SectionTitle } from '@/components/site/ui';
import { useQuoteHref } from '@/components/site/use-site-navigation';
import { usePrefersReducedMotion } from '@/hooks/use-media-query';
import SiteLayout from '@/layouts/site-layout';
import { cn } from '@/lib/utils';
import { type BlogContent, type SharedBlockProps } from '@/types/content';
import { type Contact, type PostArticle, type PostCard as PostCardData, type Service } from '@/types/site';
import { Head, Link } from '@inertiajs/react';
import { Check, Link2, Mail } from 'lucide-react';
import { m, useScroll, useSpring } from 'motion/react';
import { useEffect, useMemo, useRef, useState } from 'react';

interface BlogPostProps extends SharedBlockProps {
    post: PostArticle;
    related: PostCardData[];
    content: BlogContent;
    services: Service[];
    contact: Contact;
    preview?: boolean;
}

/** Ids the page itself uses; a heading never takes one. */
const PAGE_IDS = ['main', 'article', 'related', 'quote'] as const;

/** E17: a teal bar across the top of the window that fills as the article is read. */
function ReadingProgress({ target }: { target: React.RefObject<HTMLElement | null> }) {
    const reduceMotion = usePrefersReducedMotion();
    const { scrollYProgress } = useScroll({ target, offset: ['start 80px', 'end end'] });
    const smooth = useSpring(scrollYProgress, { stiffness: 140, damping: 30, restDelta: 0.001 });

    return (
        <m.div
            aria-hidden="true"
            style={{ scaleX: reduceMotion ? scrollYProgress : smooth }}
            className="bg-teal fixed inset-x-0 top-0 z-[60] h-1 origin-left"
        />
    );
}

/** The heading in view, for the "On this page" list. */
function useActiveHeading(ids: string[]) {
    const [active, setActive] = useState<string | null>(null);

    useEffect(() => {
        const headings = ids.map((id) => document.getElementById(id)).filter((element): element is HTMLElement => element !== null);
        if (headings.length === 0) return;

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries.filter((entry) => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
                if (visible[0]) setActive(visible[0].target.id);
            },
            // A band near the top of the window: the heading the reader has just reached.
            { rootMargin: '-96px 0px -65% 0px' },
        );
        headings.forEach((heading) => observer.observe(heading));

        return () => observer.disconnect();
    }, [ids]);

    return active;
}

/** Share buttons. URLs are built on click, so the server render needs no window. */
function Share({ label, title, path }: { label: string; title: string; path: string }) {
    const [copied, setCopied] = useState(false);
    const url = () => `${window.location.origin}${path}`;
    const open = (href: string) => window.open(href, '_blank', 'noopener,noreferrer,width=640,height=560');
    const button =
        'border-line text-ink hover:border-teal-deep hover:text-teal-deep focus-visible:outline-teal inline-flex h-10 cursor-pointer items-center gap-2 rounded-full border px-4 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2';

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(url());
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2500);
        } catch {
            window.prompt('Copy this link:', url());
        }
    };

    return (
        <div className="border-line mt-14 border-t pt-8">
            <p className="text-ink text-sm font-semibold">{label}</p>
            <div className="mt-4 flex flex-wrap gap-2">
                <button type="button" onClick={copy} className={button}>
                    {copied ? <Check aria-hidden="true" className="size-4" /> : <Link2 aria-hidden="true" className="size-4" />}
                    {copied ? 'Link copied' : 'Copy link'}
                </button>
                <button
                    type="button"
                    onClick={() => open(`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url())}`)}
                    className={button}
                >
                    Facebook<span className="sr-only"> (opens a new window)</span>
                </button>
                <button
                    type="button"
                    onClick={() => open(`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(url())}`)}
                    className={button}
                >
                    LinkedIn<span className="sr-only"> (opens a new window)</span>
                </button>
                <button
                    type="button"
                    onClick={() => (window.location.href = `mailto:?subject=${encodeURIComponent(title)}&body=${encodeURIComponent(url())}`)}
                    className={button}
                >
                    <Mail aria-hidden="true" className="size-4" />
                    Email
                </button>
            </div>
            <p role="status" className="sr-only">
                {copied ? 'Link copied to the clipboard' : ''}
            </p>
        </div>
    );
}

export default function BlogPost({ post: published, related, content, services, contact, blocks, blockImages, preview = false }: BlogPostProps) {
    const { content: post, images } = usePagePreview(published, published.images, preview);
    const article = useRef<HTMLElement>(null);
    const toc = useMemo(
        () => headingAnchors(post.body, PAGE_IDS).filter((anchor): anchor is { label: string; id: string } => anchor.id !== null),
        [post.body],
    );
    const tocIds = useMemo(() => toc.map((anchor) => anchor.id), [toc]);
    const active = useActiveHeading(tocIds);
    const quoteHref = useQuoteHref('/#quote');
    const cta = { title: content.post.cta_title, body: content.post.cta_body, button: content.post.cta_button, href: quoteHref };

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={post.seoTitle}>
                <meta head-key="description" name="description" content={post.metaDescription} />
            </Head>
            <ReadingProgress target={article} />

            <header className="relative overflow-clip">
                <div className="mx-auto max-w-4xl px-5 pt-12 pb-10 text-center sm:px-8 lg:pt-16">
                    <nav aria-label="Breadcrumb" className="rise-in">
                        <ol className="text-ink-soft flex flex-wrap items-center justify-center gap-2 text-sm">
                            <li>
                                <Link href="/blog" className="hover:text-teal-deep">
                                    Blog
                                </Link>
                            </li>
                            {post.category && (
                                <>
                                    <li aria-hidden="true">/</li>
                                    <li>
                                        <Link href={post.category.path} className="text-teal-deep font-semibold hover:underline">
                                            {post.category.name}
                                        </Link>
                                    </li>
                                </>
                            )}
                        </ol>
                    </nav>
                    <h1 className="font-display text-ink mt-6 text-[clamp(2.3rem,5.4vw,4.4rem)] leading-[1.02] tracking-[-0.025em] text-balance">
                        <RiseWords text={post.title} />
                    </h1>
                    {post.excerpt && (
                        <p className="rise-in text-ink-soft mx-auto mt-6 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                            {post.excerpt}
                        </p>
                    )}
                    <PostMeta post={post} className="rise-in mt-6" />
                </div>

                {post.cover && (
                    // E15: the photo, the sparkles and the page move at different speeds.
                    <div className="relative mx-auto max-w-6xl px-3 sm:px-6">
                        <ParallaxSparkle className="text-teal/25 -top-6 left-[6%] z-10 size-8" range={90} turn={120} />
                        <ParallaxSparkle className="text-teal/20 right-[8%] -bottom-8 z-10 size-14" range={140} turn={-90} />
                        <ParallaxMedia range={70} className="aspect-[16/9] rounded-[2.5rem]">
                            <SiteImage image={post.cover} priority sizes="(min-width: 1152px) 72rem, 100vw" frame={16 / 9} className="size-full" />
                        </ParallaxMedia>
                    </div>
                )}
            </header>

            <div className="mx-auto grid max-w-7xl gap-10 px-5 py-16 sm:px-8 lg:grid-cols-12 lg:py-24">
                {toc.length > 1 && (
                    <nav aria-label="On this page" className="hidden lg:col-span-3 lg:block">
                        <div className="sticky top-28">
                            <p className="text-ink text-xs font-semibold tracking-[0.18em] uppercase">On this page</p>
                            <ol className="border-line mt-4 space-y-1 border-l text-sm">
                                {toc.map(({ label, id }) => (
                                    <li key={id}>
                                        <a
                                            href={`#${id}`}
                                            aria-current={active === id ? 'location' : undefined}
                                            className={cn(
                                                '-ml-px block border-l-2 py-1.5 pl-4 transition-colors',
                                                active === id
                                                    ? 'border-teal-deep text-teal-deep font-semibold'
                                                    : 'text-ink-soft hover:text-ink border-transparent',
                                            )}
                                        >
                                            {label}
                                        </a>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </nav>
                )}

                <article
                    ref={article}
                    id="article"
                    className={toc.length > 1 ? 'lg:col-span-7 lg:col-start-5' : 'mx-auto w-full max-w-3xl lg:col-span-12'}
                >
                    <RichText doc={post.body} anchors reservedIds={PAGE_IDS} images={images} cta={cta} className="[&_h2]:scroll-mt-28" />
                    <Share label={content.post.share_label} title={post.title} path={post.path} />
                </article>
            </div>

            {related.length > 0 && (
                <section id="related" aria-labelledby="related-title" className="border-line/70 bg-paper scroll-mt-24 border-t py-20 lg:py-28">
                    <div className="mx-auto max-w-7xl px-5 sm:px-8">
                        <Reveal>
                            <SectionTitle className="mt-0">
                                <span id="related-title">{content.post.related_title}</span>
                            </SectionTitle>
                        </Reveal>
                        <m.ul {...inView} variants={stagger(0.08)} role="list" className="mt-12 grid gap-x-8 gap-y-14 sm:grid-cols-2 lg:grid-cols-3">
                            {related.map((item) => (
                                <m.li key={item.id} variants={fadeUp}>
                                    <PostCard post={item} />
                                </m.li>
                            ))}
                        </m.ul>
                    </div>
                </section>
            )}

            <FinalCta content={blocks.final_cta} images={blockImages} quoteHref="/#quote" />
        </SiteLayout>
    );
}
