import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from '@/App.vue';
import { createApiClient } from '@/api/client';
import { readBootstrap } from '@/bootstrap';
import { appContextKey } from '@/context';
import { applyDocumentLocale, createAppI18n, ensureCatalog, loadStartingCatalog } from '@/i18n';
import { createAppRouter } from '@/router';
import { startFloatingActions } from '../../js/floating-actions';
import { startFooterSeal } from '../../js/footer-seal';
import { pingPresence, startPresence } from '../../js/presence';

/** The app has started: the logo loader fades out (300ms), then leaves the page. No added waiting. */
function hidePreloader(): void {
    const loader = document.querySelector<HTMLElement>('[data-preloader]');
    if (!loader) {
        return;
    }
    loader.classList.add('is-done');
    window.setTimeout(() => loader.remove(), 350);
}

async function start() {
    const element = document.getElementById('app');

    if (!element) {
        return;
    }

    const bootstrap = readBootstrap(element);
    await loadStartingCatalog(bootstrap.locale, bootstrap.fallbackLocale).catch(() => undefined);
    const i18n = createAppI18n(bootstrap.locale, bootstrap.fallbackLocale, bootstrap.locales);
    const api = createApiClient({
        baseUrl: bootstrap.apiBase,
        getLocale: () => i18n.global.locale.value,
    });

    // A newer published catalog replaces the bundled one; if that fails, the bundled copy still works.
    await ensureCatalog(i18n, api, bootstrap.locale, bootstrap.catalogVersion).catch(() => undefined);
    applyDocumentLocale(bootstrap.locale, bootstrap.direction);

    const router = createAppRouter();
    // Live view: in-app navigation does not load a page, so tell the server where we are.
    router.afterEach(() => pingPresence());

    createApp(App)
        .provide(appContextKey, { api, bootstrap, i18n })
        .use(createPinia())
        .use(i18n)
        .use(router)
        .mount(element);
    startPresence();
    hidePreloader();
    // The verified-store badge gets the site's colours here too, not only on the website's pages.
    startFooterSeal();
    startFloatingActions();
}

void start();
