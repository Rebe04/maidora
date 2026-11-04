import Lenis from 'lenis';
import 'lenis/dist/lenis.css';
import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';

const LenisContext = createContext<Lenis | null>(null);

/** The active Lenis instance, or null when smooth scrolling is off (reduced motion, SSR). */
export function useLenis(): Lenis | null {
    return useContext(LenisContext);
}

/** Smooth, inertia-style scrolling for the public site. Native scrolling when the visitor prefers reduced motion. */
export function SmoothScroll({ children }: { children: ReactNode }) {
    const [lenis, setLenis] = useState<Lenis | null>(null);

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        // `anchors` makes in-page links (#quote…) glide too. Lenis honours the global
        // `scroll-margin-top` (app.css), which clears the sticky header, so no offset here.
        const instance = new Lenis({ autoRaf: true, anchors: true });
        setLenis(instance);

        return () => {
            instance.destroy();
            setLenis(null);
        };
    }, []);

    return <LenisContext.Provider value={lenis}>{children}</LenisContext.Provider>;
}
