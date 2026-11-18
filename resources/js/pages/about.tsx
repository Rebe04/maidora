import { fadeUp, inView, ParallaxMedia, Reveal, riseStep, RiseWords, stagger, WipeReveal } from '@/components/site/motion';
import { PhotoMarquee } from '@/components/site/photo-marquee';
import { usePagePreview } from '@/components/site/preview';
import { FinalCta } from '@/components/site/sections/final-cta';
import { SiteImage } from '@/components/site/site-image';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '@/components/site/ui';
import { useIsShown } from '@/components/site/use-site-navigation';
import SiteLayout from '@/layouts/site-layout';
import { cn } from '@/lib/utils';
import { imageFor, type AboutContent, type AboutIcon, type ContentImages, type PageSeo, type SharedBlockProps } from '@/types/content';
import { type SiteImageData } from '@/types/media';
import { type Contact, type Service } from '@/types/site';
import { Head } from '@inertiajs/react';
import { Clock, Heart, House, Leaf, MapPin, ShieldCheck, Sparkles, type LucideIcon } from 'lucide-react';
import { m } from 'motion/react';

interface AboutProps extends SharedBlockProps {
    content: AboutContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    preview?: boolean;
}

const VALUE_ICONS: Record<AboutIcon, LucideIcon> = {
    heart: Heart,
    shield: ShieldCheck,
    sparkles: Sparkles,
    clock: Clock,
    leaf: Leaf,
    home: House,
};

const REGIONS = ['Northern', 'Eastern', 'Southern', 'Western'];

