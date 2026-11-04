import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

const MESSAGE = 'You have unsaved changes. Leave without saving?';

/** Warns before closing the tab or visiting another page while a form is dirty. Saves (non-GET visits) pass through. */
export function useUnsavedChanges(isDirty: boolean) {
    const dirty = useRef(isDirty);
    dirty.current = isDirty;

    useEffect(() => {
        const onBeforeUnload = (event: BeforeUnloadEvent) => {
            if (dirty.current) event.preventDefault();
        };
        window.addEventListener('beforeunload', onBeforeUnload);

        const removeRouterGuard = router.on('before', (event) => {
            if (dirty.current && event.detail.visit.method === 'get' && !window.confirm(MESSAGE)) event.preventDefault();
        });

        return () => {
            window.removeEventListener('beforeunload', onBeforeUnload);
            removeRouterGuard();
        };
    }, []);
}
