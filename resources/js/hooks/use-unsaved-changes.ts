import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

const MESSAGE = 'You have unsaved changes. Leave without saving?';

/**
 * Warns before closing the tab or visiting another page while a form is dirty. Saves (non-GET
 * visits) pass through, and so do link prefetches: Inertia fires `before` for them on hover.
 */
export function useUnsavedChanges(isDirty: boolean) {
    const dirty = useRef(isDirty);
    dirty.current = isDirty;

    useEffect(() => {
        const onBeforeUnload = (event: BeforeUnloadEvent) => {
            if (dirty.current) event.preventDefault();
        };
        window.addEventListener('beforeunload', onBeforeUnload);

        const removeRouterGuard = router.on('before', (event) => {
            const { visit } = event.detail;
            if (dirty.current && visit.method === 'get' && !visit.prefetch && !window.confirm(MESSAGE)) event.preventDefault();
        });

        return () => {
            window.removeEventListener('beforeunload', onBeforeUnload);
            removeRouterGuard();
        };
    }, []);
}
