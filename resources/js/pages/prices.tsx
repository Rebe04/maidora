import { duration, money } from '@/components/site/format';
import { fadeUp, inView, Reveal, riseStep, RiseWords, stagger } from '@/components/site/motion';
import { usePagePreview } from '@/components/site/preview';
import { FaqSection } from '@/components/site/sections/faq-section';
import { FinalCta } from '@/components/site/sections/final-cta';
import { QuoteSection } from '@/components/site/sections/quote-section';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { type ContentImages, type PageSeo, type PricesContent, type SharedBlockProps } from '@/types/content';
import { type Contact, type Faq, type PublicPrices, type Service } from '@/types/site';
import { Head, Link } from '@inertiajs/react';
import { m } from 'motion/react';
import { lazy, Suspense } from 'react';

// Interactive and below the hero: loaded after the page (§8.6).
const PriceEstimator = lazy(() => import('@/components/site/price-estimator'));

interface PricesPageProps extends SharedBlockProps {
    content: PricesContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    prices: PublicPrices;
    faqs: Faq[];
    preview?: boolean;
}

export default function Prices({
    content: published,
    images: publishedImages,
    seo,
    services,
    contact,
    prices,
    faqs,
    blocks,
    blockImages,
    preview = false,
}: PricesPageProps) {
    const { content } = usePagePreview(published, publishedImages, preview);
    const priced = services.filter((service) => prices.services[service.slug]);
    const showPrices = prices.visible && priced.length > 0;

    return (
        <SiteLayout services={services} contact={contact} quoteOnPage>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="relative overflow-clip">
                <Sparkle aria-hidden="true" className="text-teal/[0.08] absolute top-14 right-[5%] hidden size-64 lg:block" />
                <div className="mx-auto max-w-7xl px-5 pt-14 pb-16 sm:px-8 lg:pt-20 lg:pb-20">
                    <div className="rise-in">
                        <Eyebrow>{content.hero.eyebrow}</Eyebrow>
                    </div>
                    <h1 className="font-display text-ink mt-6 max-w-4xl text-[clamp(2.7rem,6.2vw,5.6rem)] leading-[0.97] tracking-[-0.03em] text-balance">
                        <RiseWords text={content.hero.title} />{' '}
                        <em className="text-teal-deep">
                            <RiseWords text={content.hero.title_emphasis} start={content.hero.title.split(' ').length} />
                        </em>
                    </h1>
                    <p className="rise-in text-ink-soft mt-7 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                        {content.hero.intro}
                    </p>
                </div>
            </section>

            <section id="estimator" className="border-line/70 bg-paper scroll-mt-24 border-t py-20 lg:py-28">
                <div className="mx-auto max-w-7xl px-5 sm:px-8">
                    {showPrices ? (
                        <>
                            <Reveal className="max-w-2xl">
                                <Eyebrow>{content.estimator.eyebrow}</Eyebrow>
                                <SectionTitle>{content.estimator.title}</SectionTitle>
                                <p className="text-ink-soft mt-5 text-lg leading-relaxed">{content.estimator.intro}</p>
                            </Reveal>
                            <div className="mt-12">
                                <Suspense fallback={<div className="bg-linen min-h-96 animate-pulse rounded-[2rem]" aria-hidden="true" />}>
                                    <PriceEstimator services={services} prices={prices} content={content.estimator} />
                                </Suspense>
                            </div>

                            <div id="starting-prices" className="mt-24 scroll-mt-24">
                                <Reveal className="max-w-2xl">
                                    <h2 className="font-display text-ink text-3xl sm:text-4xl">{content.table.title}</h2>
                                    <p className="text-ink-soft mt-3 leading-relaxed">{content.table.intro}</p>
                                </Reveal>
                                <m.ul {...inView} variants={stagger(0.08)} role="list" className="border-line mt-8 divide-y border-y">
                                    {priced.map((service) => (
                                        <m.li key={service.slug} variants={fadeUp}>
                                            <Link
                                                href={service.path}
                                                className="group hover:text-teal-deep flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 py-5 transition-colors"
                                            >
                                                <span className="font-display text-ink group-hover:text-teal-deep text-2xl">{service.title}</span>
                                                <span className="text-ink-soft text-sm">
                                                    {content.table.price_label}{' '}
                                                    <span className="font-display text-ink text-2xl">
                                                        {money(prices.services[service.slug].from)}
                                                    </span>
                                                </span>
                                                <span className="text-ink-soft w-full text-sm">{prices.services[service.slug].rateCard}</span>
                                            </Link>
                                        </m.li>
                                    ))}
                                </m.ul>
                            </div>
                        </>
                    ) : (
                        <Reveal className="bg-teal-night text-linen relative overflow-hidden rounded-[2rem] p-8 sm:p-12 lg:flex lg:items-center lg:justify-between lg:gap-10">
                            <Sparkle aria-hidden="true" className="absolute -right-12 -bottom-16 size-64 text-white/[0.05]" />
                            <div className="relative max-w-2xl">
                                <h2 className="font-display text-3xl text-white sm:text-4xl">{content.hidden.title}</h2>
                                <p className="text-linen/80 mt-4 leading-relaxed">{content.hidden.body}</p>
                            </div>
                            <SiteButton href="#quote" variant="light" className="relative mt-8 shrink-0 lg:mt-0">
                                {content.hidden.cta}
                            </SiteButton>
                        </Reveal>
                    )}
                </div>
            </section>

            <section id="price-factors" className="mx-auto max-w-7xl scroll-mt-24 px-5 py-20 sm:px-8 lg:py-28">
                <Reveal className="max-w-2xl">
                    <Eyebrow>{content.factors.eyebrow}</Eyebrow>
                    <SectionTitle>{content.factors.title}</SectionTitle>
                </Reveal>
                <m.ol {...inView} variants={stagger(0.1)} role="list" className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    {content.factors.items.map((item, index) => (
                        <m.li key={index} variants={fadeUp} className="border-line bg-paper rounded-[1.75rem] border p-7">
                            <span className="font-display text-teal text-3xl italic">{String(index + 1).padStart(2, '0')}</span>
                            <h3 className="font-display text-ink mt-5 text-xl leading-snug">{item.title}</h3>
                            <p className="text-ink-soft mt-3 text-sm leading-relaxed">{item.body}</p>
                        </m.li>
                    ))}
                </m.ol>
            </section>

            {prices.extras.length > 0 && (
                <section id="extras" className="border-line/70 bg-paper scroll-mt-24 border-y py-20 lg:py-24">
                    <div className="mx-auto grid max-w-7xl gap-10 px-5 sm:px-8 lg:grid-cols-12">
                        <Reveal className="lg:col-span-4">
                            <h2 className="font-display text-ink text-3xl sm:text-4xl">{content.extras.title}</h2>
                            <p className="text-ink-soft mt-3 leading-relaxed">{content.extras.intro}</p>
                        </Reveal>
                        <div className="lg:col-span-7 lg:col-start-6">
                            <ul role="list" className="divide-line divide-y">
                                {prices.extras.map((extra) => (
                                    <li key={extra.name} className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 py-4">
                                        <span>
                                            <span className="text-ink block font-semibold">{extra.name}</span>
                                            {extra.description && <span className="text-ink-soft block text-sm">{extra.description}</span>}
                                        </span>
                                        <span className="text-ink-soft text-sm">
                                            {extra.minutes > 0 ? (
                                                <>
                                                    <span className="font-display text-ink text-xl">+{duration(extra.minutes)}</span>
                                                    {extra.unit && ` ${extra.unit}`}
                                                </>
                                            ) : (
                                                content.extras.ask_label
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-ink-soft mt-6 text-xs leading-relaxed">{content.disclaimer.text}</p>
                        </div>
                    </div>
                </section>
            )}
            {prices.extras.length === 0 && (
                <p className="text-ink-soft mx-auto max-w-7xl px-5 pb-16 text-xs leading-relaxed sm:px-8">{content.disclaimer.text}</p>
            )}

            {faqs.length > 0 && <FaqSection faqs={faqs} content={{ ...content.faqs, visible: true }} />}
            <QuoteSection services={services} content={blocks.quote} />
            <FinalCta content={blocks.final_cta} images={blockImages} />
        </SiteLayout>
    );
}
