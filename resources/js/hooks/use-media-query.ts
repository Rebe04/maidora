import { useEffect, useState } from 'react';

/**
 * Whether a media query matches. Always false on the server and on the first
 * client render, so SSR markup hydrates cleanly; it updates right after mount.
 */
export function useMediaQuery(query: string): boolean {
    const [matches, setMatches] = useState(false);

    useEffect(() => {
        const list = window.matchMedia(query);
        const update = () => setMatches(list.matches);
        update();
        list.addEventListener('change', update);

        return () => list.removeEventListener('change', update);
    }, [query]);

    return matches;
}

/**
 * Whether the visitor asked for reduced motion, read only after mount so the
 * SSR markup and the first client render agree (Motion's own hook doesn't).
 */
export function usePrefersReducedMotion(): boolean {
    return useMediaQuery('(prefers-reduced-motion: reduce)');
}

/** Desktop-sized screen with motion allowed: where the scroll-driven effects run. */
export function useRichMotion(minWidth = 1024): boolean {
    return useMediaQuery(`(min-width: ${minWidth}px) and (prefers-reduced-motion: no-preference)`);
}
