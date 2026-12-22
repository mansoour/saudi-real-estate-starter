import { describe, expect, it } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import HomePage from '@/pages/HomePage.vue';
import { appContextKey } from '@/context';
import { createAppI18n } from '@/i18n';
import { createApiClient } from '@/api/client';
import { useSessionStore, type CurrentUser } from '@/stores/session';
import type { AppBootstrap } from '@/bootstrap';
import type { Dashboard } from '@/api/member';

const bootstrap: AppBootstrap = {
    locale: 'en',
    fallbackLocale: 'en',
    direction: 'ltr',
    catalogVersion: 'test',
    locales: [
        { code: 'en', nativeName: 'English', direction: 'ltr' },
        { code: 'ar', nativeName: 'العربية', direction: 'rtl' },
    ],
    apiBase: '/api/v1',
    urls: { home: '/', login: '/login', register: '/register', logout: '/logout', account: '/account', admin: '/admin', help: '/help', privacy: '/privacy', terms: '/terms', refunds: '/refunds', cookies: '/cookies', properties: '/properties', wanted: '/request-property', listing: null, valuation: '/valuation-request' },
};

const dashboard: Dashboard = {
    favorites: { count: 2, latest: [{ id: 7, reference: 'P-00007', title: 'Fixture villa', url: '/properties/fixture-villa-7', image: null, price: 'SAR 1,000,000', location: 'Al Malqa, Riyadh', purpose: 'sale', purpose_label: 'For sale', type_label: 'Villa', status: 'available', status_label: 'Available', listed: true, bedrooms: 4, bathrooms: 3, area: '300 m²' }] },
    requests: { count: 3, open: 1, latest: [{ id: 12, reference: 'R-00012', kind: 'viewing', kind_label: 'طلب معاينة', status: 'in_progress', status_label: 'قيد المتابعة', summary: null, preferred_date: null, property: { title: 'Fixture villa', url: '/properties/fixture-villa-7' }, payment: null, created_at: '2026-12-20T10:00:00+00:00' }] },
};

const user: CurrentUser = { id: 1, name: 'سارة اختبار', email: 'sara@example.test', email_verified: true, locale: 'ar', preferred_locale: 'ar', capabilities: { access_admin: false } };

function mountHome(locale = 'en', data: Dashboard = dashboard) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const i18n = createAppI18n(locale, 'en', bootstrap.locales);
    const fetchImpl = async () => new Response(JSON.stringify({ data }), { status: 200 });
    const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => locale, fetchImpl: fetchImpl as unknown as typeof fetch });
    const session = useSessionStore();
    session.status = 'ready';
    session.user = user;

    return mount(HomePage, {
        global: {
            plugins: [pinia, i18n],
            provide: { [appContextKey as symbol]: { api, bootstrap, i18n } },
            stubs: { RouterLink: { props: ['to'], template: '<a data-test="router-link"><slot /></a>' } },
        },
    });
}

describe('HomePage (member area)', () => {
    it('shows the member their favourites and requests at a glance, in Arabic', async () => {
        const wrapper = mountHome('ar');
        await flushPromises();

        expect(wrapper.find('[data-test="signed-in"]').text()).toBe('أهلًا سارة');
        expect(wrapper.find('[data-test="favorites-count"]').text()).toBe('عقاران مفضلان');
        expect(wrapper.find('[data-test="requests-count"]').text()).toBe('3 طلبات، 1 مفتوح');
        expect(wrapper.findAll('[data-test="member-property"]')).toHaveLength(1);
        expect(wrapper.find('[data-test="member-request"]').text()).toContain('R-00012');
        expect(wrapper.find('[data-test="member-request"]').text()).toContain('قيد المتابعة');
    });

    it('offers only the request forms that are shown on the site, and says when nothing is kept yet', async () => {
        const wrapper = mountHome('en', { favorites: { count: 0, latest: [] }, requests: { count: 0, open: 0, latest: [] } });
        await flushPromises();

        expect(wrapper.find('[data-test="no-favorites"]').text()).toContain('You have not saved any property yet.');
        expect(wrapper.find('[data-test="no-requests"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="form-wanted"]').attributes('href')).toBe('/request-property');
        expect(wrapper.find('[data-test="form-listing"]').exists()).toBe(false);
    });
});
