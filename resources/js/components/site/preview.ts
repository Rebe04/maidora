import { type ContentImages } from '@/types/content';
import { useEffect, useMemo, useState } from 'react';

export const PREVIEW_MESSAGE = 'maidora:preview';
export const PREVIEW_READY = `${PREVIEW_MESSAGE}:ready`;

/**
 * In the admin's preview iframe, unsaved editor content arrives via postMessage
 * and replaces the server props, so the page updates as the owner types.
 */
export function usePreviewContent<T>(content: T, enabled: boolean): T {
    const [live, setLive] = useState(content);

    useEffect(() => setLive(content), [content]);

    useEffect(() => {
        if (!enabled) return;

        const onMessage = (event: MessageEvent) => {
            // Only the editor that embeds this page may drive it.
            if (event.origin !== window.location.origin || event.source !== window.parent || event.data?.type !== PREVIEW_MESSAGE) return;
            setLive(event.data.content as T);
        };
        window.addEventListener('message', onMessage);
        if (window.parent !== window) window.parent.postMessage({ type: PREVIEW_READY }, window.location.origin);

        return () => window.removeEventListener('message', onMessage);
    }, [enabled]);

    return live;
}

/**
 * The editable page's `{content, images}` pair, live in the admin preview.
 * Every page uses this, matching what the page editor posts.
 */
export function usePagePreview<T>(content: T, images: ContentImages, enabled: boolean): { content: T; images: ContentImages } {
    const published = useMemo(() => ({ content, images }), [content, images]);

    return usePreviewContent(published, enabled);
}
