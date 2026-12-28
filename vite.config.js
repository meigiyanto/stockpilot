import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
                optimizedFallbacks: false
            ],
        }),
    ],
    build: {
        cssMinify: false,
        minify: true,
        chunkSizeWarningLimit: 500000,
    },
    server: {
        watch: {
            ignored: [
                '**/storage/**',
                '**/bootstrap/cache/**',
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    }
});
