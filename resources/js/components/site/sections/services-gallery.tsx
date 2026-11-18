import { useQuoteHref } from '@/components/site/use-site-navigation';
import { useRichMotion } from '@/hooks/use-media-query';
import { cn } from '@/lib/utils';
import { type HomeContent } from '@/types/content';
import { type Service } from '@/types/site';
import { Link } from '@inertiajs/react';
import { ArrowRight, CircleHelp } from 'lucide-react';
import { m, useScroll, useTransform } from 'motion/react';
import { useEffect, useRef, useState, type FocusEvent } from 'react';
import { Reveal } from '../motion';
import { selectQuoteService } from '../quote-events';
import { SERVICE_ICONS } from '../service-icons';
import { SiteImage } from '../site-image';
import { useLenis } from '../smooth-scroll';
import { Eyebrow, SectionTitle, SiteButton } from '../ui';

type Content = HomeContent['services'];

const CARD =
    'relative h-[min(31rem,58vh)] min-h-[24rem] w-[82vw] max-w-[26rem] shrink-0 snap-start overflow-hidden rounded-[2rem] sm:w-[24rem] lg:w-[26rem]';

function ServiceCard({ service, index }: { service: Service; index: number }) {
    const Icon = SERVICE_ICONS[service.icon];

    return (
        <article className={cn(CARD, 'group bg-teal-night text-white')}>
            {service.image ? (
                <SiteImage
                    image={service.image}
                    sizes="(min-width: 1024px) 26rem, 82vw"
                    frame={0.7}
                    className="absolute inset-0 size-full"
                    imgClassName="transition-transform duration-[1.2s] ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-105"
                />
            ) : (
                <Icon
                    aria-hidden="true"
                    className="absolute top-1/2 left-1/2 size-40 -translate-x-1/2 -translate-y-1/2 text-white/10"
                    strokeWidth={1}
                />
            )}
            <div
                aria-hidden="true"
                className="from-teal-night via-teal-night/55 absolute inset-0 bg-gradient-to-t from-10% via-45% to-transparent to-80%"
            />
            <div aria-hidden="true" className="from-teal-night/50 absolute inset-x-0 top-0 h-28 bg-gradient-to-b to-transparent" />

            <div className="relative flex h-full flex-col p-7">
                <div className="flex items-start justify-between">
                    <span className="font-display text-lg text-white/80 italic">{String(index + 1).padStart(2, '0')}</span>
                    <span className="flex size-11 items-center justify-center rounded-2xl bg-white/15 backdrop-blur-sm">
                        <Icon aria-hidden="true" className="size-5" strokeWidth={1.75} />
                    </span>
                </div>

                <div className="mt-auto">
                    <p className="text-mint text-xs font-semibold tracking-[0.16em] uppercase">{service.tag}</p>
                    <h3 className="font-display mt-2 text-[2rem] leading-[1.05]">{service.title}</h3>
                    <p className="mt-3 line-clamp-3 leading-relaxed text-white/80">{service.summary}</p>
                    <Link
                        href={service.path}
                        className="mt-6 inline-flex items-center gap-2 font-semibold underline decoration-white/40 decoration-1 underline-offset-[6px] transition-colors hover:decoration-white"
                    >
                        {service.cta}
                        <ArrowRight aria-hidden="true" className="size-4 transition-transform duration-300 group-hover:translate-x-1" />
                        {/* Stretch the link over the whole card. */}
                        <span aria-hidden="true" className="absolute inset-0" />
                    </Link>
                </div>
            </div>
        </article>
    );
}

function HelpCard({ content }: { content: Content }) {
    const quoteHref = useQuoteHref();
    return (
        <aside className={cn(CARD, 'bg-sand flex flex-col p-7')}>
            <span className="bg-paper text-teal-deep flex size-12 items-center justify-center rounded-full">
                <CircleHelp aria-hidden="true" className="size-5" strokeWidth={1.75} />
            </span>
            <h3 className="font-display mt-auto text-[2rem] leading-[1.05]">{content.help_title}</h3>
            <p className="text-ink-soft mt-3 leading-relaxed">{content.help_body}</p>
            <SiteButton href={quoteHref} inertia={quoteHref.startsWith('/')} className="mt-7 self-start" onClick={() => selectQuoteService('unsure')}>
                {content.help_cta}
            </SiteButton>
        </aside>
    );
}

function Header({ content }: { content: Content }) {
    return (
        <Reveal className="mx-auto grid max-w-7xl gap-6 px-5 sm:px-8 lg:grid-cols-12 lg:items-end">
            <div className="lg:col-span-7">
                <Eyebrow>{content.eyebrow}</Eyebrow>
                <SectionTitle>{content.title}</SectionTitle>
            </div>
            <p className="text-ink-soft text-lg leading-relaxed lg:col-span-5">{content.intro}</p>
        </Reveal>
    );
}

