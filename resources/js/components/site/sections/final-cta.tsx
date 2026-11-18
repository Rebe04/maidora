import { useQuoteHref } from '@/components/site/use-site-navigation';
import { imageFor, type ContentImages, type HomeContent } from '@/types/content';
import { m } from 'motion/react';
import { useOnlineBooking } from '../booking/links';
import { fadeUp, inView, MaskedWords, ParallaxSparkle, stagger } from '../motion';
import { SiteImage } from '../site-image';
import { SiteButton, Sparkle } from '../ui';

/** `quoteHref`: pages without the quote form send the main button to the home page's. */
export function FinalCta({
    content,
    images,
    quoteHref = '#quote',
}: {
    content: HomeContent['final_cta'];
    images: ContentImages;
    quoteHref?: string;
}) {
    const booking = useOnlineBooking();
    // `quoteHref` is the form's address; while the form is hidden the button follows it elsewhere.
    const target = useQuoteHref(quoteHref);
    if (!content.visible) return null;

    const image = imageFor(images, content.image);

    return (
        <section className="px-3 pb-3 sm:px-4 sm:pb-4">
            <div className="bg-teal-deep relative overflow-hidden rounded-[2.5rem] px-5 py-24 text-white sm:px-8 lg:py-32">
                {image && (
                    <SiteImage
                        image={image}
                        tone="duotone"
                        decorative
                        sizes="100vw"
                        className="absolute inset-0 size-full bg-transparent opacity-[0.22] mix-blend-luminosity"
                    />
                )}
                <ParallaxSparkle className="-right-20 -bottom-28 size-[28rem] text-white/[0.07]" range={90} turn={70} />
                <ParallaxSparkle className="top-14 left-[8%] size-5 text-white/30" range={40} turn={180} />
                <ParallaxSparkle className="top-[30%] right-[12%] size-3 text-white/30" range={70} turn={-180} />

                <m.div {...inView} variants={stagger(0.12)} className="relative mx-auto max-w-4xl text-center">
                    <m.p variants={fadeUp} className="font-display text-mint text-xl italic sm:text-2xl">
                        {content.kicker}
                    </m.p>
                    <m.h2
                        variants={stagger(0.06)}
                        className="font-display mt-5 text-[clamp(2.4rem,5vw,4.4rem)] leading-[1.02] tracking-[-0.02em] text-balance"
                    >
                        <MaskedWords text={content.title} />
                    </m.h2>
                    <m.p variants={fadeUp} className="mx-auto mt-6 max-w-2xl text-lg leading-relaxed text-white/85">
                        {content.body}
                    </m.p>
                    <m.div variants={fadeUp} className="mt-10 flex flex-wrap justify-center gap-3">
                        <SiteButton href={target} inertia={target.startsWith('/')} variant="light">
                            {content.primary_cta}
                        </SiteButton>
                        {booking.enabled && (
                            <SiteButton href="/book" inertia variant="outline-light" arrow={false}>
                                Book online
                            </SiteButton>
                        )}
                        <SiteButton href="/services" variant="outline-light" arrow={false}>
                            {content.secondary_cta}
                        </SiteButton>
                    </m.div>
                    <m.ul variants={fadeUp} className="mt-12 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm text-white/80">
                        {content.items.map((item, index) => (
                            <li key={index} className="flex items-center gap-2">
                                <Sparkle className="text-mint size-2.5" />
                                {item}
                            </li>
                        ))}
                    </m.ul>
                </m.div>
            </div>
        </section>
    );
}
