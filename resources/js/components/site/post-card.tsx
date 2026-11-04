import { cn } from '@/lib/utils';
import { type PostCard as PostCardData } from '@/types/site';
import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { SiteImage } from './site-image';
import { Sparkle } from './ui';

// A fixed time zone, so the server render and the browser agree on the day.
const dateFormat = new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Australia/Adelaide' });

export const formatPostDate = (iso: string) => dateFormat.format(new Date(iso));

/** "12 March 2026 · 4 min read" */
export function PostMeta({ post, className }: { post: Pick<PostCardData, 'publishedAt' | 'readingMinutes'>; className?: string }) {
    return (
        <p className={cn('text-ink-soft text-sm', className)}>
            {post.publishedAt && (
                <>
                    <time dateTime={post.publishedAt}>{formatPostDate(post.publishedAt)}</time>
                    <span aria-hidden="true"> · </span>
                </>
            )}
            {post.readingMinutes} min read
        </p>
    );
}

/** A post in a grid: cover, category, title, excerpt and date. The whole card is one link. */
export function PostCard({ post, headingLevel = 'h3' }: { post: PostCardData; headingLevel?: 'h2' | 'h3' }) {
    const Heading = headingLevel;

    return (
        <article className="group relative flex h-full flex-col">
            <div className="relative aspect-[4/3] overflow-hidden rounded-[1.75rem]">
                {post.cover ? (
                    <SiteImage
                        image={post.cover}
                        sizes="(min-width: 1024px) 24rem, (min-width: 640px) 50vw, 100vw"
                        frame={4 / 3}
                        className="size-full transition-transform duration-700 ease-out group-hover:scale-[1.04]"
                    />
                ) : (
                    <div className="bg-mint flex size-full items-center justify-center">
                        <Sparkle aria-hidden="true" className="text-teal/30 size-16" />
                    </div>
                )}
                {post.category && (
                    <span className="bg-paper/95 text-teal-deep absolute top-4 left-4 rounded-full px-3 py-1 text-xs font-semibold tracking-[0.12em] uppercase">
                        {post.category.name}
                    </span>
                )}
            </div>
            <div className="flex flex-1 flex-col pt-5">
                <PostMeta post={post} />
                <Heading className="font-display text-ink mt-2 text-2xl leading-snug">
                    <Link href={post.path} className="after:absolute after:inset-0 focus-visible:outline-none">
                        {post.title}
                    </Link>
                </Heading>
                {post.excerpt && <p className="text-ink-soft mt-3 line-clamp-3 leading-relaxed">{post.excerpt}</p>}
                <span aria-hidden="true" className="text-teal-deep mt-4 inline-flex items-center gap-1.5 text-sm font-semibold">
                    Read article
                    <ArrowUpRight className="size-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                </span>
            </div>
            {/* The card-wide link's focus ring. */}
            <span
                aria-hidden="true"
                className="group-has-focus-visible:outline-teal pointer-events-none absolute -inset-2 rounded-[2rem] group-has-focus-visible:outline-2"
            />
        </article>
    );
}
