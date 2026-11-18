import { useQuoteHref } from '@/components/site/use-site-navigation';
import { cn } from '@/lib/utils';
import { type HomeContent } from '@/types/content';
import { type ServiceAreaOption } from '@/types/site';
import { MapPin } from 'lucide-react';
import { m, type Variants } from 'motion/react';
import { useState } from 'react';
import { EASE_OUT, inView, Reveal, SPRING, stagger } from '../motion';
import { focusQuoteSuburb } from '../quote-events';
import { SuburbChecker } from '../suburb-checker';
import { Eyebrow, SectionTitle, SiteButton } from '../ui';

type Region = 'north' | 'east' | 'south' | 'west';

/*
 * Illustrative compass of Adelaide's metro regions around the CBD: four ring
 * segments (echoing the four-point sparkle) with Gulf St Vincent to the west.
 * Centre (260, 230), outer radius 170, inner radius 34.
 */
const REGIONS: { id: Region; label: string; path: string; labelX: number; labelY: number }[] = [
    {
        id: 'north',
        label: 'Northern',
        path: 'M139.8 109.8A170 170 0 0 1 380.2 109.8L284 206A34 34 0 0 0 236 206Z',
        labelX: 260,
        labelY: 136,
    },
    {
        id: 'east',
        label: 'Eastern',
        path: 'M380.2 109.8A170 170 0 0 1 380.2 350.2L284 254A34 34 0 0 0 284 206Z',
        labelX: 352,
        labelY: 226,
    },
    {
        id: 'south',
        label: 'Southern',
        path: 'M380.2 350.2A170 170 0 0 1 139.8 350.2L236 254A34 34 0 0 0 284 254Z',
        labelX: 260,
        labelY: 318,
    },
    {
        id: 'west',
        label: 'Western',
        path: 'M139.8 350.2A170 170 0 0 1 139.8 109.8L236 206A34 34 0 0 0 236 254Z',
        labelX: 182,
        labelY: 226,
    },
];

// Each segment slides in from its own compass direction, so the map "assembles" around the CBD.
const ARRIVE_FROM: Record<Region, { x: number; y: number }> = {
    north: { x: 0, y: -22 },
    east: { x: 22, y: 0 },
    south: { x: 0, y: 22 },
    west: { x: -22, y: 0 },
};

function segment(region: Region): Variants {
    return {
        hidden: { opacity: 0, ...ARRIVE_FROM[region] },
        visible: { opacity: 1, x: 0, y: 0, transition: { duration: 0.9, ease: EASE_OUT } },
    };
}

const drawLine: Variants = {
    hidden: { pathLength: 0 },
    visible: { pathLength: 1, transition: { duration: 1.4, ease: EASE_OUT } },
};

const pop: Variants = {
    hidden: { scale: 0 },
    visible: { scale: 1, transition: { type: 'spring', stiffness: 380, damping: 16, delay: 0.5 } },
};

const COAST = 'M104 0C116 58 94 112 110 172C124 232 100 292 114 352C124 404 104 432 110 460';

function AdelaideMap({ active, onActiveChange }: { active: Region | null; onActiveChange: (region: Region | null) => void }) {
    return (
        <m.svg
            {...inView}
            variants={stagger(0.12, 0.15)}
            viewBox="0 0 460 460"
            role="img"
            aria-label="Illustrative map of Maidora’s service areas: Adelaide’s northern, eastern, southern and western suburbs around the CBD"
            className="h-auto w-full overflow-hidden rounded-[1.4rem]"
        >
            {REGIONS.map((region) => {
                const isActive = active === region.id;

                return (
                    <m.g
                        key={region.id}
                        variants={segment(region.id)}
                        onMouseEnter={() => onActiveChange(region.id)}
                        onMouseLeave={() => onActiveChange(null)}
                        className="cursor-default"
                    >
                        <path
                            d={region.path}
                            className={cn('stroke-paper transition-colors duration-300', isActive ? 'fill-teal-deep' : 'fill-sand')}
                            strokeWidth={6}
                            strokeLinejoin="round"
                        />
                        <text
                            x={region.labelX}
                            y={region.labelY}
                            textAnchor="middle"
                            className={cn(
                                'font-display pointer-events-none text-[19px] transition-colors duration-300',
                                isActive ? 'fill-white' : 'fill-ink',
                            )}
                        >
                            {region.label}
                        </text>
                        <text
                            x={region.labelX}
                            y={region.labelY + 17}
                            textAnchor="middle"
                            className={cn(
                                'pointer-events-none text-[9px] font-semibold tracking-[0.2em] uppercase transition-colors duration-300',
                                isActive ? 'fill-mint' : 'fill-ink-soft',
                            )}
                        >
                            Suburbs
                        </text>
                    </m.g>
                );
            })}

            {/* Gulf St Vincent */}
            <path d={`${COAST}H0V0Z`} className="fill-mint" />
            <m.path variants={drawLine} d={COAST} fill="none" className="stroke-teal/60" strokeWidth={1.5} />
            {[90, 150, 300, 370].map((y) => (
                <path key={y} d={`M38 ${y}q8 -6 16 0t16 0`} fill="none" className="stroke-teal/40" strokeWidth={1.5} strokeLinecap="round" />
            ))}
            <text x={48} y={230} textAnchor="middle" transform="rotate(-90 48 230)" className="fill-teal-deep font-display text-[15px] italic">
                Gulf St Vincent
            </text>

            {/* Adelaide CBD */}
            <circle cx={260} cy={224} r={6} className="fill-teal/50 [transform-origin:center] animate-ping [transform-box:fill-box]" />
            <m.circle variants={pop} cx={260} cy={224} r={6} className="fill-teal-deep [transform-origin:center] [transform-box:fill-box]" />
            <text x={260} y={246} textAnchor="middle" className="fill-ink text-[9px] font-bold tracking-[0.18em]">
                CBD
            </text>

            {/* North arrow */}
            <g className="fill-ink-soft">
                <path d="M424 30l7 18-7-4-7 4z" />
                <text x={424} y={66} textAnchor="middle" className="text-[11px] font-semibold">
                    N
                </text>
            </g>
        </m.svg>
    );
}

