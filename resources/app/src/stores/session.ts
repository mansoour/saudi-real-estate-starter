import { defineStore } from 'pinia';
import { ApiError, type ApiClient } from '@/api/client';

export interface CurrentUser {
    id: number;
    name: string;
    email: string;
    email_verified: boolean;
    /** The community profile photo, or null for the initial. */
    avatar_url?: string | null;
    plan?: string | null;
    locale: string;
    preferred_locale: string | null;
    capabilities: {
        access_admin: boolean;
    };
    /** Feature code => whether this member may use it (switched on and in their plan). */
    features?: Record<string, boolean>;
    /** Metered features: uses so far and the plan's limit (null: no limit). */
    allowances?: Record<string, { used: number; limit: number | null }>;
    /** The member's trial: a paid plan's (with its name) or the free plan's; the day it ends and whether it has. */
    trial?: { ends_on: string | null; ended: boolean; plan?: string | null } | null;
}

type Status = 'idle' | 'loading' | 'ready' | 'error';

/**
 * Who is signed in. Guests are a normal state (onboarding works
 * without an account), so 401 resolves to `user = null`, not an error.
 */
export const useSessionStore = defineStore('session', {
    state: () => ({
        user: null as CurrentUser | null,
        status: 'idle' as Status,
        errorCode: null as string | null,
    }),

    getters: {
        isSignedIn: (state) => state.user !== null,
        /** Unknown features count as available; the server has the final say. */
        hasFeature: (state) => (code: string) => state.user?.features?.[code] !== false,
    },

    actions: {
        async load(api: ApiClient) {
            this.status = 'loading';
            this.errorCode = null;

            try {
                const response = await api.get<{ data: CurrentUser }>('/me');
                this.user = response.data;
                this.status = 'ready';
            } catch (error) {
                this.user = null;

                if (error instanceof ApiError && error.status === 401) {
                    this.status = 'ready';
                } else {
                    this.status = 'error';
                    this.errorCode = error instanceof ApiError ? error.code : 'server_error';
                }
            }
        },
    },
});
