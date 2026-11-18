import { useQuoteHref } from '@/components/site/use-site-navigation';
import { cn } from '@/lib/utils';
import { imageFor, type ContentImages, type HomeContent } from '@/types/content';
import { m, type Variants } from 'motion/react';
import { EASE_OUT, inView, ParallaxMedia, ParallaxSparkle, Reveal, SPRING, stagger } from '../motion';
import { SiteImage } from '../site-image';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '../ui';

const reasonRow: Variants = {
    hidden: { opacity: 0, y: 24 },
    visible: { opacity: 1, y: 0, transition: { duration: 0.7, ease: EASE_OUT } },
};

// The divider draws across as each row arrives.
const divider: Variants = {
    hidden: { scaleX: 0 },
    visible: { scaleX: 1, transition: { duration: 1, ease: EASE_OUT } },
};

const hoverTitle: Variants = {
    hover: { x: 8, transition: SPRING },
};

export function WhySection({ content, images }: { content: HomeContent['why']; images: ContentImages }) {
    const quoteHref = useQuoteHref();
    const image = imageFor(images, content.image);

    if (!content.visible) return null;

    return (
        <section id="why-maidora" className="px-3 sm:px-4">
            <div className="bg-teal-night text-linen relative overflow-clip rounded-[2.5rem] px-5 py-24 sm:px-8 lg:py-32">
                <ParallaxSparkle className="-top-48 -right-48 size-[36rem] text-white/[0.04]" range={120} turn={90} />

                <div className="relative mx-auto max-w-7xl">
                    <Reveal className="grid gap-8 lg:grid-cols-12 lg:items-end">
                        <div className="lg:col-span-8">
                            <Eyebrow tone="light">{content.eyebrow}</Eyebrow>
                            <SectionTitle className="text-white">{content.title}</SectionTitle>
                        </div>
                        <div className="lg:col-span-4 lg:justify-self-end">
                            <SiteButton href={quoteHref} inertia={quoteHref.startsWith('/')} variant="light">
                                {content.cta}
                            </SiteButton>
                        </div>
                    </Reveal>

                    <div className="mt-16 grid gap-12 lg:grid-cols-12 lg:gap-10">
                        <m.ol {...inView} variants={stagger(0.12)} className={image ? 'lg:col-span-7' : 'lg:col-span-12'}>
                            {content.reasons.map((reason, index) => (
                                <m.li key={index} variants={reasonRow} whileHover="hover" className="group relative">
                                    {index === 0 && (
                                        <m.span
                                            variants={divider}
                                            aria-hidden="true"
                                            className="absolute inset-x-0 top-0 h-px origin-left bg-white/15"
                                        />
                                    )}
                                    <div
                                        className={cn(
                                            'grid gap-3 py-8 md:grid-cols-12 md:gap-x-8',
                                            image ? 'md:gap-y-3 md:py-8' : 'md:gap-y-8 md:py-10',
                                        )}
                                    >
                                        <span className="font-display text-mint/60 text-lg italic md:col-span-1">
                                            {String(index + 1).padStart(2, '0')}
                                        </span>
                                        <m.h3
                                            variants={hoverTitle}
                                            className={cn(
                                                'font-display flex items-center gap-3 text-2xl text-white sm:text-3xl',
                                                image ? 'md:col-span-11' : 'md:col-span-5',
                                            )}
                                        >
                                            {reason.title}
                                            <span className="text-teal inline-flex scale-90 opacity-0 transition duration-300 group-hover:rotate-90 group-hover:opacity-100 motion-reduce:transition-none">
                                                <Sparkle className="size-3.5" />
                                            </span>
                                        </m.h3>
                                        <p
                                            className={cn(
                                                'text-linen/75 text-[1.05rem] leading-relaxed',
                                                image ? 'md:col-span-11 md:col-start-2' : 'md:col-span-6 md:pt-1.5',
                                            )}
                                        >
                                            {reason.body}
                                        </p>
                                    </div>
                                    <m.span
                                        variants={divider}
                                        aria-hidden="true"
                                        className="absolute inset-x-0 bottom-0 h-px origin-left bg-white/15"
                                    />
                                </m.li>
                            ))}
                        </m.ol>

                        {image && (
                            <div className="lg:col-span-4 lg:col-start-9">
                                {/* Sticks beside the list while the photo drifts inside its frame. */}
                                <div className="lg:sticky lg:top-28">
                                    <ParallaxMedia range={70} className="aspect-[4/5] rounded-[2rem]">
                                        <SiteImage image={image} sizes="(min-width: 1024px) 26rem, 90vw" frame={4 / 5} className="size-full" />
                                    </ParallaxMedia>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </section>
    );
}
