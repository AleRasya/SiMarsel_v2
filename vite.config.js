import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/pages/auth/index.js',
                'resources/js/pages/settings/index.js',
                'resources/js/pages/settings/markaz-page.js',
                'resources/js/pages/performance/index.js',
                'resources/js/pages/tasks/index.js',
                'resources/js/pages/promo/index.js',
                'resources/js/pages/creativedesk/dashboard.js',
                'resources/js/pages/creativedesk/data-talent.js',
                'resources/js/pages/create-konten/index.js',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600, 700],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
