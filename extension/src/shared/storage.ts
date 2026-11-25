import type { PairingStart } from './api';

/**
 * Where the extension keeps state (plan §11):
 * - local: the scoped token, an unfinished pairing (so the popup can close and reopen) and the
 *   cached translation catalog. Disconnecting or a revoked token clears the account part.
 */
const TOKEN = 'saas.token';
const PAIRING = 'saas.pairing';
const CATALOG = 'saas.catalog';

export type PendingPairing = Pick<PairingStart, 'pairing_id' | 'user_code' | 'secret' | 'expires_at' | 'interval' | 'approve_url'>;

export interface CachedCatalog {
    locale: string;
    version: string;
    messages: Record<string, unknown>;
}

export const storage = {
    async token(): Promise<string | null> {
        return ((await chrome.storage.local.get(TOKEN))[TOKEN] as string | undefined) ?? null;
    },
    async setToken(token: string): Promise<void> {
        await chrome.storage.local.set({ [TOKEN]: token });
        await chrome.storage.local.remove(PAIRING);
    },
    async pairing(): Promise<PendingPairing | null> {
        return ((await chrome.storage.local.get(PAIRING))[PAIRING] as PendingPairing | undefined) ?? null;
    },
    async setPairing(pairing: PendingPairing | null): Promise<void> {
        await (pairing ? chrome.storage.local.set({ [PAIRING]: pairing }) : chrome.storage.local.remove(PAIRING));
    },
    async catalog(locale: string): Promise<CachedCatalog | null> {
        const cached = (await chrome.storage.local.get(CATALOG))[CATALOG] as CachedCatalog | undefined;

        return cached?.locale === locale ? cached : null;
    },
    async setCatalog(catalog: CachedCatalog): Promise<void> {
        await chrome.storage.local.set({ [CATALOG]: catalog });
    },
    /** Sign-out or revocation: remove the token and the pairing. */
    async clearAccount(): Promise<void> {
        await chrome.storage.local.remove([TOKEN, PAIRING]);
    },
};
