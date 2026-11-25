import { describe, expect, it } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import AssistantPage from '@/pages/AssistantPage.vue';
import { appContextKey } from '@/context';
import { createAppI18n } from '@/i18n';
import { createApiClient } from '@/api/client';
import { useSessionStore, type CurrentUser } from '@/stores/session';
import type { AppBootstrap } from '@/bootstrap';

const bootstrap: AppBootstrap = {
    locale: 'en', fallbackLocale: 'en', direction: 'ltr', catalogVersion: 'test',
    locales: [{ code: 'en', nativeName: 'English', direction: 'ltr' }],
    apiBase: '/api/v1',
    urls: { home: '/', login: '/login', register: '/register', logout: '/logout', account: '/account', admin: '/admin', help: '/help', community: '/community', privacy: '/privacy', terms: '/terms', pricing: '/pricing' },
};

function mountAssistant() {
    const pinia = createPinia();
    setActivePinia(pinia);
    const i18n = createAppI18n('en', 'en', bootstrap.locales);
    const calls: Array<{ url: string; body: unknown }> = [];
    const fetchImpl = async (url: string, init?: RequestInit) => {
        calls.push({ url, body: init?.body ? JSON.parse(String(init.body)) : null });
        const data = url === '/api/v1/ai/help' ? { text: 'It asks whether you need a visa.', allowance: { used: 3, limit: 10, remaining: 7 } } : [];

        return new Response(JSON.stringify({ data }), { status: 200 });
    };
    const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl: fetchImpl as unknown as typeof fetch });
    const session = useSessionStore();
    session.status = 'ready';
    session.user = {
        id: 1, name: 'Fixture', email: 'f@example.test', email_verified: true, locale: 'en', preferred_locale: 'en', capabilities: { access_admin: false },
        features: { ai_basic: true, ai_writing: false, ai_review: false },
        allowances: { ai_basic: { used: 2, limit: 10 } },
    } as CurrentUser;

    const wrapper = mount(AssistantPage, { global: { plugins: [pinia, i18n], provide: { [appContextKey as symbol]: { api, bootstrap, i18n } } } });

    return { wrapper, calls, session };
}

describe('AssistantPage', () => {
    it('explains a form question and counts it against the month', async () => {
        const { wrapper, calls, session } = mountAssistant();
        await flushPromises();

        expect(wrapper.find('[data-test="assistant-allowance"]').text()).toContain('8 of 10 left this month');

        await wrapper.find('[data-test="assistant-help"] textarea').setValue('Do you require a visa?');
        await wrapper.find('[data-test="assistant-help"]').trigger('submit');
        await flushPromises();

        expect(calls.find((c) => c.url === '/api/v1/ai/help')?.body).toEqual({ mode: 'explain', question: 'Do you require a visa?', context: null });
        expect(wrapper.find('[data-test="assistant-answer"]').text()).toBe('It asks whether you need a visa.');
        expect(session.user?.allowances?.ai_basic).toEqual({ used: 3, limit: 10 });
    });

    it('shows which plans include the paid parts', async () => {
        const { wrapper } = mountAssistant();
        await wrapper.find('[data-test="assistant-tab-writing"]').trigger('click');

        expect(wrapper.find('[data-test="assistant-locked"]').text()).toContain('paid plans');
        expect(wrapper.find('[data-test="assistant-writing"]').exists()).toBe(false);
    });
});

describe('AssistantPage review', () => {
    it('applies the chosen fixes to the text in place', async () => {
        const pinia = createPinia();
        setActivePinia(pinia);
        const i18n = createAppI18n('en', 'en', bootstrap.locales);
        const fetchImpl = async (url: string) => {
            const data = url === '/api/v1/ai/review'
                ? {
                    summary: 'Clear.', strengths: [], improve: [],
                    fixes: [{ quote: 'very very', suggestion: 'Remove the repetition.', replacement: 'very' }, { quote: 'honest', suggestion: 'Show it.', replacement: '' }],
                    allowance: { used: 1, limit: 10, remaining: 9 },
                }
                : [];

            return new Response(JSON.stringify({ data }), { status: 200 });
        };
        const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl: fetchImpl as unknown as typeof fetch });
        const session = useSessionStore();
        session.status = 'ready';
        session.user = {
            id: 1, name: 'Fixture', email: 'f@example.test', email_verified: true, locale: 'en', preferred_locale: 'en', capabilities: { access_admin: false },
            features: { ai_basic: true, ai_writing: true, ai_review: true },
            allowances: { ai_review: { used: 0, limit: 10 } },
        } as CurrentUser;
        const wrapper = mount(AssistantPage, { global: { plugins: [pinia, i18n], provide: { [appContextKey as symbol]: { api, bootstrap, i18n } } } });
        await flushPromises();

        await wrapper.find('[data-test="assistant-tab-review"]').trigger('click');
        const text = 'My email is very very clear and honest, and it says what the reader needs to do next.';
        await wrapper.find('[data-test="assistant-review"] textarea').setValue(text);
        await wrapper.find('[data-test="assistant-review"]').trigger('submit');
        await flushPromises();

        // Only the fix with new wording can be applied, and it starts chosen.
        expect(wrapper.findAll('[data-test="assistant-fix"]')).toHaveLength(1);
        await wrapper.find('[data-test="assistant-apply"]').trigger('click');
        await flushPromises();

        expect((wrapper.find('[data-test="assistant-review"] textarea').element as HTMLTextAreaElement).value).toBe(text.replace('very very', 'very'));
        expect(wrapper.find('[data-test="assistant-applied"]').text()).toContain('1 change applied');
    });
});

