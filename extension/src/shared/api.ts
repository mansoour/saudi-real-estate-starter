/** API failure with the server's stable error code (`errors.{code}` in the catalog). */
export class ExtensionApiError extends Error {
    constructor(public readonly code: string, public readonly status: number, public readonly params: Record<string, string> = {}) {
        super(code);
    }
}

export interface PairingStart {
    pairing_id: string;
    user_code: string;
    secret: string;
    expires_at: string;
    interval: number;
    approve_url: string;
}

export type PairingPoll = { status: 'pending' } | { status: 'approved'; token: string; expires_at: string };

export interface ExtensionSession {
    user: { name: string; locale: string | null; email_verified: boolean };
    expires_at: string | null;
}

/** The extension's first tab: the getting-started steps, alerts and the release. */
export interface ExtensionHome {
    steps: Array<{ key: string; title: string; note: string; done: boolean; url: string }>;
    current: number | null;
    unread: number;
    alerts: boolean;
    version: { latest: string | null; store_url: string | null; linked_at: string | null };
    /** "Watch how it works" (Admin → Extension), when set. */
    video_url?: string | null;
}

/** The usage tab: the plan, its month and each limited feature. */
export interface ExtensionUsage {
    plan: string | null;
    plan_code?: string | null;
    /** Monthly or yearly, already in the member's language. */
    period?: string | null;
    cycle: { start: string; end: string };
    rows: Array<{
        code: string; name: string; meter: 'count' | 'lifetime' | 'monthly' | 'daily'; included: boolean; used: number; limit: number | null; percent: number | null;
        /** Extra uses bought for this period (already in the limit), kept until extra_until. */
        extra?: number; extra_until?: string | null;
        /** When a limit that is not monthly starts again. */
        resets_on?: string | null;
    }>;
    buys_extra?: boolean;
}

export interface ExtensionAlert {
    id: string;
    title: string;
    body: string | null;
    url: string | null;
    read: boolean;
    created_at: string;
    ago: string;
}

export interface ExtensionAlerts {
    alerts: boolean;
    unread: number;
    /** The version members should have (Admin → Extension); older ones ask Chrome to update. */
    latest_version?: string | null;
    items: ExtensionAlert[];
}

export interface ApiOptions {
    origin: string;
    getToken: () => Promise<string | null>;
    getLocale: () => string;
    /** This extension's version; read from the manifest when not given. */
    version?: string;
    fetchImpl?: typeof fetch;
}

/**
 * Talks to the site's /api/v1 with the extension's own token. No cookies are sent:
 * the extension is never treated as a browser session.
 */
export function createApi(options: ApiOptions) {
    const fetchImpl = options.fetchImpl ?? fetch.bind(globalThis);

    async function request<T>(method: string, path: string, body?: unknown, authenticated = true): Promise<T> {
        const headers: Record<string, string> = { Accept: 'application/json', 'X-Locale': options.getLocale() };
        // The server refuses versions older than staff allow (extension_outdated).
        const version = options.version ?? (typeof chrome !== 'undefined' ? chrome.runtime?.getManifest?.().version : undefined);
        if (version) {
            headers['X-Extension-Version'] = version;
        }
        const token = authenticated ? await options.getToken() : null;

        if (token) {
            headers.Authorization = `Bearer ${token}`;
        }
        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }

        let response: Response;
        try {
            response = await fetchImpl(`${options.origin}/api/v1${path}`, {
                method,
                headers,
                body: body === undefined ? undefined : JSON.stringify(body),
                credentials: 'omit',
            });
        } catch {
            throw new ExtensionApiError('network', 0);
        }

        if (response.status === 204) {
            return undefined as T;
        }

        const json = (await response.json().catch(() => null)) as { data?: T; error?: { code?: string; params?: Record<string, string> } } | null;

        if (!response.ok) {
            throw new ExtensionApiError(json?.error?.code ?? 'request_failed', response.status, json?.error?.params ?? {});
        }

        return json?.data as T;
    }

    return {
        startPairing: (version: string, platform: string | null) =>
            request<PairingStart>('POST', '/extension/pairings', { extension_version: version, platform }, false),
        pollPairing: (pairingId: string, secret: string) =>
            request<PairingPoll>('POST', `/extension/pairings/${encodeURIComponent(pairingId)}/token`, { secret }, false),
        session: () => request<ExtensionSession>('GET', '/extension/session'),
        home: () => request<ExtensionHome>('GET', '/extension/home'),
        usage: () => request<ExtensionUsage>('GET', '/extension/usage'),
        notifications: () => request<ExtensionAlerts>('GET', '/extension/notifications'),
        readNotifications: () => request<void>('POST', '/extension/notifications/read-all'),
        signOut: () => request<void>('DELETE', '/extension/session'),
    };
}

export type ExtensionApi = ReturnType<typeof createApi>;
