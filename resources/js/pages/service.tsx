import { bookingHref, useOnlineBooking } from '@/components/site/booking/links';
import { EASE_OUT, fadeUp, inView, ParallaxMedia, ParallaxSparkle, Reveal, riseStep, RiseWords, SPRING, stagger } from '@/components/site/motion';
import { BeforeAfter } from '@/components/site/sections/before-after';
import { FaqSection } from '@/components/site/sections/faq-section';
import { FinalCta } from '@/components/site/sections/final-cta';
import { QuoteSection } from '@/components/site/sections/quote-section';
import { ScopeSection } from '@/components/site/sections/scope-section';
import { ServiceTicker } from '@/components/site/sections/service-ticker';
import { StepsSection } from '@/components/site/sections/steps-section';
import { SERVICE_ICONS } from '@/components/site/service-icons';
import { SiteImage } from '@/components/site/site-image';
import { Eyebrow, SectionTitle, SiteButton, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { cn } from '@/lib/utils';
import { type ContentImages, type SharedBlocks } from '@/types/content';
import { type Contact, type Faq, type Service } from '@/types/site';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, ShieldCheck } from 'lucide-react';
import { m, type Variants } from 'motion/react';

interface ServicePageProps {
    blocks: SharedBlocks;
    images: ContentImages;
    service: Service;
    services: Service[];
    faqs: Faq[];
    contact: Contact;
}

const liftCard: Variants = {
    ...fadeUp,
    hover: { y: -6, transition: SPRING },
};

const nudge: Variants = {
    hover: { x: 4, transition: SPRING },
};

function OtherServices({ services }: { services: Service[] }) {
    return (
        <section className="border-line/70 bg-paper border-t py-24 lg:py-28">
            <div className="mx-auto max-w-7xl px-5 sm:px-8">
                <Reveal>
                    <Eyebrow>More from Maidora</Eyebrow>
                    <SectionTitle>Explore Other Cleaning Services</SectionTitle>
                </Reveal>
                <m.div {...inView} variants={stagger(0.1)} className="mt-12 grid gap-5 md:grid-cols-3">
                    {services.map((service) => {
                        const Icon = SERVICE_ICONS[service.icon];

                        return (
                            <m.div key={service.slug} variants={liftCard} whileHover="hover">
                                <Link
                                    href={service.path}
                                    className="group border-line bg-linen hover:border-teal/60 flex h-full flex-col overflow-hidden rounded-[1.75rem] border transition-[border-color,box-shadow] duration-300 hover:shadow-[0_30px_60px_-36px_rgba(15,59,53,0.45)]"
                                >
                                    {service.image ? (
                                        <SiteImage
                                            image={service.image}
                                            decorative
                                            sizes="(min-width: 768px) 26rem, 100vw"
                                            className="aspect-[16/10] w-full"
                                            imgClassName="transition-transform duration-700 group-hover:scale-105"
                                        />
                                    ) : null}
                                    <div className="flex flex-1 flex-col p-7">
                                        <span className="bg-mint text-teal-deep flex size-11 items-center justify-center rounded-2xl">
                                            <Icon className="size-5" strokeWidth={1.75} />
                                        </span>
                                        <h3 className="font-display mt-6 text-2xl">{service.title}</h3>
                                        <p className="text-teal-deep mt-2 text-xs font-semibold tracking-[0.16em] uppercase">{service.tag}</p>
                                        <span className="text-teal-deep mt-auto inline-flex items-center gap-2 pt-6 font-semibold">
                                            {service.cta}
                                            <m.span variants={nudge} className="inline-flex">
                                                <ArrowRight className="size-4" />
                                            </m.span>
                                        </span>
                                    </div>
                                </Link>
                            </m.div>
                        );
                    })}
                </m.div>
            </div>
        </section>
    );
}

/** `compact` when it overlaps the hero photo. */
function IdealFor({ service, className, compact = false }: { service: Service; className?: string; compact?: boolean }) {
    const Icon = SERVICE_ICONS[service.icon];

    return (
        <m.div
            initial={{ opacity: 0, y: 40 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 1, ease: EASE_OUT, delay: 0.4 }}
            className={className}
        >
            <div
                className={cn(
                    'bg-teal-night text-linen relative overflow-hidden rounded-[2rem] shadow-[0_40px_80px_-40px_rgba(6,40,35,0.7)]',
                    compact ? 'p-7' : 'p-8 sm:p-10',
                )}
            >
                <ParallaxSparkle className="-top-20 -right-20 size-72 text-white/[0.05]" turn={60} />
                <m.span
                    initial={{ scale: 0, rotate: -30 }}
                    animate={{ scale: 1, rotate: 0 }}
                    transition={{ type: 'spring', stiffness: 260, damping: 16, delay: 0.8 }}
                    className={cn('text-mint relative flex items-center justify-center rounded-2xl bg-white/10', compact ? 'size-11' : 'size-14')}
                >
                    <Icon className={compact ? 'size-5' : 'size-6'} strokeWidth={1.75} />
                </m.span>
                <p className={cn('text-mint relative text-xs font-semibold tracking-[0.18em] uppercase', compact ? 'mt-6' : 'mt-8')}>Ideal for</p>
                <m.ul initial="hidden" animate="visible" variants={stagger(0.15, 0.9)} className="relative mt-4 space-y-4">
                    {service.highlights.map((highlight, index) => (
                        <m.li
                            key={index}
                            variants={fadeUp}
                            className={cn('font-display flex gap-3 leading-snug text-white', compact ? 'text-lg sm:text-xl' : 'text-xl sm:text-2xl')}
                        >
                            <Sparkle className="text-teal mt-2 size-3 shrink-0" />
                            {highlight}
                        </m.li>
                    ))}
                </m.ul>
                <p
                    className={cn(
                        'text-linen/80 relative flex items-center gap-2 border-t border-white/15 text-sm',
                        compact ? 'mt-6 pt-5' : 'mt-8 pt-6',
                    )}
                >
                    <ShieldCheck className="text-mint size-4 shrink-0" />
                    Scope confirmed before your appointment
                </p>
            </div>
        </m.div>
    );
}

