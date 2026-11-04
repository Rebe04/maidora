import { fadeUp, inView, Reveal, riseStep, RiseWords, stagger } from '@/components/site/motion';
import { PostCard, PostMeta } from '@/components/site/post-card';
import { usePagePreview } from '@/components/site/preview';
import { FinalCta } from '@/components/site/sections/final-cta';
import { SiteImage } from '@/components/site/site-image';
import { Eyebrow, SiteButton, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { cn } from '@/lib/utils';
import { type BlogContent, type ContentImages, type PageSeo, type SharedBlockProps } from '@/types/content';
import { type CategoryLink, type Contact, type PostCard as PostCardData, type Service } from '@/types/site';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { m } from 'motion/react';

interface BlogIndexProps extends SharedBlockProps {
    content: BlogContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    featured: PostCardData | null;
    posts: PostCardData[];
    pagination: { current: number; last: number; total: number };
    categories: CategoryLink[];
    /** Set on a category's page. */
    category: CategoryLink | null;
    preview?: boolean;
}

const pageHref = (base: string, page: number) => (page <= 1 ? base : `${base}?page=${page}`);

function Pagination({ base, current, last }: { base: string; current: number; last: number }) {
    if (last <= 1) return null;
    const link = 'inline-flex h-11 min-w-11 items-center justify-center gap-1.5 rounded-full px-4 text-sm font-semibold transition-colors';

    return (
        <nav aria-label="Pages" className="mt-16 flex flex-wrap items-center justify-center gap-2">
            {current > 1 && (
                <Link href={pageHref(base, current - 1)} className={cn(link, 'border-line text-ink hover:border-teal-deep border')}>
                    <ArrowLeft aria-hidden="true" className="size-4" />
                    Newer
                </Link>
            )}
            {Array.from({ length: last }, (_, index) => index + 1).map((page) => (
                <Link
                    key={page}
                    href={pageHref(base, page)}
                    aria-current={page === current ? 'page' : undefined}
                    aria-label={`Page ${page}`}
                    className={cn(link, page === current ? 'bg-teal-deep text-white' : 'text-ink hover:bg-paper')}
                >
                    {page}
                </Link>
            ))}
            {current < last && (
                <Link href={pageHref(base, current + 1)} className={cn(link, 'border-line text-ink hover:border-teal-deep border')}>
                    Older
                    <ArrowRight aria-hidden="true" className="size-4" />
                </Link>
            )}
        </nav>
    );
}

export default function BlogIndex({
    content: published,
    images,
    seo,
    services,
    contact,
    featured,
    posts,
    pagination,
    categories,
    category,
    blocks,
    blockImages,
    preview = false,
}: BlogIndexProps) {
    const { content } = usePagePreview(published, images, preview);
    const base = category?.path ?? '/blog';
    const empty = !featured && posts.length === 0;

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="relative overflow-clip">
                <Sparkle aria-hidden="true" className="text-teal/[0.08] absolute top-14 right-[5%] hidden size-64 lg:block" />
                <div className="relative mx-auto max-w-7xl px-5 pt-14 pb-12 sm:px-8 lg:pt-20 lg:pb-14">
                    <div className="rise-in">
                        <Eyebrow>{content.hero.eyebrow}</Eyebrow>
                    </div>
                    <h1 className="font-display text-ink mt-6 max-w-4xl text-[clamp(2.7rem,6.2vw,5.6rem)] leading-[0.97] tracking-[-0.03em] text-balance">
                        {category ? (
                            <RiseWords text={category.name} />
                        ) : (
                            <>
                                <RiseWords text={content.hero.title} />{' '}
                                <em className="text-teal-deep">
                                    <RiseWords text={content.hero.title_emphasis} start={content.hero.title.split(' ').length} />
                                </em>
                            </>
                        )}
                    </h1>
                    {!category && (
                        <p className="rise-in text-ink-soft mt-7 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                            {content.hero.intro}
                        </p>
                    )}

                    {categories.length > 0 && (
                        <nav aria-label="Categories" className="rise-in mt-10" style={riseStep(3)}>
                            <ul role="list" className="flex flex-wrap gap-2">
                                {[{ name: content.list.all_label, path: '/blog' }, ...categories].map((item) => {
                                    const current = item.path === base;

                                    return (
                                        <li key={item.path}>
                                            <Link
                                                href={item.path}
                                                aria-current={current ? 'page' : undefined}
                                                className={cn(
                                                    'inline-flex h-10 items-center rounded-full border px-4 text-sm font-medium transition-colors',
                                                    current
                                                        ? 'border-teal-deep bg-teal-deep text-white'
                                                        : 'border-line text-ink hover:border-teal-deep',
                                                )}
                                            >
                                                {item.name}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </nav>
                    )}
                </div>
            </section>

            <section id="articles" className="mx-auto max-w-7xl scroll-mt-24 px-5 pb-24 sm:px-8 lg:pb-32">
                {empty ? (
                    <div className="border-line bg-paper mx-auto max-w-2xl rounded-[2rem] border px-7 py-14 text-center sm:px-12">
                        <Sparkle aria-hidden="true" className="text-teal mx-auto size-10" />
                        <h2 className="font-display text-ink mt-6 text-3xl">{content.list.empty_title}</h2>
                        <p className="text-ink-soft mx-auto mt-3 max-w-md leading-relaxed">{content.list.empty_body}</p>
                        <SiteButton href="/contact" inertia className="mt-8">
                            {content.list.empty_cta}
                        </SiteButton>
                    </div>
                ) : (
                    <>
                        {featured && (
                            <Reveal className="mb-16">
                                <article className="group border-line bg-paper relative grid overflow-hidden rounded-[2.25rem] border lg:grid-cols-12">
                                    <div className="relative aspect-[16/10] lg:col-span-7 lg:aspect-auto lg:min-h-[26rem]">
                                        {featured.cover ? (
                                            <SiteImage
                                                image={featured.cover}
                                                priority
                                                sizes="(min-width: 1024px) 46rem, 100vw"
                                                className="absolute inset-0 size-full transition-transform duration-700 ease-out group-hover:scale-[1.03]"
                                            />
                                        ) : (
                                            <div className="bg-mint absolute inset-0" />
                                        )}
                                    </div>
                                    <div className="flex flex-col justify-center p-7 sm:p-10 lg:col-span-5">
                                        <p className="text-teal-deep text-xs font-semibold tracking-[0.16em] uppercase">
                                            {content.list.featured_label}
                                            {featured.category && <span className="text-ink-soft"> · {featured.category.name}</span>}
                                        </p>
                                        <h2 className="font-display text-ink mt-4 text-[clamp(1.9rem,3vw,2.6rem)] leading-[1.08] text-balance">
                                            <Link href={featured.path} className="after:absolute after:inset-0 focus-visible:outline-none">
                                                {featured.title}
                                            </Link>
                                        </h2>
                                        {featured.excerpt && <p className="text-ink-soft mt-4 leading-relaxed">{featured.excerpt}</p>}
                                        <PostMeta post={featured} className="mt-6" />
                                    </div>
                                    <span
                                        aria-hidden="true"
                                        className="group-has-focus-visible:outline-teal pointer-events-none absolute inset-0 rounded-[2.25rem] group-has-focus-visible:outline-2 group-has-focus-visible:-outline-offset-4"
                                    />
                                </article>
                            </Reveal>
                        )}

                        {posts.length > 0 && (
                            <m.ul {...inView} variants={stagger(0.08)} role="list" className="grid gap-x-8 gap-y-14 sm:grid-cols-2 lg:grid-cols-3">
                                {posts.map((post) => (
                                    <m.li key={post.id} variants={fadeUp}>
                                        <PostCard post={post} headingLevel="h2" />
                                    </m.li>
                                ))}
                            </m.ul>
                        )}

                        <Pagination base={base} current={pagination.current} last={pagination.last} />
                    </>
                )}
            </section>

            <FinalCta content={blocks.final_cta} images={blockImages} quoteHref="/#quote" />
        </SiteLayout>
    );
}