export function ServiceAreas({ content, areas }: { content: HomeContent['areas']; areas: ServiceAreaOption[] }) {
    const quoteHref = useQuoteHref();
    const [hovered, setHovered] = useState<Region | null>(null);
    // The region of the suburb found by the checker stays lit until something else is hovered.
    const [matched, setMatched] = useState<ServiceAreaOption | null>(null);
    const matchedRegion = matched && matched.region !== 'central' ? matched.region : null;
    const active = hovered ?? matchedRegion;

    if (!content.visible) return null;

    return (
        <section id="service-areas" className="border-line/70 bg-paper border-y py-24 lg:py-32">
            <div className="mx-auto grid max-w-7xl items-center gap-14 px-5 sm:px-8 lg:grid-cols-2 lg:gap-20">
                <Reveal>
                    <Eyebrow>{content.eyebrow}</Eyebrow>
                    <SectionTitle>{content.title}</SectionTitle>
                    {content.paragraphs.map((paragraph, index) => (
                        <p key={index} className={cn('text-ink-soft text-lg leading-relaxed', index === 0 ? 'mt-6' : 'mt-4')}>
                            {paragraph}
                        </p>
                    ))}

                    <ul className="mt-8 flex flex-wrap gap-2">
                        {REGIONS.map((region) => (
                            <li
                                key={region.id}
                                onMouseEnter={() => setHovered(region.id)}
                                onMouseLeave={() => setHovered(null)}
                                className="border-line bg-linen relative rounded-full border"
                            >
                                {active === region.id && (
                                    <m.span layoutId="region-chip" transition={SPRING} className="bg-teal-deep absolute -inset-px rounded-full" />
                                )}
                                <span
                                    className={cn(
                                        'relative block px-4 py-2 text-sm font-medium transition-colors duration-200',
                                        active === region.id ? 'text-white' : 'text-ink',
                                    )}
                                >
                                    {region.label} suburbs
                                </span>
                            </li>
                        ))}
                    </ul>

                    {areas.length > 0 ? (
                        <>
                            <SuburbChecker areas={areas} cta={content.cta} onResult={setMatched} />
                            <p className="text-ink-soft mt-4 flex items-start gap-2 text-sm">
                                <MapPin className="text-teal-deep mt-0.5 size-4 shrink-0" />
                                {content.note}
                            </p>
                        </>
                    ) : (
                        <>
                            <p className="border-teal/50 bg-mint/60 text-ink mt-8 flex items-start gap-3 rounded-2xl border border-dashed px-5 py-4">
                                <MapPin className="text-teal-deep mt-0.5 size-5 shrink-0" />
                                {content.note}
                            </p>
                            <SiteButton href={quoteHref} inertia={quoteHref.startsWith('/')} className="mt-8" onClick={() => focusQuoteSuburb()}>
                                {content.cta}
                            </SiteButton>
                        </>
                    )}
                </Reveal>

                <Reveal delay={0.15} className="border-line bg-paper rounded-[2rem] border p-3 sm:p-6">
                    <AdelaideMap active={active} onActiveChange={setHovered} />
                    <p className="text-ink-soft mt-2 text-center text-xs">{content.map_caption}</p>
                </Reveal>
            </div>
        </section>
    );
}