export default function About({
    content: published,
    images: publishedImages,
    seo,
    services,
    contact,
    blocks,
    blockImages,
    preview = false,
}: AboutProps) {
    const { content, images } = usePagePreview(published, publishedImages, preview);
    const shown = useIsShown();
    const heroPhoto = imageFor(images, content.hero.image);
    const storyPhoto = imageFor(images, content.story.image);
    const gallery = content.gallery.photos.map((photo) => imageFor(images, photo.image)).filter((photo): photo is SiteImageData => photo !== null);

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="relative overflow-clip">
                <div
                    className={cn(
                        'mx-auto grid max-w-7xl gap-12 px-5 pt-14 pb-20 sm:px-8 lg:pt-20 lg:pb-28',
                        heroPhoto && 'lg:grid-cols-12 lg:items-center lg:gap-10',
                    )}
                >
                    <div className={heroPhoto ? 'lg:col-span-7' : 'max-w-4xl'}>
                        <div className="rise-in">
                            <Eyebrow>{content.hero.eyebrow}</Eyebrow>
                        </div>
                        <h1 className="font-display text-ink mt-6 text-[clamp(2.7rem,6.2vw,5.6rem)] leading-[0.97] tracking-[-0.03em] text-balance">
                            <RiseWords text={content.hero.title} />{' '}
                            <em className="text-teal-deep">
                                <RiseWords text={content.hero.title_emphasis} start={content.hero.title.split(' ').length} />
                            </em>
                        </h1>
                        <p className="rise-in text-ink-soft mt-7 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                            {content.hero.intro}
                        </p>
                    </div>
                    {heroPhoto && (
                        <div className="lg:col-span-5">
                            <ParallaxMedia range={60} className="aspect-[4/5] rounded-[2.5rem]">
                                <SiteImage image={heroPhoto} priority sizes="(min-width: 1024px) 32rem, 100vw" frame={4 / 5} className="size-full" />
                            </ParallaxMedia>
                        </div>
                    )}
                </div>
            </section>

            <section id="story" className="border-line/70 bg-paper scroll-mt-24 border-t py-24 lg:py-32">
                <div className="mx-auto grid max-w-7xl items-center gap-12 px-5 sm:px-8 lg:grid-cols-12 lg:gap-16">
                    {storyPhoto && (
                        <WipeReveal className="mx-auto aspect-[4/5] w-full max-w-md lg:col-span-5 lg:max-w-none">
                            <SiteImage
                                image={storyPhoto}
                                sizes="(min-width: 1024px) 30rem, 90vw"
                                frame={4 / 5}
                                className="size-full rounded-t-full rounded-b-[2rem]"
                            />
                        </WipeReveal>
                    )}
                    <Reveal className={storyPhoto ? 'lg:col-span-6 lg:col-start-7' : 'max-w-3xl'}>
                        <Eyebrow>{content.story.eyebrow}</Eyebrow>
                        <SectionTitle>{content.story.title}</SectionTitle>
                        <div className="text-ink-soft mt-7 space-y-5 text-lg leading-relaxed">
                            {content.story.paragraphs.map((paragraph, index) => (
                                <p key={index}>{paragraph}</p>
                            ))}
                        </div>
                        <p className="font-display text-teal-deep mt-8 flex items-center gap-3 text-2xl italic">
                            <Sparkle aria-hidden="true" className="text-teal size-4 not-italic" />
                            {content.story.signature}
                        </p>
                    </Reveal>
                </div>
            </section>

            <section id="values" className="mx-auto max-w-7xl scroll-mt-24 px-5 py-24 sm:px-8 lg:py-32">
                <Reveal className="max-w-2xl">
                    <Eyebrow>{content.values.eyebrow}</Eyebrow>
                    <SectionTitle>{content.values.title}</SectionTitle>
                </Reveal>
                <m.ul {...inView} variants={stagger(0.1)} role="list" className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    {content.values.items.map((item, index) => {
                        const Icon = VALUE_ICONS[item.icon] ?? Sparkles;

                        return (
                            <m.li key={index} variants={fadeUp} className="border-line bg-paper rounded-[1.75rem] border p-7">
                                <span className="bg-mint text-teal-deep flex size-12 items-center justify-center rounded-2xl">
                                    <Icon aria-hidden="true" className="size-5" strokeWidth={1.75} />
                                </span>
                                <h3 className="font-display text-ink mt-6 text-xl leading-snug">{item.title}</h3>
                                <p className="text-ink-soft mt-3 text-sm leading-relaxed">{item.body}</p>
                            </m.li>
                        );
                    })}
                </m.ul>
            </section>

            <section id="how-we-work" className="scroll-mt-24 px-3 sm:px-4">
                <div className="bg-teal-night text-linen relative overflow-hidden rounded-[2.5rem] px-5 py-20 sm:px-8 lg:py-28">
                    <Sparkle aria-hidden="true" className="absolute -top-16 -right-16 size-80 text-white/[0.04]" />
                    <div className="relative mx-auto max-w-7xl">
                        <Reveal className="max-w-2xl">
                            <Eyebrow tone="light">{content.how.eyebrow}</Eyebrow>
                            <h2 className="font-display mt-5 text-[clamp(2.2rem,4vw,3.4rem)] leading-[1.05] tracking-[-0.02em] text-white">
                                {content.how.title}
                            </h2>
                        </Reveal>
                        <m.ol {...inView} variants={stagger(0.12)} role="list" className="mt-14 grid gap-10 sm:grid-cols-2 lg:grid-cols-4 lg:gap-8">
                            {content.how.steps.map((step, index) => (
                                <m.li key={index} variants={fadeUp} className="border-t border-white/15 pt-6">
                                    <span className="font-display text-mint text-4xl italic">{String(index + 1).padStart(2, '0')}</span>
                                    <h3 className="font-display mt-4 text-2xl text-white">{step.title}</h3>
                                    <p className="text-linen/75 mt-3 leading-relaxed">{step.body}</p>
                                </m.li>
                            ))}
                        </m.ol>
                    </div>
                </div>
            </section>

            {gallery.length > 0 && (
                <section id="gallery" className="scroll-mt-24 py-24 lg:py-32">
                    <Reveal className="mx-auto max-w-7xl px-5 sm:px-8">
                        <Eyebrow>{content.gallery.eyebrow}</Eyebrow>
                        <SectionTitle>{content.gallery.title}</SectionTitle>
                    </Reveal>
                    <div className="mt-12">
                        <PhotoMarquee photos={gallery} label={content.gallery.title} />
                    </div>
                </section>
            )}

            <section id="about-areas" className={cn('mx-auto max-w-7xl scroll-mt-24 px-5 sm:px-8', gallery.length > 0 ? 'pb-24' : 'py-24')}>
                <Reveal className="border-line bg-paper grid gap-8 rounded-[2rem] border p-8 sm:p-12 lg:grid-cols-12 lg:items-center">
                    <div className="lg:col-span-7">
                        <Eyebrow>{content.areas.eyebrow}</Eyebrow>
                        <h2 className="font-display text-ink mt-5 text-3xl sm:text-4xl">{content.areas.title}</h2>
                        <p className="text-ink-soft mt-4 leading-relaxed">{content.areas.body}</p>
                        <SiteButton href="/#service-areas" className="mt-7">
                            {content.areas.cta}
                        </SiteButton>
                    </div>
                    <ul role="list" className="grid grid-cols-2 gap-3 lg:col-span-5">
                        {REGIONS.map((region) => (
                            <li key={region} className="bg-linen text-ink flex items-center gap-2 rounded-2xl px-4 py-4 font-medium">
                                <MapPin aria-hidden="true" className="text-teal-deep size-4" />
                                {region}
                            </li>
                        ))}
                    </ul>
                </Reveal>
            </section>

            <section id="about-links" className="mx-auto grid max-w-7xl scroll-mt-24 gap-5 px-5 pb-24 sm:px-8 md:grid-cols-2 lg:pb-32">
                {[
                    { title: content.links.careers_title, body: content.links.careers_body, cta: content.links.careers_cta, href: '/careers' },
                    { title: content.links.contact_title, body: content.links.contact_body, cta: content.links.contact_cta, href: '/contact' },
                ]
                    .filter((card) => shown(card.href))
                    .map((card) => (
                        <Reveal key={card.href} className="bg-mint/60 rounded-[2rem] p-8 sm:p-10">
                            <h2 className="font-display text-ink text-3xl">{card.title}</h2>
                            <p className="text-ink-soft mt-3 leading-relaxed">{card.body}</p>
                            <SiteButton href={card.href} inertia variant="secondary" className="mt-7">
                                {card.cta}
                            </SiteButton>
                        </Reveal>
                    ))}
            </section>

            <FinalCta content={blocks.final_cta} images={blockImages} quoteHref="/#quote" />
        </SiteLayout>
    );
}
