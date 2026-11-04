import { money } from '@/components/site/format';
import { ParallaxMedia, ParallaxSparkle, Reveal, riseStep, RiseWords, WipeReveal } from '@/components/site/motion';
import { usePagePreview } from '@/components/site/preview';
import { selectQuoteService } from '@/components/site/quote-events';
import { FinalCta } from '@/components/site/sections/final-cta';
import { QuoteSection } from '@/components/site/sections/quote-section';
import { SERVICE_ICONS } from '@/components/site/service-icons';
import { SiteImage } from '@/components/site/site-image';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { cn } from '@/lib/utils';
import { imageFor, type ContentImages, type PageSeo, type ServicesContent, type SharedBlockProps } from '@/types/content';
import { type Contact, type Service } from '@/types/site';
import { Head } from '@inertiajs/react';

interface ServicesIndexProps extends SharedBlockProps {
    content: ServicesContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    /** Lowest "from" price by service slug; empty while prices are hidden. */
    fromPrices: Record<string, number>;
    preview?: boolean;
}

function ServiceCard({ service, index, content, from }: { service: Service; index: number; content: ServicesContent['list']; from?: number }) {
    const Icon = SERVICE_ICONS[service.icon];
    const flipped = index % 2 === 1;

    return (
        <li className="grid items-center gap-8 lg:grid-cols-12 lg:gap-14">
            <WipeReveal className={cn('aspect-[4/3] overflow-hidden rounded-[2rem] lg:col-span-7', flipped && 'lg:order-2')}>
                {service.image ? (
                    <SiteImage image={service.image} sizes="(min-width: 1024px) 44rem, 100vw" frame={4 / 3} className="size-full" />
                ) : (
                    <div className="bg-mint text-teal-deep flex size-full items-center justify-center">
                        <Icon aria-hidden="true" className="size-20" strokeWidth={1.25} />
                    </div>
                )}
            </WipeReveal>

            <Reveal className="lg:col-span-5">
                <div className="flex items-center gap-4">
                    <span className="font-display text-teal text-3xl italic">{String(index + 1).padStart(2, '0')}</span>
                    <span className="bg-line h-px flex-1" aria-hidden="true" />
                    <span className="bg-mint text-teal-deep flex size-11 items-center justify-center rounded-2xl">
                        <Icon aria-hidden="true" className="size-5" strokeWidth={1.75} />
                    </span>
                </div>
                <p className="text-teal-deep mt-6 text-xs font-semibold tracking-[0.18em] uppercase">{service.tag}</p>
                <h3 className="font-display text-ink mt-3 text-[clamp(2rem,3.4vw,2.9rem)] leading-[1.02] tracking-[-0.02em]">{service.title}</h3>
                <p className="text-ink-soft mt-5 leading-relaxed">{service.summary}</p>
                {service.highlights.length > 0 && (
                    <ul className="mt-6 space-y-2.5">
                        {service.highlights.slice(0, 3).map((highlight) => (
                            <li key={highlight} className="text-ink flex gap-3">
                                <Sparkle aria-hidden="true" className="text-teal mt-1.5 size-3 shrink-0" />
                                {highlight}
                            </li>
                        ))}
                    </ul>
                )}
                {from !== undefined && (
                    <p className="border-line mt-7 flex flex-wrap items-baseline gap-x-2 border-t pt-5">
                        <span className="text-ink-soft text-sm">{content.price_label}</span>
                        <span className="font-display text-ink text-3xl">{money(from)}</span>
                        <span className="text-ink-soft basis-full text-xs">{content.price_note}</span>
                    </p>
                )}
                <SiteButton href={service.path} inertia className="mt-8">
                    {content.card_cta} {service.shortTitle}
                </SiteButton>
            </Reveal>
        </li>
    );
}

export default function ServicesIndex({
    content: published,
    images: publishedImages,
    seo,
    services,
    contact,
    fromPrices,
    blocks,
    blockImages,
    preview = false,
}: ServicesIndexProps) {
    const { content, images } = usePagePreview(published, publishedImages, preview);
    const photo = imageFor(images, content.hero.image);

    return (
        <SiteLayout services={services} contact={contact} quoteOnPage>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="relative overflow-clip">
                {!photo && <ParallaxSparkle className="text-teal/[0.08] top-16 right-[6%] hidden size-72 lg:block" turn={60} />}
                <div
                    className={cn(
                        'mx-auto grid max-w-7xl gap-12 px-5 pt-14 pb-20 sm:px-8 lg:pt-20 lg:pb-28',
                        photo && 'lg:grid-cols-12 lg:items-center lg:gap-10',
                    )}
                >
                    <div className={photo ? 'lg:col-span-7' : 'max-w-4xl'}>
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
                        <div className="rise-in mt-9 flex flex-wrap gap-3" style={riseStep(3)}>
                            <SiteButton href="#quote">{content.hero.primary_cta}</SiteButton>
                            <SiteButton href="#all-services" variant="secondary" arrow={false}>
                                {content.hero.secondary_cta}
                            </SiteButton>
                        </div>
                    </div>
                    {photo && (
                        <div className="lg:col-span-5">
                            <ParallaxMedia range={60} className="aspect-[4/5] rounded-[2.5rem]">
                                <SiteImage image={photo} priority sizes="(min-width: 1024px) 32rem, 100vw" frame={4 / 5} className="size-full" />
                            </ParallaxMedia>
                        </div>
                    )}
                </div>
            </section>

            <section id="all-services" className="border-line/70 bg-paper scroll-mt-24 border-t py-24 lg:py-32">
                <div className="mx-auto max-w-7xl px-5 sm:px-8">
                    <Reveal className="max-w-2xl">
                        <Eyebrow>{content.list.eyebrow}</Eyebrow>
                        <SectionTitle>{content.list.title}</SectionTitle>
                        <p className="text-ink-soft mt-5 text-lg leading-relaxed">{content.list.intro}</p>
                    </Reveal>

                    <ol role="list" className="mt-16 space-y-24 lg:mt-20 lg:space-y-32">
                        {services.map((service, index) => (
                            <ServiceCard key={service.slug} service={service} index={index} content={content.list} from={fromPrices[service.slug]} />
                        ))}
                    </ol>

                    <Reveal
                        id="services-help"
                        className="bg-teal-night text-linen relative mt-24 overflow-hidden rounded-[2rem] p-8 sm:p-12 lg:mt-32 lg:flex lg:items-center lg:justify-between lg:gap-10"
                    >
                        <Sparkle aria-hidden="true" className="absolute -right-12 -bottom-16 size-64 text-white/[0.05]" />
                        <div className="relative max-w-2xl">
                            <h2 className="font-display text-3xl text-white sm:text-4xl">{content.help.title}</h2>
                            <p className="text-linen/80 mt-4 leading-relaxed">{content.help.body}</p>
                        </div>
                        <SiteButton
                            href="#quote"
                            variant="light"
                            className="relative mt-8 shrink-0 lg:mt-0"
                            onClick={() => selectQuoteService('unsure')}
                        >
                            {content.help.cta}
                        </SiteButton>
                    </Reveal>
                </div>
            </section>

            <QuoteSection services={services} content={blocks.quote} />
            <FinalCta content={blocks.final_cta} images={blockImages} />
        </SiteLayout>
    );
}