export default function ServicePage({ blocks, images, service, services, faqs, contact }: ServicePageProps) {
    const photo = service.image;
    const booking = useOnlineBooking();

    return (
        <SiteLayout services={services} contact={contact} quoteOnPage>
            <Head title={service.seoTitle}>
                <meta head-key="description" name="description" content={service.metaDescription} />
            </Head>

            <section className="mx-auto max-w-7xl px-5 pt-8 pb-20 sm:px-8 lg:pt-12 lg:pb-28">
                <nav key={service.slug} aria-label="Breadcrumb" className="rise-in">
                    <ol className="text-ink-soft flex flex-wrap items-center gap-2 text-sm">
                        <li>
                            <Link href="/" className="hover:text-teal-deep">
                                Home
                            </Link>
                        </li>
                        <li aria-hidden="true">/</li>
                        <li>
                            <Link href="/services" className="hover:text-teal-deep">
                                Services
                            </Link>
                        </li>
                        <li aria-hidden="true">/</li>
                        <li aria-current="page" className="text-ink font-medium">
                            {service.title}
                        </li>
                    </ol>
                </nav>

                <div className={cn('mt-10 grid gap-12 lg:grid-cols-12 lg:gap-10', photo && 'lg:items-center')}>
                    {/* CSS entrances, visible before hydration; keyed by slug so they replay between service pages. */}
                    <div key={service.slug} className={photo ? 'lg:col-span-6' : 'lg:col-span-7'}>
                        <div className="rise-in">
                            <Eyebrow>{service.tag}</Eyebrow>
                        </div>
                        <h1 className="font-display mt-6 text-[clamp(2.6rem,5.6vw,5rem)] leading-[0.98] tracking-[-0.025em] text-balance">
                            <RiseWords text={service.heading} />
                        </h1>
                        <p className="rise-in text-ink-soft mt-7 max-w-xl text-lg leading-relaxed" style={riseStep(2)}>
                            {service.summary}
                        </p>
                        <div className="rise-in mt-9 flex flex-wrap gap-3" style={riseStep(3)}>
                            <SiteButton href="#quote">Get a Tailored Quote</SiteButton>
                            {booking.bookable(service.slug) && (
                                <SiteButton href={bookingHref({ service: service.slug })} variant="secondary" arrow={false} inertia>
                                    Book online
                                </SiteButton>
                            )}
                            <SiteButton href="/services" variant="secondary" arrow={false} inertia>
                                All Cleaning Services
                            </SiteButton>
                        </div>
                    </div>

                    {photo ? (
                        // Hero photo (E15): drifts inside its frame; the "Ideal for" card overlaps its foot.
                        <div className="relative lg:col-span-6">
                            <ParallaxMedia range={70} className="aspect-[4/5] rounded-[2.5rem] sm:aspect-[5/4] lg:aspect-[4/5]">
                                <SiteImage
                                    key={photo.id}
                                    image={photo}
                                    priority
                                    sizes="(min-width: 1024px) 40rem, (min-width: 640px) 100vw, 100vw"
                                    frame={[4 / 5, 5 / 4, 4 / 5]}
                                    className="size-full"
                                />
                            </ParallaxMedia>
                            <IdealFor
                                // Keyed so the entrance replays when moving between service pages.
                                key={service.slug}
                                service={service}
                                compact
                                className="relative z-10 -mt-24 px-4 sm:px-8 lg:absolute lg:-bottom-12 lg:-left-8 lg:mt-0 lg:w-[19rem] lg:px-0"
                            />
                        </div>
                    ) : (
                        <IdealFor key={service.slug} service={service} className="lg:col-span-5" />
                    )}
                </div>
            </section>

            <ServiceTicker content={blocks.ticker} />
            <ScopeSection content={blocks.scope} variant="service" />
            {service.beforeAfter && (
                <BeforeAfter before={service.beforeAfter.before} after={service.beforeAfter.after} serviceTitle={service.shortTitle} />
            )}
            <StepsSection content={blocks.steps} images={images} />
            {/* Keyed so the preselected service updates when navigating between service pages. */}
            <QuoteSection key={service.slug} services={services} content={blocks.quote} defaultService={service.slug} />
            <FaqSection faqs={faqs} content={blocks.faqs} />
            <OtherServices services={services.filter((other) => other.slug !== service.slug)} />
            <FinalCta content={blocks.final_cta} images={images} />
        </SiteLayout>
    );
}
