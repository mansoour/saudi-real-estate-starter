import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory } from 'vue-router';
import OnboardingPage from '@/pages/OnboardingPage.vue';
import { appContextKey } from '@/context';
import { createAppI18n } from '@/i18n';
import { createApiClient } from '@/api/client';
import { createAppRouter } from '@/router';
import { useSessionStore } from '@/stores/session';
import type { AppBootstrap } from '@/bootstrap';

const suggested = { code: 'pro', name: 'Pro', price: '19 SAR / month', is_free: false };
const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

/** The saved state a signed-in member's answers produce (fixture). */
function state(answers: Record<string, unknown>, revision: number, current: string) {
    return { data: { answers, revision, current_step: current, completed: false, steps: ['welcome', 'goal', 'role', 'team', 'preferences', 'plan'] }, meta: { notices: [] } };
}

async function mountOnboarding(opts: { signedIn: boolean }) {
    const calls: Array<{ url: string; body: unknown; method: string }> = [];
    let revision = 1;
    let saved: Record<string, unknown> = {};
    const fetchImpl = vi.fn(async (url: string, init: RequestInit = {}) => {
        const body = init.body ? JSON.parse(String(init.body)) : null;
        calls.push({ url, method: init.method ?? 'GET', body });
        if (url === '/api/v1/onboarding/preview') return json({ data: { answers: body.answers, notices: [], suggested_plan: suggested } });
        if (url === '/api/v1/onboarding') return json(state(saved, revision, 'welcome'));
        if (url.startsWith('/api/v1/onboarding/steps/')) {
            const { revision: _ignored, ...answers } = body;
            saved = { ...saved, ...answers };
            revision += 1;

            return json(state(saved, revision, 'role'));
        }

        return json({ data: [] });
    });
    vi.stubGlobal('fetch', fetchImpl);

    const pinia = createPinia();
    setActivePinia(pinia);
    const session = useSessionStore();
    session.status = 'ready';
    session.user = opts.signedIn ? { id: 1, name: 'Test Member', email: 't@example.test', email_verified: true, locale: 'en', preferred_locale: null, capabilities: { access_admin: false } } : null;
    session.load = vi.fn(async () => undefined) as unknown as typeof session.load;

    const i18n = createAppI18n('en', 'en', [{ code: 'en', nativeName: 'English', direction: 'ltr' }]);
    const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl: fetchImpl as unknown as typeof fetch });
    const router = createAppRouter(createMemoryHistory('/app'));
    await router.push('/start');
    await router.isReady();

    const bootstrap = { urls: { register: '/register', login: '/login', terms: '/terms', privacy: '/privacy', pricing: '/pricing' }, locales: [] } as unknown as AppBootstrap;
    const wrapper = mount(OnboardingPage, {
        global: { plugins: [pinia, i18n, router], provide: { [appContextKey as symbol]: { api, bootstrap, i18n } } },
    });
    await flushPromises();

    return { wrapper, calls, router, session };
}

type Wrapper = Awaited<ReturnType<typeof mountOnboarding>>['wrapper'];

async function next(wrapper: Wrapper) {
    await wrapper.find('form').trigger('submit');
    await flushPromises();
}

async function choose(wrapper: Wrapper, value: string) {
    await wrapper.find(`[data-test="choice-${value}"] input`).setValue(true);
    await next(wrapper);
}

afterEach(() => {
    window.sessionStorage.clear();
    vi.unstubAllGlobals();
});

describe('OnboardingPage', () => {
    it('walks a visitor through the questions and suggests a plan without saving anything', async () => {
        const { wrapper, calls } = await mountOnboarding({ signedIn: false });

        expect(wrapper.text()).toContain('Welcome to');
        await next(wrapper);
        expect(wrapper.text()).toContain('What do you want to do with');
        await choose(wrapper, 'collaborate');
        await choose(wrapper, 'manager');
        await choose(wrapper, 'small');
        await next(wrapper); // preferences are optional

        expect(wrapper.find('[data-test="suggested-plan"]').text()).toContain('Pro');
        const preview = calls.filter((c) => c.url === '/api/v1/onboarding/preview').at(-1);
        expect(preview?.body).toMatchObject({ answers: { goal: 'collaborate', role: 'manager', team_size: 'small' } });
        expect(calls.some((c) => c.url.startsWith('/api/v1/onboarding/steps/'))).toBe(false);
        // The answers stay on this device until an account takes them.
        expect(window.sessionStorage.getItem('saas.onboarding.guest.v1')).toContain('collaborate');
    });

    it('autosaves each step for a signed-in member', async () => {
        const { wrapper, calls } = await mountOnboarding({ signedIn: true });

        await next(wrapper);
        await choose(wrapper, 'organize');

        const save = calls.find((c) => c.url === '/api/v1/onboarding/steps/goal');
        expect(save?.method).toBe('PUT');
        expect(save?.body).toMatchObject({ goal: 'organize', revision: 1 });
    });

    it('changes one answer from the summary and comes back to it', async () => {
        const { wrapper } = await mountOnboarding({ signedIn: false });

        await next(wrapper);
        await choose(wrapper, 'organize');
        await choose(wrapper, 'founder');
        await choose(wrapper, 'solo');
        await next(wrapper);
        expect(wrapper.find('[data-test="result-basis"]').text()).toContain('Organize my work');

        await wrapper.find('[data-test="change-goal"]').trigger('click');
        await flushPromises();
        await choose(wrapper, 'learn');

        expect(wrapper.find('[data-test="result-basis"]').text()).toContain('Learn and explore');
    });
});
