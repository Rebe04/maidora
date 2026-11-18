import { useQuoteHref } from '@/components/site/use-site-navigation';
import { cn } from '@/lib/utils';
import { ROOMS, type HomeContent, type RoomKey } from '@/types/content';
import { Check, ClipboardCheck, Plus, ShieldCheck } from 'lucide-react';
import { m, type Variants } from 'motion/react';
import { useId, useState, type ReactNode } from 'react';
import { EASE_OUT, inView, Reveal, SPRING, stagger } from '../motion';
import { ROOM_ICONS } from '../room-icons';
import { Eyebrow, SectionTitle, SiteButton } from '../ui';

type Area = Extract<RoomKey, 'kitchen' | 'bathroom' | 'living'>;

/*
 * A small floor plan (viewBox 400×300): living + hall, kitchen, bathroom and
 * two bedrooms. Bedrooms belong to the "Bedrooms & living" room.
 */
const PLAN: { area: Area; d: string; furniture: ReactNode }[] = [
    {
        area: 'living',
        d: 'M0 0H230V120H290V170H0Z',
        furniture: (
            <>
                <rect x="28" y="26" width="120" height="36" rx="10" />
                <rect x="28" y="62" width="26" height="60" rx="8" />
                <circle cx="110" cy="112" r="20" />
            </>
        ),
    },
    {
        area: 'kitchen',
        d: 'M230 0H400V120H230Z',
        furniture: (
            <>
                <path d="M244 12H388V34H266V100H244Z" />
                <rect x="292" y="62" width="76" height="30" rx="6" />
            </>
        ),
    },
    {
        area: 'bathroom',
        d: 'M290 120H400V300H290Z',
        furniture: (
            <>
                <rect x="304" y="214" width="82" height="70" rx="26" />
                <circle cx="326" cy="150" r="12" />
            </>
        ),
    },
    {
        area: 'living',
        d: 'M0 170H170V300H0Z',
        furniture: (
            <>
                <rect x="22" y="196" width="96" height="84" rx="8" />
                <rect x="28" y="202" width="38" height="16" rx="5" />
                <rect x="74" y="202" width="38" height="16" rx="5" />
            </>
        ),
    },
    {
        area: 'living',
        d: 'M170 170H290V300H170Z',
        furniture: (
            <>
                <rect x="190" y="198" width="70" height="86" rx="8" />
                <rect x="196" y="204" width="58" height="16" rx="5" />
            </>
        ),
    },
];

function FloorPlan({ selected, onHover }: { selected: RoomKey | null; onHover: (room: RoomKey | null) => void }) {
    const planks = `${useId()}-planks`;
    const fill = (area: Area) => {
        if (selected === area) return 'fill-teal-deep';
        if (selected === 'whole') return 'fill-mint';

        return 'fill-paper';
    };

    return (
        // Drawn flat, then tilted into an isometric view with CSS.
        <div aria-hidden="true" className="relative mx-auto aspect-[7/4] w-full max-w-xl">
            <svg
                viewBox="-6 -6 412 312"
                className="absolute top-1/2 left-1/2 w-[70%] overflow-visible drop-shadow-[14px_18px_0_rgba(15,59,53,0.1)]"
                style={{ transform: 'translate(-50%, -50%) rotateX(55deg) rotateZ(-45deg)' }}
            >
                <defs>
                    <pattern id={planks} width="400" height="16" patternUnits="userSpaceOnUse">
                        <path d="M0 15.5H400" className="stroke-teal" strokeWidth="1.5" />
                    </pattern>
                </defs>
                {PLAN.map((room, index) => (
                    <g key={index} onMouseEnter={() => onHover(room.area)} onMouseLeave={() => onHover(null)} className="cursor-default">
                        <path
                            d={room.d}
                            className={cn('stroke-ink transition-colors duration-500', fill(room.area))}
                            strokeWidth="5"
                            strokeLinejoin="round"
                        />
                        <g
                            className={cn(
                                'transition-colors duration-500',
                                selected === room.area ? 'fill-teal stroke-white/70' : 'fill-sand stroke-ink/30',
                            )}
                            strokeWidth="2"
                        >
                            {room.furniture}
                        </g>
                    </g>
                ))}
                <path
                    d="M0 0H400V300H0Z"
                    fill={`url(#${planks})`}
                    className={cn('pointer-events-none transition-opacity duration-500', selected === 'floors' ? 'opacity-60' : 'opacity-0')}
                />
                <path d="M0 0H400V300H0Z" fill="none" className="stroke-ink" strokeWidth="8" strokeLinejoin="round" />
            </svg>
        </div>
    );
}

const row: Variants = {
    hidden: { opacity: 0, x: -12 },
    visible: { opacity: 1, x: 0, transition: { duration: 0.6, ease: EASE_OUT } },
};

/**
 * "Room by Room" (E8): the cleaning checklist beside a small isometric floor
 * plan. Choosing a room, from the chips or by hovering the plan, lights it up
 * and highlights its tasks. Service pages show it under their own title.
 */