// Lines the first card up with the page's content column on wide screens.
const TRACK_PADDING = 'px-5 sm:px-8 lg:px-[max(2rem,calc((100vw-80rem)/2+2rem))]';

/** Phones, tablets and reduced motion: a native swipe carousel with scroll-snap. */
function SwipeGallery({ services, content }: { services: Service[]; content: Content }) {
    return (
        <section id="services" className="border-line/70 bg-paper border-y py-24 lg:py-32">
            <Header content={content} />
            <div
                className={cn(
                    'mt-12 flex snap-x snap-mandatory scroll-px-5 gap-4 overflow-x-auto pb-4 [scrollbar-width:none] sm:scroll-px-8',
                    TRACK_PADDING,
                )}
            >
                {services.map((service, index) => (
                    <ServiceCard key={service.slug} service={service} index={index} />
                ))}
                <HelpCard content={content} />
            </div>
        </section>
    );
}

/**
 * Desktop (E6): the section pins while scrolling down moves the cards sideways.
 * Its height is the track's overflow plus one screen, so the vertical scroll
 * maps 1:1 onto the horizontal travel and the page never scroll-jacks.
 */
function PinnedGallery({ services, content }: { services: Service[]; content: Content }) {
    const section = useRef<HTMLElement>(null);
    const track = useRef<HTMLDivElement>(null);
    const [distance, setDistance] = useState(0);
    const lenis = useLenis();
    const { scrollYProgress } = useScroll({ target: section, offset: ['start start', 'end end'] });
    const x = useTransform(scrollYProgress, [0, 1], [0, -distance]);
    const hashChecked = useRef(false);

    useEffect(() => {
        const element = track.current;
        if (!element) return;
        const measure = () => setDistance(Math.max(0, element.scrollWidth - document.documentElement.clientWidth));
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(element);
        window.addEventListener('resize', measure);

        return () => {
            observer.disconnect();
            window.removeEventListener('resize', measure);
        };
    }, []);

    // This tall layout replaces the server-rendered carousel after hydration (or after an
    // Inertia visit), which moves everything below it: re-aim a deep link (/#quote…) once it
    // has its height. It waits for Lenis (always on with this layout), which would otherwise
    // take over from a native jump with the old position; `resize` gives it the new height.
    // (Lenis honours the global `scroll-margin-top`, which clears the sticky header.)
    useEffect(() => {
        if (distance === 0 || !lenis || hashChecked.current) return;
        hashChecked.current = true;
        const target = window.location.hash.length > 1 ? document.getElementById(decodeURIComponent(window.location.hash.slice(1))) : null;
        if (!target || section.current?.contains(target)) return;
        lenis.resize();
        lenis.scrollTo(target, { immediate: true, force: true });
    }, [distance, lenis]);

    // Tabbing to an off-screen card scrolls the page to where that card is in view.
    const onFocus = (event: FocusEvent<HTMLDivElement>) => {
        const trackEl = event.currentTarget;
        const card = (event.target as HTMLElement).closest<HTMLElement>('article, aside');
        const sectionEl = section.current;
        if (!card || !sectionEl || distance === 0) return;
        trackEl.parentElement?.scrollTo({ left: 0 });
        // Both rects carry the same transform, so their difference is the card's place on the track.
        const offset = card.getBoundingClientRect().left - trackEl.getBoundingClientRect().left - parseFloat(getComputedStyle(trackEl).paddingLeft);
        const share = Math.min(1, Math.max(0, offset / distance));
        const top = sectionEl.getBoundingClientRect().top + window.scrollY + share * distance;
        if (lenis) lenis.scrollTo(top, { immediate: true });
        else window.scrollTo({ top });
    };

    return (
        <section id="services" ref={section} style={{ height: `calc(100vh + ${distance}px)` }} className="border-line/70 bg-paper relative border-y">
            <div className="sticky top-0 flex h-screen flex-col justify-center overflow-hidden pt-16">
                <Header content={content} />
                <m.div ref={track} style={{ x }} onFocus={onFocus} className={cn('mt-12 flex w-max gap-5', TRACK_PADDING)}>
                    {services.map((service, index) => (
                        <ServiceCard key={service.slug} service={service} index={index} />
                    ))}
                    <HelpCard content={content} />
                </m.div>
                <div aria-hidden="true" className="mx-auto mt-10 h-px w-full max-w-7xl px-5 sm:px-8">
                    <div className="bg-line relative h-px w-full">
                        <m.div style={{ scaleX: scrollYProgress }} className="bg-teal-deep absolute inset-0 origin-left" />
                    </div>
                </div>
            </div>
        </section>
    );
}

export function ServicesGallery({ services, content }: { services: Service[]; content: Content }) {
    const rich = useRichMotion();

    return rich ? <PinnedGallery services={services} content={content} /> : <SwipeGallery services={services} content={content} />;
}
