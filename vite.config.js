import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/landing.css', 'resources/js/landing.js', 'resources/css/door.css', 'resources/js/door.js', 'resources/css/portal.css', 'resources/js/portal.js', 'resources/css/bubble.css', 'resources/js/bubble.js', 'resources/js/workshop/html.js', 'resources/js/workshop/sql.js', 'resources/js/workshop/python.js', 'resources/js/workshop/policy.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    // Files named in a stylesheet are looked up next to it, so the site also works from a sub-folder.
    experimental: { renderBuiltUrl: (name, { hostType }) => (hostType === 'css' ? { relative: true } : undefined) },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
