import { useQuoteHref } from '@/components/site/use-site-navigation';
import { useRichMotion } from '@/hooks/use-media-query';
import { cn } from '@/lib/utils';
import { imageFor, type ContentImages, type HomeContent } from '@/types/content';
import { m, useScroll, useTransform, type MotionValue } from 'motion/react';
import { useRef } from 'react';
import { Reveal } from '../motion';
import { SiteImage } from '../site-image';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '../ui';

type Step = HomeContent['steps']['steps'][number];

function StepCard({
    step,
    index,
    total,
    progress,
    rich,
    images,
}: {
    step: Step;
    index: number;
    total: number;
    progress: MotionValue<number>;
    rich: boolean;
    images: ContentImages;
}) {
    const image = imageFor(images, step.image);
    const last = index === total - 1;
    // Each card settles back a little as the ones after it stack on top.
    const scale = useTransform(progress, [index / total, 1], [1, 1 - (total - 1 - index) * 0.04]);

    // The list item itself pins, so every card shares the list as its sticky container.
    return (
        <li className="lg:sticky" style={{ top: `calc(7rem + ${index * 1.75}rem)` }}>
            <Reveal>
                <m.article
                    style={rich ? { scale } : undefined}
                    className={cn(
                        'grid origin-top overflow-hidden rounded-[2rem] border md:grid-cols-2 lg:min-h-[26rem]',
                        last ? 'bg-teal-deep border-teal-deep text-white' : 'border-line bg-paper shadow-[0_-24px_60px_-40px_rgba(15,59,53,0.35)]',
                    )}
                >
                    <div className="flex flex-col p-7 sm:p-10">
                        <div className="flex items-center gap-4">
                            <span
                                className={cn(
                                    'font-display flex size-14 items-center justify-center rounded-full border text-xl',
                                    last ? 'border-white/30 text-white' : 'border-teal/50 text-teal-deep',
                                )}
                            >
                                {last ? <Sparkle className="size-5" /> : String(index + 1).padStart(2, '0')}
                            </span>
                            <p className={cn('text-xs font-semibold tracking-[0.18em] uppercase', last ? 'text-mint' : 'text-teal-deep')}>
                                Step {String(index + 1).padStart(2, '0')}
                            </p>
                        </div>
                        <h3 className="font-display mt-auto pt-10 text-[clamp(1.9rem,3vw,2.75rem)] leading-[1.05]">{step.title}</h3>
                        <p className={cn('mt-4 max-w-md text-lg leading-relaxed', last ? 'text-white/85' : 'text-ink-soft')}>{step.body}</p>
                    </div>
                    {image ? (
                        <SiteImage
                            image={image}
                            sizes="(min-width: 768px) 40rem, 100vw"
                            frame={4 / 3}
                            className="aspect-[4/3] md:aspect-auto md:h-full"
                        />
                    ) : (
                        <div aria-hidden="true" className={cn('hidden items-center justify-center md:flex', last ? 'bg-white/10' : 'bg-mint')}>
                            <span className={cn('font-display text-[9rem] leading-none italic', last ? 'text-white/30' : 'text-teal/30')}>
                                {String(index + 1).padStart(2, '0')}
                            </span>
                        </div>
                    )}
                </m.article>
            </Reveal>
        </li>
    );
}

/**
 * How it works (E7): on desktop each step pins and the next one stacks over it.
 * Phones get the same cards as a plain list.
 */
export function StepsSection({ content, images }: { content: HomeContent['steps']; images: ContentImages }) {
    const quoteHref = useQuoteHref();
    const stack = useRef<HTMLOListElement>(null);
    const rich = useRichMotion();
    const { scrollYProgress } = useScroll({ target: stack, offset: ['start 0.3', 'end end'] });

    if (!content.visible) return null;

    return (
        <section id="how-it-works" className="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-32">
            <Reveal className="flex flex-col gap-8 md:flex-row md:items-end md:justify-between">
                <div>
                    <Eyebrow>{content.eyebrow}</Eyebrow>
                    <SectionTitle>{content.title}</SectionTitle>
                </div>
                <SiteButton href={quoteHref} inertia={quoteHref.startsWith('/')} className="self-start md:self-auto">
                    {content.cta}
                </SiteButton>
            </Reveal>

            <ol ref={stack} className="mt-14 space-y-6 lg:space-y-16">
                {content.steps.map((step, index) => (
                    <StepCard
                        key={index}
                        step={step}
                        index={index}
                        total={content.steps.length}
                        progress={scrollYProgress}
                        rich={rich}
                        images={images}
                    />
                ))}
            </ol>
        </section>
    );
}
