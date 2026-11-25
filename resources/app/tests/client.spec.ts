import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError, createApiClient } from '@/api/client';

function jsonResponse(status: number, body: unknown): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

afterEach(() => {
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

describe('api client', () => {
    it('sends the locale, JSON headers and the XSRF token with same-origin credentials', async () => {
        document.cookie = 'XSRF-TOKEN=abc%3D';
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, { data: { ok: true } }));
        const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'ar', fetchImpl });

        await expect(api.put('/locale', { locale: 'ar' })).resolves.toEqual({ data: { ok: true } });

        const [url, init] = fetchImpl.mock.calls[0]!;
        expect(url).toBe('/api/v1/locale');
        expect(init.credentials).toBe('same-origin');
        expect(init.headers['X-Locale']).toBe('ar');
        expect(init.headers['X-XSRF-TOKEN']).toBe('abc=');
        expect(init.body).toBe('{"locale":"ar"}');
    });

    it('turns the error envelope into an ApiError with its stable code', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(
            jsonResponse(409, { error: { code: 'stale_revision', message: 'Changed elsewhere', params: { current_revision: 3 } } }),
        );
        const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl });

        const error = await api.patch('/profiles/1', {}).catch((e: unknown) => e);

        expect(error).toBeInstanceOf(ApiError);
        expect(error).toMatchObject({ status: 409, code: 'stale_revision', params: { current_revision: 3 } });
    });

    it('reports network failures with the network code', async () => {
        const fetchImpl = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'));
        const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl });

        await expect(api.get('/me')).rejects.toMatchObject({ status: 0, code: 'network' });
    });
});
