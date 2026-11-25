import ar from '../i18n/catalogs/ar.json';
import en from '../i18n/catalogs/en.json';

/**
 * Extension strings come from the same Laravel catalogs as the website (groups
 * `extension` and `errors`). The bundled copy works offline; a newer published
 * catalog replaces it (plan §22: runtime strings follow the published catalog).
 */
export type Messages = Record<string, unknown>;

interface Catalog {
    version: string;
    messages: Messages;
}

export const BUNDLED: Record<string, Catalog> = { en, ar };
export const FALLBACK_LOCALE = 'en';

export function pickLocale(preferred: string | null | undefined): string {
    const base = (preferred ?? '').toLowerCase().split(/[-_]/)[0] ?? '';

    return base in BUNDLED ? base : FALLBACK_LOCALE;
}

export const directionOf = (locale: string): 'rtl' | 'ltr' => (locale === 'ar' ? 'rtl' : 'ltr');

function lookup(messages: Messages, key: string): string | null {
    let node: unknown = messages;

    for (const part of key.split('.')) {
        if (node === null || typeof node !== 'object') {
            return null;
        }
        node = (node as Record<string, unknown>)[part];
    }

    return typeof node === 'string' ? node : null;
}

function keysOf(messages: Messages, prefix = ''): string[] {
    return Object.entries(messages).flatMap(([key, value]) =>
        value !== null && typeof value === 'object' ? keysOf(value as Messages, `${prefix}${key}.`) : [`${prefix}${key}`],
    );
}

/**
 * Whether a catalog from the server can replace the bundled strings: only when it has every
 * string this version of the extension knows. A catalog missing some comes from a server older
 * than the extension (not yet updated), and would show old wording or English instead.
 */
export function isCurrentCatalog(messages: Messages, locale: string): boolean {
    const bundled = BUNDLED[locale]?.messages;
    if (!bundled) {
        return false;
    }

    return keysOf(bundled).every((key) => lookup(messages, key) !== null);
}

export function createTranslator(messages: Messages, fallback: Messages = BUNDLED[FALLBACK_LOCALE]?.messages ?? {}, local: Messages = {}) {
    return (key: string, params: Record<string, string | number> = {}): string => {
        // The chosen catalog, then the bundled one in the same language, then English.
        const template = lookup(messages, key) ?? lookup(local, key) ?? lookup(fallback, key) ?? key;

        return template
            .replace(/\{(\w+)\}/g, (match, name: string) => (name in params ? String(params[name]) : match))
            // vue-i18n literal escapes ({'@'}, {'|'}) written by the catalog exporter.
            .replace(/\{'([^']*)'\}/g, '$1');
    };
}

export type Translate = ReturnType<typeof createTranslator>;
