import { type HomeContent } from '@/types/content';
import { type PostCard as PostCardData } from '@/types/site';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { m } from 'motion/react';
import { fadeUp, inView, Reveal, stagger } from '../motion';
import { PostCard } from '../post-card';
import { Eyebrow, SectionTitle } from '../ui';

/** Home: the three newest articles. Renders nothing while hidden or before the first article. */
export function LatestPosts({ content, posts }: { content: HomeContent['blog']; posts: PostCardData[] }) {
    if (!content.visible || posts.length === 0) return null;

    return (
        <section id="blog" className="mx-auto max-w-7xl scroll-mt-24 px-5 py-24 sm:px-8 lg:py-32">
            <Reveal className="flex flex-wrap items-end justify-between gap-6">
                <div className="max-w-2xl">
                    <Eyebrow>{content.eyebrow}</Eyebrow>
                    <SectionTitle>{content.title}</SectionTitle>
                </div>
                <Link href="/blog" className="text-teal-deep inline-flex items-center gap-1.5 font-semibold hover:underline">
                    {content.cta}
                    <ArrowRight aria-hidden="true" className="size-4" />
                </Link>
            </Reveal>
            <m.ul {...inView} variants={stagger(0.08)} role="list" className="mt-12 grid gap-x-8 gap-y-14 sm:grid-cols-2 lg:grid-cols-3">
                {posts.map((post) => (
                    <m.li key={post.id} variants={fadeUp}>
                        <PostCard post={post} />
                    </m.li>
                ))}
            </m.ul>
        </section>
    );
}
