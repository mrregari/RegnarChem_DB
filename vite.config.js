import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    build: {
        // Минификация JS (esbuild) и CSS при `npm run build`; в имена файлов добавляется хеш для кэша.
        minify: 'esbuild',
        cssMinify: true,
    },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // Скрипты страниц (раньше были встроены в Blade). Подключаются через @vite в нужных видах.
                'resources/js/pages/equipment-catalog.js',
                'resources/js/pages/loadout-create.js',
                'resources/js/pages/reagent-drawer.js',
                'resources/js/pages/reagent-selection.js',
            ],
            refresh: true,
        }),
    ],
});
