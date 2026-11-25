import { describe, expect, it, vi } from 'vitest';
import { createApi, ExtensionApiError } from '../src/shared/api';
import { BUNDLED, createTranslator, isCurrentCatalog, pickLocale } from '../src/shared/i18n';

describe('extension i18n', () => {
    it('uses the bundled Laravel catalogs with placeholders and English fallback', () => {
        const t = createTranslator(BUNDLED.ar?.messages ?? {});

        expect(t('extension.usage.of', { used: 3, limit: 10 })).toBe('استخدمت 3 من 10');
        expect(t('errors.pairing_expired')).toContain('انتهت صلاحية');

        const partial = createTranslator({ extension: {} });
        expect(partial('extension.connect.button')).toMatch(/^Connect to \S/);
    });

    it('picks a supported language from the browser or account', () => {
        expect(pickLocale('ar-SA')).toBe('ar');
        expect(pickLocale('fr')).toBe('en');
        expect(pickLocale(null)).toBe('en');
    });
});

describe('catalogs from the server', () => {
    it('are used only when they have every string this version knows, so an older server never shows old or English text', () => {
        const bundled = BUNDLED.ar?.messages ?? {};
        expect(isCurrentCatalog(bundled, 'ar')).toBe(true);

        const older = JSON.parse(JSON.stringify(bundled)) as { extension: Record<string, unknown> };
        delete older.extension[Object.keys(older.extension)[0] as string];
        expect(isCurrentCatalog(older, 'ar')).toBe(false);
    });

    it('fall back to the bundled string in the same language before English', () => {
        const t = createTranslator({ extension: {} }, BUNDLED.en?.messages ?? {}, BUNDLED.ar?.messages ?? {});
        expect(t('extension.title')).toBe(createTranslator(BUNDLED.ar?.messages ?? {})('extension.title'));
    });
});

describe('extension API client', () => {
    it('sends the token as a bearer header without cookies and maps error codes', async () => {
        const fetchImpl = vi.fn(async () => new Response(JSON.stringify({ error: { code: 'token_scope' } }), { status: 403 }));
        const api = createApi({ origin: 'https://example.test', getToken: async () => 'secret-token', getLocale: () => 'ar', fetchImpl: fetchImpl as unknown as typeof fetch });

        await expect(api.home()).rejects.toEqual(new ExtensionApiError('token_scope', 403));

        const [url, init] = fetchImpl.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('https://example.test/api/v1/extension/home');
        expect(init.credentials).toBe('omit');
        expect((init.headers as Record<string, string>).Authorization).toBe('Bearer secret-token');
        expect((init.headers as Record<string, string>)['X-Locale']).toBe('ar');
    });

    it('starts pairing without a token', async () => {
        const fetchImpl = vi.fn(async () => new Response(JSON.stringify({ data: { pairing_id: 'p', user_code: 'ABCD-EFGH' } }), { status: 201 }));
        const api = createApi({ origin: 'https://example.test', getToken: async () => 'unused', getLocale: () => 'en', fetchImpl: fetchImpl as unknown as typeof fetch });

        await api.startPairing('0.1.0', 'Win32');

        const [, init] = fetchImpl.mock.calls[0] as unknown as [string, RequestInit];
        expect((init.headers as Record<string, string>).Authorization).toBeUndefined();
    });

    it('reports network failures with a stable code', async () => {
        const api = createApi({ origin: 'https://example.test', getToken: async () => null, getLocale: () => 'en', fetchImpl: (async () => { throw new TypeError('offline'); }) as unknown as typeof fetch });

        await expect(api.session()).rejects.toMatchObject({ code: 'network', status: 0 });
    });
});
