import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { PageTransition } from './components/site/page-transition';
import { resolveTitle } from './lib/inertia';

declare global {
    const route: typeof routeFn;
}

createInertiaApp({
    title: resolveTitle,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        // Hydrate server-rendered markup when SSR is running; otherwise render from scratch.
        if (el.hasChildNodes()) {
            hydrateRoot(
                el,
                <>
                    <App {...props} />
                    <PageTransition />
                </>,
            );

            return;
        }

        createRoot(el).render(
            <>
                <App {...props} />
                <PageTransition />
            </>,
        );
    },
    progress: {
        color: '#33A090',
    },
});
