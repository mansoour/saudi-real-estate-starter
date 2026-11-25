import { defineConfig } from 'vite';
import { fileURLToPath, URL } from 'node:url';
import { siteOrigin } from './vite.config';

/**
 * Background service worker: alerts and the extension's lifecycle. Built as one classic
 * script next to the popup output.
 */
export default defineConfig({
    root: fileURLToPath(new URL('.', import.meta.url)),
    publicDir: false,
    define: { 'import.meta.env.VITE_SAAS_ORIGIN': JSON.stringify(siteOrigin()) },
    build: {
        outDir: 'dist',
        emptyOutDir: false,
        target: 'chrome120',
        lib: {
            entry: fileURLToPath(new URL('./src/background/index.ts', import.meta.url)),
            formats: ['iife'],
            name: 'ExtensionBackground',
            fileName: () => 'background.js',
        },
    },
});
