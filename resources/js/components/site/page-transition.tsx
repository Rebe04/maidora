import { router } from '@inertiajs/react';
import { domAnimation, LazyMotion, m, useReducedMotion } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import { EASE_OUT } from './motion';
import { Sparkle } from './ui';

type Phase = 'idle' | 'covering' | 'covered' | 'revealing';

// A diagonal "wipe": the panel sweeps in from the left and leaves to the right.
const HIDDEN_LEFT = 'polygon(0% 0%, 0% 0%, -15% 100%, -15% 100%)';
const COVERED = 'polygon(0% 0%, 115% 0%, 100% 100%, -15% 100%)';
const HIDDEN_RIGHT = 'polygon(115% 0%, 115% 0%, 100% 100%, 100% 100%)';

const PRIVATE_PATHS = /^\/(admin|settings|login|forgot-password|reset-password|verify-email|confirm-password)(\/|$)/;

/** Only animate navigations that start and end on the public website. */
function isPublicNavigation(target: URL): boolean {
    const fromPublicPage = document.querySelector('.site-root') !== null;
    const samePage = target.pathname === window.location.pathname;

    return fromPublicPage && !samePage && !PRIVATE_PATHS.test(target.pathname);
}

/**
 * Brand page transition ("The Wipe"): a teal panel with the logo's sparkle
 * covers the screen while Inertia loads the next page, then sweeps away.
 * Mounted once next to the Inertia app so it survives page changes.
 */
export function PageTransition() {
    const [phase, setPhase] = useState<Phase>('idle');
    const navigated = useRef(false);
    const reduceMotion = useReducedMotion();

    useEffect(() => {
        if (reduceMotion) {
            return;
        }

        const offStart = router.on('start', (event) => {
            const { visit } = event.detail;

            if (visit.method !== 'get' || visit.prefetch || !isPublicNavigation(visit.url)) {
                return;
            }

            navigated.current = false;
            setPhase('covering');
        });

        const reveal = () => {
            navigated.current = true;
            setPhase((current) => (current === 'covered' ? 'revealing' : current));
        };

        const offNavigate = router.on('navigate', reveal);
        // Also reveal when a visit ends without a page change (cancelled, failed…).
        const offFinish = router.on('finish', reveal);

        return () => {
            offStart();
            offNavigate();
            offFinish();
        };
    }, [reduceMotion]);

    if (phase === 'idle') {
        return null;
    }

    const onAnimationComplete = () => {
        if (phase === 'covering') {
            setPhase(navigated.current ? 'revealing' : 'covered');
        } else if (phase === 'revealing') {
            setPhase('idle');
        }
    };

    return (
        <LazyMotion features={domAnimation}>
            <m.div
                aria-hidden="true"
                initial={{ clipPath: HIDDEN_LEFT }}
                animate={{ clipPath: phase === 'revealing' ? HIDDEN_RIGHT : COVERED }}
                transition={{ duration: 0.55, ease: EASE_OUT }}
                onAnimationComplete={onAnimationComplete}
                className="bg-teal-deep pointer-events-auto fixed inset-0 z-[100] flex items-center justify-center"
            >
                <m.span
                    initial={{ scale: 0, rotate: -90, opacity: 0 }}
                    animate={phase === 'revealing' ? { scale: 0.4, rotate: 90, opacity: 0 } : { scale: 1, rotate: 0, opacity: 1 }}
                    transition={{ type: 'spring', stiffness: 220, damping: 18 }}
                    className="text-white"
                >
                    <Sparkle className={phase === 'covered' ? 'size-14 animate-pulse' : 'size-14'} />
                </m.span>
            </m.div>
        </LazyMotion>
    );
}