describe('AssistantPage Ask the assistant', () => {
    function mountAsk(answer: Record<string, unknown>, features: Record<string, boolean> = { chat_assistant: true }) {
        const pinia = createPinia();
        setActivePinia(pinia);
        const i18n = createAppI18n('en', 'en', bootstrap.locales);
        const calls: Array<{ url: string; body: unknown }> = [];
        const fetchImpl = async (url: string, init?: RequestInit) => {
            calls.push({ url, body: init?.body ? JSON.parse(String(init.body)) : null });
            if (url.endsWith('/feedback')) return new Response(null, { status: 204 });

            return new Response(JSON.stringify({ data: url === '/api/v1/ai/ask' ? answer : [] }), { status: 200 });
        };
        const api = createApiClient({ baseUrl: '/api/v1', getLocale: () => 'en', fetchImpl: fetchImpl as unknown as typeof fetch });
        const session = useSessionStore();
        session.status = 'ready';
        session.user = {
            id: 1, name: 'Fixture', email: 'f@example.test', email_verified: true, locale: 'en', preferred_locale: 'en', capabilities: { access_admin: false },
            features: { ai_basic: false, ai_writing: false, ai_review: false, ...features },
            allowances: { chat_assistant: { used: 1, limit: 3 } },
        } as CurrentUser;
        const wrapper = mount(AssistantPage, { global: { plugins: [pinia, i18n], provide: { [appContextKey as symbol]: { api, bootstrap, i18n } } } });

        return { wrapper, calls, session };
    }

    it('answers from the knowledge base with its sources, counts personal answers and takes a rating', async () => {
        const { wrapper, calls, session } = mountAsk({ kind: 'personal', text: 'Finish **setup** first.', sources: [{ title: 'Fixture page', url: '/help' }], question_id: 42, allowance: { used: 2, limit: 3, remaining: 1 } });
        await flushPromises();
        await wrapper.find('[data-test="assistant-tab-ask"]').trigger('click');

        expect(wrapper.find('[data-test="assistant-allowance"]').text()).toContain('2 of 3 left today');

        await wrapper.find('#assistant-ask-question').setValue('Which application first?');
        await wrapper.find('[data-test="assistant-ask"] form').trigger('submit');
        await flushPromises();

        expect(calls.find((c) => c.url === '/api/v1/ai/ask')?.body).toEqual({ question: 'Which application first?' });
        const answer = wrapper.find('[data-test="assistant-ask-answer"]');
        expect(answer.text()).toContain('Finish setup first.');
        expect(answer.find('a[href="/help"]').text()).toBe('Fixture page');
        expect(session.user?.allowances?.chat_assistant).toEqual({ used: 2, limit: 3 });

        await wrapper.find('[data-test="assistant-ask-down"]').trigger('click');
        await flushPromises();
        expect(calls.find((c) => c.url === '/api/v1/ai/ask/42/feedback')?.body).toEqual({ rating: 'down' });
        expect(answer.text()).toContain('Our team will review');
    });

    it('is open without a paid plan and words limits itself with a link to the plans', async () => {
        const { wrapper } = mountAsk({ kind: 'not_in_plan', text: null, sources: [], question_id: null, allowance: null }, { chat_assistant: false });
        await wrapper.find('[data-test="assistant-tab-ask"]').trigger('click');

        expect(wrapper.find('[data-test="assistant-locked"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="assistant-allowance"]').text()).toContain('in paid plans');

        await wrapper.find('[data-test="assistant-ask-example"]').trigger('click');
        await flushPromises();

        const answer = wrapper.find('[data-test="assistant-ask-answer"]');
        expect(answer.text()).toContain('not in your plan');
        expect(answer.find('a[href="/pricing"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="assistant-ask-down"]').exists()).toBe(false);
    });
});
