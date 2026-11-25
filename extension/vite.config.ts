import { defineConfig, type Plugin } from 'vite';
import { fileURLToPath, URL } from 'node:url';

/**
 * Chrome extension build (Manifest V3), separate from the website build (ADR-010).
 * Step 1 of `npm run extension:build`: the popup page and manifest. Step 2
 * (vite.background.config.ts) adds the service worker as one classic script.
 */
export const EXTENSION_VERSION = '1.0.0';

const root = fileURLToPath(new URL('.', import.meta.url));

export function siteOrigin(): string {
    const origin = (process.env.SAAS_ORIGIN ?? 'http://localhost:8010').replace(/\/+$/, '');
    const url = new URL(origin);
    const local = ['localhost', '127.0.0.1'].includes(url.hostname);

    // Tokens travel to this origin: anything but local development must be HTTPS.
    if (url.protocol !== 'https:' && !(local && url.protocol === 'http:')) {
        throw new Error(`SAAS_ORIGIN must be https (got ${origin}).`);
    }

    return url.origin;
}

function manifest(origin: string): Plugin {
    return {
        name: 'saas-manifest',
        generateBundle() {
            this.emitFile({
                type: 'asset',
                fileName: 'manifest.json',
                source: JSON.stringify({
                    manifest_version: 3,
                    name: '__MSG_extName__',
                    short_name: '__MSG_extShortName__',
                    description: '__MSG_extDescription__',
                    version: EXTENSION_VERSION,
                    default_locale: 'en',
                    minimum_chrome_version: '120',
                    icons: { 16: 'icons/icon-16.png', 32: 'icons/icon-32.png', 48: 'icons/icon-48.png', 128: 'icons/icon-128.png' },
                    action: { default_popup: 'popup.html', default_title: '__MSG_extActionTitle__', default_icon: { 16: 'icons/icon-16.png', 24: 'icons/icon-24.png', 32: 'icons/icon-32.png', 48: 'icons/icon-48.png' } },
                    // storage: the token and settings. alarms + notifications: a check every
                    // 15 minutes for new notifications. No access to the pages you visit.
                    permissions: ['storage', 'alarms', 'notifications'],
                    // Alt+S opens the extension; members can change it in chrome://extensions/shortcuts.
                    commands: { _execute_action: { suggested_key: { default: 'Alt+S', mac: 'Alt+S' }, description: '__MSG_extActionTitle__' } },
                    background: { service_worker: 'background.js' },
                    host_permissions: [`${origin}/*`],
                }, null, 2),
            });
        },
    };
}

export default defineConfig(() => {
    const origin = siteOrigin();

    return {
        root,
        base: './',
        publicDir: 'public',
        define: { 'import.meta.env.VITE_SAAS_ORIGIN': JSON.stringify(origin) },
        plugins: [manifest(origin)],
        build: {
            outDir: 'dist',
            emptyOutDir: true,
            target: 'chrome120',
            modulePreload: false,
            rollupOptions: {
                input: {
                    popup: fileURLToPath(new URL('./popup.html', import.meta.url)),
                },
            },
        },
    };
});
