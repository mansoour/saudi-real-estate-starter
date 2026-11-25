/**
 * Minimal /api/v1 client. The browser build authenticates with Laravel's session
 * cookie and XSRF token (Sanctum stateful API); tokens are never kept in storage.
 * A mobile build will swap in a token-based transport behind the same interface.
 */
export interface ApiFieldError {
    code: string;
    params: Array<string | number | boolean>;
    message: string | null;
}

export interface ApiErrorBody {
    code: string;
    message: string;
    params: Record<string, string | number | boolean>;
    fields?: Record<string, ApiFieldError[]>;
}

export class ApiError extends Error {
    constructor(
        public readonly status: number,
        public readonly code: string,
        public readonly params: Record<string, string | number | boolean> = {},
        public readonly fields: Record<string, ApiFieldError[]> = {},
        message = code,
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

export interface ApiClientOptions {
    baseUrl: string;
    getLocale: () => string;
    fetchImpl?: typeof fetch;
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

function readCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.split('; ').find((part) => part.startsWith(`${name}=`));

    return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

export function createApiClient(options: ApiClientOptions) {
    const fetchImpl = options.fetchImpl ?? fetch.bind(globalThis);

    async function request<T>(method: Method, path: string, body?: unknown): Promise<T> {
        const headers: Record<string, string> = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-Locale': options.getLocale(),
        };

        const xsrf = readCookie('XSRF-TOKEN');
        if (xsrf) {
            headers['X-XSRF-TOKEN'] = xsrf;
        }

        // Files go as multipart form data; everything else as JSON.
        const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
        if (body !== undefined && !isForm) {
            headers['Content-Type'] = 'application/json';
        }

        let response: Response;

        try {
            response = await fetchImpl(`${options.baseUrl}${path}`, {
                method,
                headers,
                credentials: 'same-origin',
                body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body),
            });
        } catch {
            throw new ApiError(0, 'network');
        }

        if (response.status === 204) {
            return undefined as T;
        }

        const payload = await response.json().catch(() => null);

        if (!response.ok) {
            const error = (payload as { error?: ApiErrorBody } | null)?.error;

            throw new ApiError(
                response.status,
                error?.code ?? 'request_failed',
                error?.params ?? {},
                error?.fields ?? {},
                error?.message,
            );
        }

        return payload as T;
    }

    return {
        get: <T>(path: string) => request<T>('GET', path),
        post: <T>(path: string, body?: unknown) => request<T>('POST', path, body),
        put: <T>(path: string, body?: unknown) => request<T>('PUT', path, body),
        patch: <T>(path: string, body?: unknown) => request<T>('PATCH', path, body),
        delete: <T>(path: string) => request<T>('DELETE', path),
    };
}

export type ApiClient = ReturnType<typeof createApiClient>;
