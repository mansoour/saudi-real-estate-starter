import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/app/src', import.meta.url)),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/app/tests/**/*.spec.{ts,js}'],
        // The shipped English and Arabic words, which the app itself fetches as it starts.
        setupFiles: ['resources/app/tests/setup.ts'],
    },
});
