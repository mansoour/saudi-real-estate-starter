import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import DevicesPage from '@/pages/DevicesPage.vue';
import { appContextKey } from '@/context';
import { createAppI18n } from '@/i18n';
import { createApiClient } from '@/api/client';
import type { AppBootstrap } from '@/bootstrap';
import type { ConnectedDevice } from '@/api/devices';

const device: ConnectedDevice = {
    id: 5, kind: 'chrome_extension', extension_version: '0.1.0', platform: 'Win32',
    connected_at: '2026-10-01T09:00:00Z', last_used_at: null, expires_at: '2026-12-30T09:00:00Z', expired: false,
};

function mountPage(devices: ConnectedDevice[][]) {
    const calls: { method: string; url: string; body: unknown }[] = [];
    let listCall = 0;
    const fetchImpl = vi.fn(async (url: string, init: RequestInit) => {
        calls.push({ method: init.method ?? 'GET', url, body: init.body ? JSON.parse(String(init.body)) : null });
        if (url.endsWith('/devices') && (init.method ?? 'GET') === 'GET') {
            return new Response(JSON.stringify({ data: devices[Math.min(listCall++, devices.length - 1)] }), { status: 200 });
        }
        if (url.endsWith('/extension/pairings/approve')) {
            return new Response(JSON.stringify({ data: { extension_version: '0.1.0', platform: 'Win32' } }), { status: 200 });
        }
        return new Response(null, { status: 204 });
    });
    const i18n = createAppI18n('en', 'en', [{ code: 'en', nativeName: 'English', direction: 'ltr' }]);
    const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl: fetchImpl as unknown as typeof fetch });
    const wrapper = mount(DevicesPage, { global: { plugins: [createPinia(), i18n], provide: { [appContextKey as symbol]: { api, bootstrap: {} as AppBootstrap, i18n } } } });

    return { wrapper, calls };
}

// Each test starts with no message seen and a fresh session store.
beforeEach(() => { window.localStorage.clear(); setActivePinia(createPinia()); });

describe('DevicesPage', () => {
    it('connects an extension only after the applicant confirms the code is their own', async () => {
        const { wrapper, calls } = mountPage([[], [device]]);
        await flushPromises();
        expect(wrapper.find('[data-test="empty"]').exists()).toBe(true);
        expect(document.body.querySelector('[data-test="apply-with-extension"]')).toBeNull();

        await wrapper.find('#pairing-code').setValue('abcd-efgh');
        const submit = wrapper.find('[data-test="connect-form"] button[type="submit"]');
        expect(submit.attributes('disabled')).toBeDefined();

        await wrapper.find('[data-test="confirm"] input').setValue(true);
        await wrapper.find('[data-test="connect-form"]').trigger('submit');
        await flushPromises();

        expect(calls.find((c) => c.url.endsWith('/extension/pairings/approve'))?.body).toEqual({ user_code: 'abcd-efgh', confirmed: true });
        expect(wrapper.find('[data-test="connected"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="device"]').text()).toContain('Chrome extension');
        // Linked: pairing another browser waits behind a button.
        expect(wrapper.find('[data-test="connect-form"]').exists()).toBe(false);
        await wrapper.find('[data-test="add-another"]').trigger('click');
        expect(wrapper.find('[data-test="connect-form"]').exists()).toBe(true);
    });

    it('disconnects a device after confirmation', async () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const { wrapper, calls } = mountPage([[device], []]);
        await flushPromises();

        await wrapper.find('[data-test="device"] button').trigger('click');
        await flushPromises();

        expect(calls.some((c) => c.method === 'DELETE' && c.url.endsWith('/devices/5'))).toBe(true);
        expect(wrapper.find('[data-test="empty"]').exists()).toBe(true);
    });
});
