import react from '@vitejs/plugin-react';
import { resolve } from 'node:path';
import laravel from 'laravel-vite-plugin';
import {
    defineConfig
} from 'vite';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    esbuild: {
        jsx: 'automatic',
    },
    resolve: {
        alias: {
            // Ziggy ships with the Composer package; the SSR bundle imports `route()` from it.
            'ziggy-js': resolve(__dirname, 'vendor/tightenco/ziggy'),
        },
    },
});