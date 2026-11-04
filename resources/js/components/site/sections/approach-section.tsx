import { imageFor, type ContentImages, type HomeContent } from '@/types/content';
import { X } from 'lucide-react';
import { m } from 'motion/react';
import { useId } from 'react';
import { fadeUp, inView, ParallaxSparkle, Reveal, stagger, WipeReveal } from '../motion';
import { SiteImage } from '../site-image';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '../ui';

/** A slowly turning round stamp, set against the arched photo. */
function Stamp() {
    const circle = `${useId()}-circle`;

    return (
        <span
            aria-hidden="true"
            className="bg-paper text-teal-deep absolute -bottom-8 -left-3 flex size-32 items-center justify-center rounded-full shadow-[0_20px_50px_-24px_rgba(6,40,35,0.5)] sm:-left-8 sm:size-36"
        >
            <svg viewBox="0 0 120 120" className="stamp-spin absolute inset-2">
                <defs>
                    <path id={circle} d="M60 60m-46 0a46 46 0 1 1 92 0a46 46 0 1 1-92 0" />
                </defs>
                <text className="fill-current text-[10.5px] font-semibold tracking-[0.32em] uppercase">
                    <textPath href={`#${circle}`} textLength="286" lengthAdjust="spacing">
                        More time · Less to do · More time · Less to do ·
                    </textPath>
                </text>
            </svg>
            <Sparkle className="size-6" />
        </span>
    );
}

/** "A clean home should give you time back": the promise, beside an arched window photo. */
export function ApproachSection({ content, images }: { content: HomeContent['approach']; images: ContentImages }) {
    if (!content.visible) return null;

    const image = imageFor(images, content.image);

    return (
        <section className="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-32">
            <div className="grid items-center gap-16 lg:grid-cols-12 lg:gap-10">
                <div className="lg:col-span-6">
                    <Reveal>
                        <Eyebrow>{content.eyebrow}</Eyebrow>
                        <SectionTitle>{content.title}</SectionTitle>
                        <blockquote className="border-teal font-display text-teal-deep mt-9 border-l-2 pl-6 text-2xl leading-snug italic sm:text-[1.75rem]">
                            {content.quote}
                        </blockquote>
                        <p className="text-ink-soft mt-8 text-lg leading-relaxed">{content.body}</p>
                    </Reveal>

                    <m.ul {...inView} variants={stagger(0.15, 0.2)} className="divide-line border-line mt-9 divide-y border-y">
                        {content.not_list.map((item, index) => (
                            <m.li key={index} variants={fadeUp} className="flex items-center gap-4 py-4">
                                <span className="bg-sand text-ink-soft flex size-8 shrink-0 items-center justify-center rounded-full">
                                    <X className="size-4" />
                                </span>
                                <span className="text-ink-soft text-lg">{item}</span>
                            </m.li>
                        ))}
                        <m.li variants={fadeUp} className="flex items-center gap-4 py-4">
                            <m.span
                                variants={{
                                    hidden: { scale: 0, rotate: -90 },
                                    visible: { scale: 1, rotate: 0, transition: { type: 'spring', stiffness: 260, damping: 14 } },
                                }}
                                className="bg-teal-deep flex size-8 shrink-0 items-center justify-center rounded-full text-white"
                            >
                                <Sparkle className="size-3.5" />
                            </m.span>
                            <span className="text-ink text-lg font-semibold">{content.promise}</span>
                        </m.li>
                    </m.ul>
                    <SiteButton href="#services" className="mt-8">
                        {content.cta}
                    </SiteButton>
                </div>

                <div className="relative mx-auto w-full max-w-md lg:col-span-5 lg:col-start-8 lg:max-w-none">
                    {image ? (
                        <WipeReveal className="aspect-[4/5]">
                            <SiteImage
                                image={image}
                                sizes="(min-width: 1024px) 34rem, 90vw"
                                frame={4 / 5}
                                className="size-full rounded-t-full rounded-b-[2rem]"
                            />
                        </WipeReveal>
                    ) : (
                        <div className="bg-mint relative aspect-[4/5] overflow-hidden rounded-t-full rounded-b-[2rem]">
                            <ParallaxSparkle className="top-1/3 left-1/4 size-48 text-white" turn={90} />
                        </div>
                    )}
                    <Stamp />
                </div>
            </div>
        </section>
    );
}
