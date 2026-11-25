import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import AppLoadError from '@/components/AppLoadError.vue';
import { appContextKey } from '@/context';
import { createAppI18n } from '@/i18n';
import { createApiClient } from '@/api/client';
import type { AppBootstrap } from '@/bootstrap';
import { useSessionStore, type CurrentUser } from '@/stores/session';

function mountError(code: string, fetchImpl = vi.fn()) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const i18n = createAppI18n('en', 'en', [{ code: 'en', nativeName: 'English', direction: 'ltr' }]);
    const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl: fetchImpl as unknown as typeof fetch });
    useSessionStore().user = { id: 1, name: 'Fixture Member', email: 'member@example.test', email_verified: false } as CurrentUser;

    return mount(AppLoadError, { props: { code }, global: { plugins: [i18n, pinia], provide: { [appContextKey as symbol]: { api, bootstrap: {} as AppBootstrap, i18n } } } });
}

describe('AppLoadError', () => {
    it('explains an unverified email and sends the link again on request', async () => {
        const fetchImpl = vi.fn(async () => new Response(JSON.stringify({ data: { sent: true, verified: false } }), { status: 202 }));
        const wrapper = mountError('email_unverified', fetchImpl);

        expect(wrapper.find('[data-test="verify-email-notice"]').text()).toContain('member@example.test');
        expect(wrapper.find('[data-test="load-error"]').exists()).toBe(false);

        await wrapper.find('[data-test="verify-email-resend"]').trigger('click');
        await flushPromises();

        expect(fetchImpl).toHaveBeenCalledWith('/api/v1/me/verification-email', expect.objectContaining({ method: 'POST' }));
        expect(wrapper.find('[data-test="verify-email-outcome"]').text()).toContain('A new link is on its way to member@example.test.');
    });

    it('shows other errors with a way to try again', async () => {
        const wrapper = mountError('server_error');

        expect(wrapper.find('[data-test="verify-email-notice"]').exists()).toBe(false);
        await wrapper.find('[data-test="load-error"] button').trigger('click');

        expect(wrapper.emitted('retry')).toHaveLength(1);
    });
});
