import { useEffect, useRef } from 'react';

/** Ctrl/⌘ + S runs `save` instead of the browser's "Save page". */
export function useSaveShortcut(save: () => void) {
    const latest = useRef(save);
    latest.current = save;

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                latest.current();
            }
        };
        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);
}