export function ScopeSection({ content, variant = 'home' }: { content: HomeContent['scope']; variant?: 'home' | 'service' }) {
    const quoteHref = useQuoteHref();
    const [chosen, setChosen] = useState<RoomKey | null>(null);
    const [hovered, setHovered] = useState<RoomKey | null>(null);

    if (!content.visible) return null;

    const selected = hovered ?? chosen;
    const rooms = ROOMS.filter((room) => content.tasks.some((task) => task.room === room.value));
    const highlights = (room: RoomKey) => selected === null || selected === 'whole' || room === 'whole' || room === selected;
    const caption = (room: RoomKey | null) => {
        if (room === null) return 'Choose a room to see what we look after there.';
        const count = content.tasks.filter((task) => room === 'whole' || task.room === 'whole' || task.room === room).length;

        return `${ROOMS.find((option) => option.value === room)?.label}: ${count} ${count === 1 ? 'task' : 'tasks'}`;
    };

    return (
        <section id="whats-included" className="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-32">
            <div className="grid gap-12 lg:grid-cols-12 lg:gap-16">
                <div className="lg:col-span-5">
                    <Reveal className="lg:sticky lg:top-28">
                        <Eyebrow>{content.eyebrow}</Eyebrow>
                        <SectionTitle>{variant === 'service' ? content.service_title : content.title}</SectionTitle>
                        <p className="text-ink-soft mt-6 text-lg leading-relaxed">{content.intro}</p>
                        <p className="bg-mint text-ink mt-8 flex items-start gap-3 rounded-2xl px-5 py-4 font-medium">
                            <ShieldCheck className="text-teal-deep mt-0.5 size-5 shrink-0" />
                            {content.promise}
                        </p>
                        <SiteButton href={quoteHref} inertia={quoteHref.startsWith('/')} className="mt-8">
                            {content.cta}
                        </SiteButton>
                    </Reveal>
                </div>

                <Reveal delay={0.12} className="lg:col-span-7">
                    <div className="border-line bg-paper rounded-[2rem] border p-6 shadow-[0_24px_60px_-40px_rgba(15,59,53,0.45)] sm:p-9">
                        <div className="border-ink/80 flex flex-wrap items-end justify-between gap-3 border-b pb-5">
                            <h3 className="font-display text-3xl">{content.card_title}</h3>
                            <p className="text-ink-soft flex items-center gap-2 text-sm">
                                <ClipboardCheck className="text-teal-deep size-4" />
                                {content.card_note}
                            </p>
                        </div>

                        <div role="group" aria-label="Show tasks by room" className="mt-6 flex flex-wrap gap-2">
                            {[{ value: null, label: 'All rooms' } as const, ...rooms].map((room) => {
                                const Icon = room.value ? ROOM_ICONS[room.value] : null;
                                const active = chosen === room.value;

                                return (
                                    <button
                                        key={room.label}
                                        type="button"
                                        aria-pressed={active}
                                        onClick={() => setChosen(room.value)}
                                        onMouseEnter={() => setHovered(room.value)}
                                        onMouseLeave={() => setHovered(null)}
                                        className={cn(
                                            'focus-visible:outline-teal relative inline-flex cursor-pointer items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2',
                                            active ? 'border-teal-deep text-white' : 'border-line text-ink hover:border-teal/60',
                                        )}
                                    >
                                        {active && (
                                            <m.span
                                                layoutId="room-chip"
                                                transition={SPRING}
                                                className="bg-teal-deep absolute -inset-px rounded-full"
                                            />
                                        )}
                                        {Icon && <Icon className="relative size-4" />}
                                        <span className="relative">{room.label}</span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="mt-4 hidden sm:block">
                            <FloorPlan selected={selected} onHover={setHovered} />
                        </div>
                        {/* The caption follows hover too; only deliberate choices are announced. */}
                        <p aria-hidden="true" className="text-ink-soft mt-2 text-center text-sm sm:mt-0">
                            {caption(selected)}
                        </p>
                        <p aria-live="polite" className="sr-only">
                            {chosen === null ? '' : caption(chosen)}
                        </p>

                        <m.ul {...inView} variants={stagger(0.08, 0.2)} className="mt-4">
                            {content.tasks.map(({ task, area, room }, index) => {
                                const lit = highlights(room);

                                return (
                                    <m.li key={index} variants={row} className="border-line border-b border-dashed">
                                        {/* Dimmed on an inner box: Motion owns the row's own opacity. */}
                                        <div className={cn('flex items-center gap-4 py-4 transition-opacity duration-300', !lit && 'opacity-35')}>
                                            <span
                                                className={cn(
                                                    'flex size-6 shrink-0 items-center justify-center rounded-md transition-colors duration-300',
                                                    lit ? 'bg-teal-deep text-white' : 'bg-line text-ink-soft',
                                                )}
                                            >
                                                <Check className="size-3.5" strokeWidth={3} />
                                            </span>
                                            <span className="text-ink flex-1 text-[1.02rem]">{task}</span>
                                            <span className="bg-mint text-teal-deep hidden shrink-0 rounded-full px-3 py-1 text-xs font-semibold sm:inline">
                                                {area}
                                            </span>
                                        </div>
                                    </m.li>
                                );
                            })}
                            <m.li variants={row} className="flex items-center gap-4 py-4">
                                <span className="border-teal-deep text-teal-deep flex size-6 shrink-0 items-center justify-center rounded-md border-[1.5px] border-dashed">
                                    <Plus className="size-3.5" strokeWidth={3} />
                                </span>
                                <span className="text-ink flex-1 text-[1.02rem]">{content.extra_task}</span>
                                <span className="bg-sand text-ink hidden shrink-0 rounded-full px-3 py-1 text-xs font-semibold sm:inline">
                                    {content.extra_label}
                                </span>
                            </m.li>
                        </m.ul>
                    </div>
                </Reveal>
            </div>
        </section>
    );
}
