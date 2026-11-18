import { cn } from '@/lib/utils';
import { type HomeContent, type Review } from '@/types/content';
import { ArrowLeft, ArrowRight, ArrowUpRight, Star } from 'lucide-react';
import { m } from 'motion/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { fadeUp, inView, Reveal, stagger } from '../motion';
import { Eyebrow, SectionTitle } from '../ui';

function Stars({ rating, className }: { rating: number; className?: string }) {
    return (
        <span className={cn('flex gap-0.5', className)} aria-label={`${rating} out of 5 stars`} role="img">
            {[1, 2, 3, 4, 5].map((star) => (
                <Star
                    key={star}
                    aria-hidden="true"
                    className={cn('size-4', star <= rating ? 'fill-teal-deep text-teal-deep' : 'fill-line text-line')}
                    strokeWidth={1.5}
                />
            ))}
        </span>
    );
}

function ReviewCard({ review }: { review: Review }) {
    const byline = [review.location, review.service].filter(Boolean).join(' · ');

    return (
        <figure className="border-line/80 bg-paper relative flex h-full flex-col rounded-[2rem] border p-7 sm:p-8">
            <span
                aria-hidden="true"
                className="font-display text-mint pointer-events-none absolute top-3 right-7 text-[6rem] leading-none select-none"
            >
                &rdquo;
            </span>
            <Stars rating={Number(review.rating) || 5} />
            <blockquote className="text-ink relative mt-5 flex-1 text-lg leading-relaxed">
                <p>{review.text}</p>
            </blockquote>
            <figcaption className="border-line/70 mt-7 border-t pt-5">
                <span className="font-display text-ink block text-xl leading-tight">{review.name}</span>
                {byline && <span className="text-ink-soft mt-1 block text-sm">{byline}</span>}
            </figcaption>
        </figure>
    );
}

/**
 * Home, right after the hero: what customers say (entered by the owner in Pages).
 * Renders nothing while hidden or before the first review. When the cards don't
 * fit, the row swipes and shows arrows.
 */
export function ReviewsSection({ content, reviewUrl }: { content: HomeContent['reviews']; reviewUrl?: string | null }) {
    const reviews = content.items.filter((review) => review.text.trim() !== '' && review.name.trim() !== '');
    const row = useRef<HTMLUListElement>(null);
    const [edges, setEdges] = useState({ start: true, end: true });

    const measure = useCallback(() => {
        const list = row.current;
        if (!list) return;
        setEdges({ start: list.scrollLeft <= 4, end: list.scrollLeft + list.clientWidth >= list.scrollWidth - 4 });
    }, []);

    useEffect(() => {
        measure();
        window.addEventListener('resize', measure);

        return () => window.removeEventListener('resize', measure);
    }, [measure, reviews.length]);

    if (!content.visible || reviews.length === 0) return null;

    const average = reviews.reduce((sum, review) => sum + (Number(review.rating) || 5), 0) / reviews.length;
    const scrollBy = (direction: 1 | -1) => {
        const list = row.current;
        list?.scrollBy({ left: direction * list.clientWidth * 0.9, behavior: 'smooth' });
    };
    const arrowClass =
        'border-line text-ink hover:border-teal-deep hover:text-teal-deep focus-visible:outline-teal flex size-11 cursor-pointer items-center justify-center rounded-full border transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-default disabled:opacity-35 disabled:hover:border-line disabled:hover:text-ink';

    return (
        <section id="reviews" aria-labelledby="reviews-title" className="mx-auto max-w-7xl scroll-mt-24 px-5 py-24 sm:px-8 lg:py-32">
            <Reveal className="flex flex-wrap items-end justify-between gap-8">
                <div className="max-w-2xl">
                    <Eyebrow>{content.eyebrow}</Eyebrow>
                    <SectionTitle>
                        <span id="reviews-title">{content.title}</span>
                    </SectionTitle>
                    {content.intro && <p className="text-ink-soft mt-5 text-lg leading-relaxed">{content.intro}</p>}
                </div>
                <div className="flex items-center gap-5">
                    <div className="text-right">
                        <p className="font-display text-ink text-4xl leading-none">{average.toFixed(1)}</p>
                        <Stars rating={Math.round(average)} className="mt-2 justify-end" />
                        <p className="text-ink-soft mt-1 text-xs tracking-[0.14em] uppercase">
                            {reviews.length} {reviews.length === 1 ? 'review' : 'reviews'}
                        </p>
                    </div>
                    {reviewUrl && (
                        <a
                            href={reviewUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="text-teal-deep inline-flex items-center gap-1.5 self-end font-semibold hover:underline"
                        >
                            {content.link}
                            <ArrowUpRight aria-hidden="true" className="size-4" />
                        </a>
                    )}
                </div>
            </Reveal>

            <m.ul
                ref={row}
                {...inView}
                variants={stagger(0.08)}
                role="list"
                onScroll={measure}
                className="-mx-5 mt-12 flex snap-x snap-mandatory gap-5 overflow-x-auto scroll-smooth px-5 pb-4 [scrollbar-width:none] sm:-mx-8 sm:px-8 [&::-webkit-scrollbar]:hidden"
            >
                {reviews.map((review, index) => (
                    <m.li
                        key={`${review.name}-${index}`}
                        variants={fadeUp}
                        className="w-[85%] shrink-0 snap-start sm:w-[calc(50%-0.625rem)] lg:w-[calc((100%-2.5rem)/3)]"
                    >
                        <ReviewCard review={review} />
                    </m.li>
                ))}
            </m.ul>

            {!(edges.start && edges.end) && (
                <div className="mt-6 flex justify-end gap-3">
                    <button type="button" onClick={() => scrollBy(-1)} disabled={edges.start} className={arrowClass}>
                        <ArrowLeft aria-hidden="true" className="size-5" />
                        <span className="sr-only">Previous reviews</span>
                    </button>
                    <button type="button" onClick={() => scrollBy(1)} disabled={edges.end} className={arrowClass}>
                        <ArrowRight aria-hidden="true" className="size-5" />
                        <span className="sr-only">More reviews</span>
                    </button>
                </div>
            )}
        </section>
    );
}
