import { cn } from '@/lib/utils';
import { MapPin, ShieldCheck } from 'lucide-react';
import { m, type Variants } from 'motion/react';
import { EASE_OUT, SPRING } from './motion';

const TASKS = [
    'Kitchen surfaces & appliance exteriors',
    'Bathroom, shower, bath & toilet',
    'Vacuum carpets, mop hard floors',
    'Bedrooms & living areas',
];

// Each task ticks off in turn once the card has landed.
const taskList: Variants = { hidden: {}, visible: { transition: { staggerChildren: 0.38, delayChildren: 1.1 } } };
const tickBox: Variants = {
    hidden: { backgroundColor: 'rgba(31, 122, 108, 0)', borderColor: '#ddd6c8', scale: 0.85 },
    visible: { backgroundColor: 'rgba(31, 122, 108, 1)', borderColor: '#1f7a6c', scale: 1, transition: SPRING },
};
const tickPath: Variants = {
    hidden: { pathLength: 0 },
    visible: { pathLength: 1, transition: { duration: 0.35, ease: 'easeOut', delay: 0.1 } },
};

/**
 * Hero companion: an example cleaning plan that floats over the hero photo,
 * showing the "clear scope" promise.
 */
export function PlanCard({ className }: { className?: string }) {
    return (
        <div className={cn('relative', className)}>
            <m.div
                initial={{ opacity: 0, y: 40, rotate: -1.5 }}
                animate={{ opacity: 1, y: 0, rotate: 0 }}
                transition={{ duration: 1, ease: EASE_OUT, delay: 0.6 }}
                // The deep bottom padding leaves room for the area chip that overlaps the card's foot.
                className="bg-paper relative rounded-[1.5rem] p-6 pb-14 shadow-[0_40px_80px_-30px_rgba(6,40,35,0.55)] sm:p-7 sm:pb-14"
            >
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <p className="text-ink-soft text-[0.7rem] font-semibold tracking-[0.18em] uppercase">Your cleaning plan</p>
                        <p className="font-display text-ink mt-1.5 text-2xl">Regular · Fortnightly</p>
                    </div>
                    <span className="bg-mint text-teal-deep rounded-full px-3 py-1 text-xs font-semibold">Example</span>
                </div>

                <dl className="mt-5 grid grid-cols-2 gap-3 text-sm">
                    <div className="bg-linen rounded-xl px-3.5 py-2.5">
                        <dt className="text-ink-soft text-xs">Home</dt>
                        <dd className="text-ink mt-0.5 font-semibold">3 bed · 2 bath</dd>
                    </div>
                    <div className="bg-linen rounded-xl px-3.5 py-2.5">
                        <dt className="text-ink-soft text-xs">Focus</dt>
                        <dd className="text-ink mt-0.5 font-semibold">Kitchen & baths</dd>
                    </div>
                </dl>

                <m.ul initial="hidden" animate="visible" variants={taskList} className="mt-6 space-y-3.5">
                    {TASKS.map((task) => (
                        <li key={task} className="flex items-center gap-3">
                            <m.span variants={tickBox} className="flex size-5 shrink-0 items-center justify-center rounded-md border-[1.5px]">
                                <svg viewBox="0 0 16 16" fill="none" className="size-3.5" aria-hidden="true">
                                    <m.path
                                        variants={tickPath}
                                        d="M3.5 8.5l3 3 6-7"
                                        stroke="white"
                                        strokeWidth="2"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                    />
                                </svg>
                            </m.span>
                            <span className="text-ink text-[0.95rem]">{task}</span>
                        </li>
                    ))}
                </m.ul>

                <p className="border-line text-ink-soft mt-6 flex items-center gap-2 border-t border-dashed pt-4 text-sm">
                    <ShieldCheck className="text-teal-deep size-4 shrink-0" />
                    Scope confirmed before your appointment
                </p>
            </m.div>

            <m.div
                initial={{ opacity: 0, scale: 0.8, y: 16 }}
                animate={{ opacity: 1, scale: 1, y: 0 }}
                transition={{ ...SPRING, delay: 2.8 }}
                className="border-line bg-paper absolute -bottom-6 -left-3 flex items-center gap-3 rounded-2xl border px-4 py-3 shadow-[0_18px_40px_-24px_rgba(6,40,35,0.5)] sm:-left-8"
            >
                <span className="bg-mint text-teal-deep flex size-9 items-center justify-center rounded-full">
                    <MapPin className="size-4" />
                </span>
                <div>
                    <p className="text-ink text-sm font-semibold">Adelaide metro</p>
                    <p className="text-ink-soft text-xs">North · East · South · West</p>
                </div>
            </m.div>
        </div>
    );
}
