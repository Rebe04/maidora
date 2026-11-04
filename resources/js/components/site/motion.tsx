import { usePrefersReducedMotion } from '@/hooks/use-media-query';
import { cn } from '@/lib/utils';
import { domMax, LazyMotion, m, MotionConfig, useScroll, useTransform, type HTMLMotionProps, type Variants } from 'motion/react';
import { Fragment, useRef, useState, type CSSProperties, type ReactNode } from 'react';
import { Sparkle } from './ui';

/*
 * Shared motion language for the Maidora site: one easing curve, one spring,
 * and a handful of primitives so every section moves the same way.
 */

export const EASE_OUT: [number, number, number, number] = [0.22, 1, 0.36, 1];
export const SPRING = { type: 'spring', stiffness: 380, damping: 32 } as const;

export function MotionProvider({ children }: { children: ReactNode }) {
    return (
        // domMax adds layout animations (sliding highlights); `strict` keeps us on the lightweight `m` components.
        <LazyMotion features={domMax} strict>
            <MotionConfig reducedMotion="user">{children}</MotionConfig>
        </LazyMotion>
    );
}

export const fadeUp: Variants = {
    hidden: { opacity: 0, y: 28 },
    visible: { opacity: 1, y: 0, transition: { duration: 0.8, ease: EASE_OUT } },
};

export function stagger(gap = 0.08, delay = 0): Variants {
    return { hidden: {}, visible: { transition: { staggerChildren: gap, delayChildren: delay } } };
}

/** Spread onto a motion element to play its `hidden` → `visible` variants once it scrolls into view. */
export const inView = {
    initial: 'hidden',
    whileInView: 'visible',
    viewport: { once: true, margin: '0px 0px -10% 0px' },
} as const;

export function Reveal({ delay = 0, ...props }: HTMLMotionProps<'div'> & { delay?: number }) {
    return (
        <m.div
            {...inView}
            variants={{
                hidden: { opacity: 0, y: 28 },
                visible: { opacity: 1, y: 0, transition: { duration: 0.8, ease: EASE_OUT, delay } },
            }}
            {...props}
        />
    );
}

const wordUp: Variants = {
    hidden: { y: '115%' },
    visible: { y: '0%', transition: { duration: 0.9, ease: EASE_OUT } },
};

/**
 * Words rise from behind a mask, one after another. Needs a parent with
 * `stagger()` variants. The padding/negative margin keeps italic overhangs
 * and descenders from being clipped.
 */
export function MaskedWords({ text }: { text: string }) {
    return text.split(' ').map((word, index) => (
        <Fragment key={index}>
            {index > 0 && ' '}
            <span className="-mr-[0.12em] -mb-[0.16em] inline-block overflow-hidden pr-[0.12em] pb-[0.16em] align-bottom">
                <m.span variants={wordUp} className="inline-block">
                    {word}
                </m.span>
            </span>
        </Fragment>
    ));
}

/** Stagger position for a `.rise-in` / `.rise-word` CSS entrance. */
export const riseStep = (step: number) => ({ '--rise-step': step }) as CSSProperties;

/**
 * MaskedWords for page heroes, driven by CSS so the headline needs no
 * JavaScript to appear. `start` continues the stagger across several calls.
 */
export function RiseWords({ text, start = 0 }: { text: string; start?: number }) {
    if (!text.trim()) return null;

    return text.split(' ').map((word, index) => (
        <Fragment key={index}>
            {index > 0 && ' '}
            <span className="-mr-[0.12em] -mb-[0.16em] inline-block overflow-hidden pr-[0.12em] pb-[0.16em] align-bottom">
                <span className="rise-word" style={riseStep(start + index)}>
                    {word}
                </span>
            </span>
        </Fragment>
    ));
}

/** A large decorative sparkle that drifts and turns slowly as the page scrolls. */
export function ParallaxSparkle({ className, range = 60, turn = 45 }: { className?: string; range?: number; turn?: number }) {
    const ref = useRef<HTMLDivElement>(null);
    const reduceMotion = usePrefersReducedMotion();
    const { scrollYProgress } = useScroll({ target: ref, offset: ['start end', 'end start'] });
    const y = useTransform(scrollYProgress, [0, 1], [-range, range]);
    const rotate = useTransform(scrollYProgress, [0, 1], [0, turn]);

    return (
        <m.div
            ref={ref}
            aria-hidden="true"
            style={reduceMotion ? { y: 0, rotate: 0 } : { y, rotate }}
            className={cn('pointer-events-none absolute', className)}
        >
            <Sparkle className="size-full" />
        </m.div>
    );
}

// "The Wipe": a diagonal sweep, like a cloth across misted glass, left to right.
const WIPE_HIDDEN = 'polygon(0% 0%, 0% 0%, -25% 100%, -25% 100%)';
const WIPE_SHOWN = 'polygon(0% 0%, 125% 0%, 100% 100%, -25% 100%)';

/**
 * Reveals its content with the brand wipe when it scrolls into view, then the
 * logo's sparkle glints once in the corner. A plain fade for reduced motion.
 */
export function WipeReveal({
    children,
    className,
    delay = 0,
    sparkle = true,
}: {
    children: ReactNode;
    className?: string;
    delay?: number;
    sparkle?: boolean;
}) {
    const reduceMotion = usePrefersReducedMotion();
    const [wiped, setWiped] = useState(false);

    return (
        <div className={cn('relative', className)}>
            <m.div
                {...inView}
                variants={
                    reduceMotion
                        ? // clipPath is reset too: the server rendered the wiped-out state.
                          {
                              hidden: { opacity: 0, clipPath: 'none' },
                              visible: { opacity: 1, clipPath: 'none', transition: { duration: 0.6, delay } },
                          }
                        : {
                              hidden: { clipPath: WIPE_HIDDEN },
                              visible: { clipPath: WIPE_SHOWN, transition: { duration: 1.1, ease: EASE_OUT, delay } },
                          }
                }
                onAnimationComplete={(definition) => definition === 'visible' && setWiped(true)}
                className="size-full"
            >
                {children}
            </m.div>
            {sparkle && wiped && !reduceMotion && (
                <m.span
                    aria-hidden="true"
                    initial={{ scale: 0, rotate: -45, opacity: 0 }}
                    animate={{ scale: [0, 1.15, 0], rotate: [-45, 0, 45], opacity: [0, 1, 0] }}
                    transition={{ duration: 0.9, ease: EASE_OUT }}
                    className="pointer-events-none absolute -top-3 -right-3 text-white drop-shadow-[0_0_10px_rgba(255,255,255,0.9)]"
                >
                    <Sparkle className="size-7" />
                </m.span>
            )}
        </div>
    );
}

/**
 * Media that drifts against the scroll inside its frame (layered parallax).
 * The inner layer is taller than the frame by `range` on each side, so no
 * gap ever shows. Static for reduced motion.
 */
export function ParallaxMedia({ children, className, range = 60 }: { children: ReactNode; className?: string; range?: number }) {
    const ref = useRef<HTMLDivElement>(null);
    const reduceMotion = usePrefersReducedMotion();
    const { scrollYProgress } = useScroll({ target: ref, offset: ['start end', 'end start'] });
    const y = useTransform(scrollYProgress, [0, 1], [-range, range]);

    return (
        <div ref={ref} className={cn('relative overflow-hidden', className)}>
            <m.div style={reduceMotion ? { y: 0, top: 0, bottom: 0 } : { y, top: -range, bottom: -range }} className="absolute inset-x-0">
                {children}
            </m.div>
        </div>
    );
}
