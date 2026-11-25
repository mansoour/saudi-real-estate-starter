import { inject, type InjectionKey } from 'vue';
import type { ApiClient } from '@/api/client';
import type { AppBootstrap } from '@/bootstrap';
import type { AppI18n } from '@/i18n';

export interface AppContext {
    api: ApiClient;
    bootstrap: AppBootstrap;
    i18n: AppI18n;
}

export const appContextKey: InjectionKey<AppContext> = Symbol('saas.app');

export function useAppContext(): AppContext {
    const context = inject(appContextKey);

    if (!context) {
        throw new Error('App context was not provided.');
    }

    return context;
}
