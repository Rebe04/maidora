import { useQuoteHref } from '@/components/site/use-site-navigation';
import { useRichMotion } from '@/hooks/use-media-query';
import { cn } from '@/lib/utils';
import { imageFor, type ContentImages, type HomeContent } from '@/types/content';
import { Check } from 'lucide-react';
import { m, useMotionTemplate, useScroll, useTransform } from 'motion/react';
import { useRef } from 'react';
import { ParallaxSparkle, riseStep, RiseWords } from '../motion';
import { PlanCard } from '../plan-card';
import { SiteImage } from '../site-image';
import { Eyebrow, SiteButton } from '../ui';

/**
 * Home hero (E2): an XXL masked headline, then the photo in a rounded window
 * that opens out to the full width as it scrolls up, with the example cleaning
 * plan floating over it. Phones and reduced motion get the window, still.
 */
export function HeroSection({ content, images }: { content: HomeContent['hero']; images: ContentImages }) {
    const quoteHref = useQuoteHref();
    const frame = useRef<HTMLDivElement>(null);
    const rich = useRichMotion();
    const { scrollYProgress } = useScroll({ target: frame, offset: ['start 0.75', 'start 0.1'] });
    // Matches the still layout's `lg:mx-[4%]` and 2.5rem corners at the start.
    const inset = useTransform(scrollYProgress, [0, 1], [4, 0]);
    const radius = useTransform(scrollYProgress, [0, 1], [40, 0]);
    const clipPath = useMotionTemplate`inset(0% ${inset}% 0% ${inset}% round ${radius}px)`;
    const scale = useTransform(scrollYProgress, [0, 1], [1.1, 1]);
    const image = imageFor(images, content.image);
    // The window is taller than wide on phones (and portrait tablets), so a landscape photo is drawn wider than the screen.
    const ratio = image && image.height ? (image.width / image.height).toFixed(2) : null;
    const sizes =
        ratio && Number(ratio) > 1
            ? `(min-width: 1024px) and (orientation: landscape) 100vw, (min-width: 1024px) calc(58rem * ${ratio}), (orientation: portrait) calc(60vh * ${ratio}), 100vw`
            : '100vw';

    return (
        <section className="pb-16 lg:pb-24">
            {/* CSS entrances (not Motion): the copy is visible before hydration. */}
            <div className="mx-auto max-w-7xl px-5 pt-10 sm:px-8 lg:pt-14">
                <div className="rise-in">
                    <Eyebrow>{content.eyebrow}</Eyebrow>
                </div>
                <h1 className="font-display text-ink mt-6 text-[clamp(2.8rem,6.6vw,6.25rem)] leading-[0.96] tracking-[-0.03em] text-balance">
                    <RiseWords text={content.title} />{' '}
                    <em className="text-teal-deep">
                        <RiseWords text={content.title_emphasis} start={content.title.split(' ').length} />
                    </em>
                </h1>

                <div className="mt-9 grid gap-7 lg:mt-12 lg:grid-cols-12 lg:gap-10">
                    <p
                        className="rise-in font-display text-ink text-xl leading-snug italic sm:text-2xl lg:col-span-5 lg:text-[1.75rem]"
                        style={riseStep(2)}
                    >
                        {content.tagline}
                    </p>
                    <div className="rise-in lg:col-span-6 lg:col-start-7" style={riseStep(3)}>
                        <p className="text-ink-soft max-w-xl text-[1.05rem] leading-relaxed">{content.intro}</p>
                        <div className="mt-8 flex flex-wrap gap-3">
                            <SiteButton href={quoteHref} inertia={quoteHref.startsWith('/')}>
                                {content.primary_cta}
                            </SiteButton>
                            <SiteButton href="#services" variant="secondary" arrow={false}>
                                {content.secondary_cta}
                            </SiteButton>
                        </div>
                        <ul className="text-ink-soft mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm font-medium">
                            {content.badges.map((item, index) => (
                                <li key={index} className="flex items-center gap-2">
                                    <span className="bg-mint text-teal-deep flex size-5 items-center justify-center rounded-full">
                                        <Check className="size-3" strokeWidth={3} />
                                    </span>
                                    {item}
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </div>

            <div ref={frame} className="relative mt-12 lg:mt-16">
                {/* Visible from the first paint: the photo is the page's LCP element. */}
                <m.div
                    style={rich ? { clipPath } : undefined}
                    className={cn(
                        'relative mx-3 h-[60vh] min-h-[22rem] overflow-hidden rounded-[1.75rem] sm:mx-4 lg:h-[88vh] lg:max-h-[58rem]',
                        rich ? 'lg:mx-0 lg:rounded-none' : 'lg:mx-[4%] lg:rounded-[2.5rem]',
                    )}
                >
                    <m.div style={rich ? { scale } : undefined} className="size-full">
                        {image ? (
                            <SiteImage image={image} priority sizes={sizes} className="size-full" />
                        ) : (
                            <div className="bg-teal-deep relative size-full">
                                <ParallaxSparkle className="top-[12%] right-[10%] size-72 text-white/[0.08]" turn={60} />
                            </div>
                        )}
                    </m.div>
                    {/* A soft shade at the foot keeps the floating card grounded on bright photos. */}
                    <div
                        aria-hidden="true"
                        className="from-ink/25 pointer-events-none absolute inset-x-0 bottom-0 h-1/3 bg-gradient-to-t to-transparent"
                    />
                </m.div>

                <PlanCard className="z-10 mx-5 -mt-28 sm:mx-auto sm:max-w-md lg:absolute lg:right-[calc(4%+2.5rem)] lg:bottom-12 lg:mx-0 lg:mt-0 lg:w-[25rem]" />
            </div>
        </section>
    );
}
