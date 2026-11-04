import { m } from 'motion/react';
import { useEffect, useState } from 'react';
import { EASE_OUT } from './motion';

type Phase = 'off' | 'draw' | 'leave';

export const INTRO_SEEN_KEY = 'maidora:intro';
const PENDING_CLASS = 'intro-pending';
/** On <html> while our panel draws; the hero's CSS entrance waits for it to go. */
const PLAYING_CLASS = 'intro-playing';
/** On a slow load the visitor has waited enough: drop the cover instead of playing the intro. */
const LATE_AFTER_MS = 2500;

const SPARKLE = 'M12 0C12.9 6.6 17.4 11.1 24 12C17.4 12.9 12.9 17.4 12 24C11.1 17.4 6.6 12.9 0 12C6.6 11.1 11.1 6.6 12 0Z';
const COVERED = 'polygon(0% 0%, 115% 0%, 100% 100%, -15% 100%)';
const GONE = 'polygon(115% 0%, 115% 0%, 100% 100%, 100% 100%)';

/**
 * E5, first visit of the session on the home page: the logo's sparkle draws
 * itself, the name appears, and a teal wipe uncovers the hero (≤ 1.2 s).
 * A click or key press skips it. An inline script in app.blade.php puts a
 * teal cover up from the very first paint (`html.intro-pending`), so the page
 * never flashes before the intro takes over; it is skipped entirely for
 * reduced motion.
 */
export function BrandIntro() {
    const [phase, setPhase] = useState<Phase>('off');

    useEffect(() => {
        const root = document.documentElement;
        if (!root.classList.contains(PENDING_CLASS)) return;

        try {
            sessionStorage.setItem(INTRO_SEEN_KEY, '1');
        } catch {
            // Private mode: the intro just plays again next time.
        }

        if (performance.now() > LATE_AFTER_MS) {
            root.classList.remove(PENDING_CLASS);

            return;
        }

        setPhase('draw');

        const skip = () => setPhase('leave');
        const timer = window.setTimeout(skip, 750);
        window.addEventListener('keydown', skip, { once: true });
        window.addEventListener('pointerdown', skip, { once: true });

        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('keydown', skip);
            window.removeEventListener('pointerdown', skip);
        };
    }, []);

    // Our own panel is on screen now, so the CSS cover can go; the hero starts rising as the wipe begins.
    useEffect(() => {
        if (phase === 'off') return;
        const root = document.documentElement;
        root.classList.remove(PENDING_CLASS);
        root.classList.toggle(PLAYING_CLASS, phase === 'draw');
    }, [phase]);

    useEffect(() => () => document.documentElement.classList.remove(PLAYING_CLASS), []);

    if (phase === 'off') return null;

    return (
        <m.div
            aria-hidden="true"
            initial={{ clipPath: COVERED }}
            animate={{ clipPath: phase === 'leave' ? GONE : COVERED }}
            transition={{ duration: 0.45, ease: EASE_OUT }}
            onAnimationComplete={() => phase === 'leave' && setPhase('off')}
            className="bg-teal-deep fixed inset-0 z-[110] flex flex-col items-center justify-center gap-5 text-white"
        >
            <svg viewBox="-2 -2 28 28" className="size-16">
                <m.path
                    d={SPARKLE}
                    stroke="currentColor"
                    strokeWidth={0.8}
                    strokeLinejoin="round"
                    initial={{ pathLength: 0, fillOpacity: 0 }}
                    animate={{ pathLength: 1, fillOpacity: 1 }}
                    transition={{ pathLength: { duration: 0.5, ease: EASE_OUT }, fillOpacity: { duration: 0.25, delay: 0.4 } }}
                    fill="currentColor"
                />
            </svg>
            <m.span
                initial={{ opacity: 0, y: 10, letterSpacing: '0.4em' }}
                animate={{ opacity: 1, y: 0, letterSpacing: '0.18em' }}
                transition={{ duration: 0.6, ease: EASE_OUT, delay: 0.2 }}
                className="font-display pl-[0.18em] text-3xl font-medium"
            >
                MAIDORA
            </m.span>
        </m.div>
    );
}
