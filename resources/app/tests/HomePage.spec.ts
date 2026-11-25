import { afterEach, describe, expect, it } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import HomePage from '@/pages/HomePage.vue';
import { appContextKey } from '@/context';
import { createAppI18n } from '@/i18n';
import { createApiClient } from '@/api/client';
import { useSessionStore, type CurrentUser } from '@/stores/session';
import type { AppBootstrap } from '@/bootstrap';
import type { Dashboard } from '@/api/dashboard';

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
    urls: { home: '/', login: '/login', register: '/register', logout: '/logout', account: '/account', admin: '/admin', help: '/help', community: '/community', privacy: '/privacy', terms: '/terms', pricing: '/pricing' },
};

const dashboard: Dashboard = {
    onboarding: { completed: true, current_step: 'plan', suggested_plan: null },
    getting_started: [
        { key: 'verify_email', done: true },
        { key: 'onboarding', done: true },
        { key: 'first_task', done: false },
        { key: 'two_factor', done: false },
    ],
    tasks: { open: 3, done: 1 },
};

const user: CurrentUser = { id: 1, name: 'سارة اختبار', email: 'sara@example.test', email_verified: true, locale: 'ar', preferred_locale: 'ar', capabilities: { access_admin: false } };

function mountHome(locale = 'en', signedIn = false, member: Partial<CurrentUser> = {}) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const i18n = createAppI18n(locale, 'en', bootstrap.locales);
    const fetchImpl = async () => new Response(JSON.stringify({ data: dashboard }), { status: 200 });
    const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => locale, fetchImpl: fetchImpl as unknown as typeof fetch });
    const session = useSessionStore();
    session.status = 'ready';
    session.user = signedIn ? { ...user, ...member } : null;

    return mount(HomePage, {
        global: {
            plugins: [pinia, i18n],
            provide: { [appContextKey as symbol]: { api, bootstrap, i18n } },
            stubs: { RouterLink: { props: ['to'], template: '<a data-test="router-link"><slot /></a>' } },
        },
    });
}

afterEach(() => window.sessionStorage.clear());

describe('HomePage (member dashboard)', () => {
    it('invites visitors to get started', () => {
        const wrapper = mountHome();

        expect(wrapper.find('[data-test="guest"]').text()).toBe('Answer a few questions to get started, then create an account to save your progress.');
        expect(wrapper.find('[data-test="start"]').text()).toBe('Get started');
    });

    it('offers to continue when a visitor has answers in progress', () => {
        window.sessionStorage.setItem('saas.onboarding.guest.v1', JSON.stringify({ answers: { goal: 'organize' }, step: 'role' }));

        expect(mountHome().find('[data-test="start"]').text()).toBe('Continue where you left off');
    });

    it('shows a signed-in member their getting-started steps, tasks and usage in Arabic', async () => {
        const wrapper = mountHome('ar', true, { allowances: { ai_basic: { used: 2, limit: 5 } } });
        await flushPromises();

        expect(wrapper.find('[data-test="signed-in"]').text()).toBe('مسجل الدخول باسم سارة اختبار');
        expect(wrapper.find('[data-test="getting-started"]').text()).toContain('أُنجز 2 من 4');
        expect(wrapper.find('[data-test="getting-started-first_task"]').text()).toContain('أضف أول مهمة');
        expect(wrapper.find('[data-test="usage"]').text()).toContain('2 من 5');
        expect(wrapper.text()).toContain('3 مهام مفتوحة');
    });

    it('tells a member on the free plan until when their free month runs, or that it ended', async () => {
        const running = mountHome('en', true, { locale: 'en', trial: { ends_on: '2099-01-15', ended: false } });
        await flushPromises();
        expect(running.find('[data-test="trial-active"]').text()).toContain('2099-01-15');

        const ended = mountHome('en', true, { locale: 'en', trial: { ends_on: '2020-01-15', ended: true } });
        await flushPromises();
        expect(ended.find('[data-test="trial-ended"]').exists()).toBe(true);
        expect(ended.find('[data-test="trial-ended"] a').attributes('href')).toBe('/pricing');
    });
});
