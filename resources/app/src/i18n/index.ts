import { createI18n, type I18nOptions } from 'vue-i18n';
import type { ApiClient } from '@/api/client';
import type { LocaleOption } from '@/bootstrap';
import { pluralRulesFor } from './plural';

/**
 * Catalogs are generated from Laravel's lang/ files (`php artisan catalog:export`).
 * English and Arabic ship with the app as offline fallbacks, each in its own file fetched
 * when that language is used (a visitor downloads one language, not both); newer or
 * additional published catalogs are fetched as JSON data — never as code.
 */
// Generated JSON: nested keys ending in message strings.
interface MessageTree {
    [key: string]: string | MessageTree;
}

interface Catalog {
    version: string;
    messages: MessageTree;
}

const loaders: Record<string, () => Promise<Catalog>> = {
    en: () => import('./catalogs/en.json').then((module) => module.default as Catalog),
    ar: () => import('./catalogs/ar.json').then((module) => module.default as Catalog),
};
const bundled: Record<string, Catalog> = {};

/** Fetches the shipped catalogs of these languages (once each); languages without one are skipped. */
export async function loadBundledCatalogs(...locales: string[]): Promise<void> {
    await Promise.all(locales.filter((code) => !bundled[code] && loaders[code]).map(async (code) => {
        bundled[code] = await loaders[code]!();
    }));
}

/**
 * The catalog the app starts with: the page's language when it ships with the app, else the
 * fallback language (whose words fill any gaps of a language added in administration).
 */
export function loadStartingCatalog(locale: string, fallbackLocale: string): Promise<void> {
    return loadBundledCatalogs(loaders[locale] ? locale : fallbackLocale);
}

export function createAppI18n(locale: string, fallbackLocale: string, locales: LocaleOption[]) {
    // Copies, because vue-i18n mutates the objects it is given. Locales are runtime data
    // (admins can add one), so messages are not typed per key.
    const messages = Object.fromEntries(
        Object.entries(bundled).map(([code, catalog]) => [code, structuredClone(catalog.messages)]),
    ) as I18nOptions['messages'];

    return createI18n({
        legacy: false,
        locale,
        fallbackLocale,
        messages,
        pluralRules: pluralRulesFor(locales.map((l) => l.code)),
        missingWarn: false,
        fallbackWarn: false,
    });
}

export type AppI18n = ReturnType<typeof createAppI18n>;

/**
 * Makes sure `locale` has messages. With a known server `version`, a bundled
 * catalog is replaced when it is outdated; without one, a bundled catalog is used as-is.
 */
export async function ensureCatalog(i18n: AppI18n, api: ApiClient, locale: string, version?: string): Promise<void> {
    await loadBundledCatalogs(locale).catch(() => undefined);
    const local = bundled[locale];

    if (local && (version === undefined || local.version === version)) {
        // Switching to a language the app did not start in: its shipped words.
        if (Object.keys(i18n.global.getLocaleMessage(locale)).length === 0) {
            i18n.global.setLocaleMessage(locale, structuredClone(local.messages) as never);
        }
        return;
    }

    const response = await api.get<{ data: Catalog }>(`/catalogs/${encodeURIComponent(locale)}`);
    i18n.global.setLocaleMessage(locale, response.data.messages as never);
}

export function applyDocumentLocale(locale: string, direction: 'ltr' | 'rtl'): void {
    document.documentElement.lang = locale;
    document.documentElement.dir = direction;
}
