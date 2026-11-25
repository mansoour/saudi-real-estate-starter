<script setup lang="ts">
import { Copy, ExternalLink, Languages, Lock, MessageCircleQuestionMark, PenLine, SearchCheck, Send, Sparkles, ThumbsDown, ThumbsUp, Wand2 } from 'lucide-vue-next';
import AppPageHeading from '@/components/AppPageHeading.vue';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { aiApi, TEXT_KINDS, type Allowance, type AskAnswer, type Review, type TextKind } from '@/api/ai';
import { ApiError } from '@/api/client';
import AiText from '@/components/AiText.vue';
import { useLocalized } from '@/composables/useLocalized';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/**
 * The AI assistant: help (explain a question or text, translate), writing, review, and asking
 * the assistant, which answers from the site's knowledge base (ADR-016). Answers are guidance;
 * each part uses its plan feature's allowance, counted only when an answer comes back.
 */
type Tab = 'help' | 'writing' | 'review' | 'ask';

const { api, bootstrap } = useAppContext();
const ai = aiApi(api);
const session = useSessionStore();
const { t } = useI18n();
const { language } = useLocalized();

const FEATURES: Record<Tab, string> = { help: 'ai_basic', writing: 'ai_writing', review: 'ai_review', ask: 'chat_assistant' };
const tabs = Object.keys(FEATURES) as Tab[];
const tab = ref<Tab>('help');

/** Each part's icon and colour on its tab card. */
const tabLooks: Record<Tab, { icon: unknown; tone: string }> = {
    help: { icon: Languages, tone: 'from-brand-700 to-brand-500' },
    writing: { icon: PenLine, tone: 'from-brand-600 to-accent' },
    review: { icon: SearchCheck, tone: 'from-brand-800 to-brand-500' },
    ask: { icon: MessageCircleQuestionMark, tone: 'from-brand-600 to-accent' },
};

/** Share of the monthly allowance already used, for the bar. */
const usedShare = (which: Tab) => {
    const entry = allowance(which);

    return entry && entry.limit ? Math.min(100, Math.round((entry.used / entry.limit) * 100)) : 0;
};

const busy = ref(false);
const error = ref<string | null>(null);
/** The plan's limit was reached: when it starts again, and a way to get more. */
const limit = ref<{ resets_on?: string; trial_ended?: boolean } | null>(null);

/** Asking is open to every member: only its personal answers are a plan feature. */
const allowed = (which: Tab) => which === 'ask' || session.hasFeature(FEATURES[which]);
const allowance = (which: Tab): Allowance | null => {
    const entry = session.hasFeature(FEATURES[which]) ? session.user?.allowances?.[FEATURES[which]] : undefined;

    return entry ? { used: entry.used, limit: entry.limit, remaining: entry.limit === null ? null : Math.max(0, entry.limit - entry.used) } : null;
};

/** Keeps the shown allowance in step after each answer. */
function counted(which: Tab, next: Allowance) {
    if (session.user) {
        session.user.allowances = { ...(session.user.allowances ?? {}), [FEATURES[which]]: { used: next.used, limit: next.limit } };
    }
}

/** How far along the current answer is: it eases towards 90% while waiting, then fills. */
const progress = ref<number | null>(null);
let ticker: ReturnType<typeof setInterval> | undefined;

function startProgress() {
    clearInterval(ticker);
    progress.value = 4;
    ticker = setInterval(() => {
        progress.value = (progress.value ?? 0) + (90 - (progress.value ?? 0)) * 0.06;
    }, 250);
}

function endProgress() {
    clearInterval(ticker);
    progress.value = 100;
    setTimeout(() => {
        if (!busy.value) progress.value = null;
    }, 500);
}

onBeforeUnmount(() => clearInterval(ticker));

/** AI text without Markdown asterisks: list markers become dashes and the rest go. */
const plain = (text: string) => text.replace(/^(\s*)\*\s+/gm, '$1- ').replace(/\*/g, '');

async function run<T extends { allowance: Allowance }>(which: Tab, call: () => Promise<T>): Promise<T | null> {
    busy.value = true;
    error.value = null;
    limit.value = null;
    startProgress();

    try {
        const result = await call();
        counted(which, result.allowance);

        return result;
    } catch (e) {
        if (e instanceof ApiError && e.code === 'plan_limit_reached') {
            limit.value = { resets_on: typeof e.params.resets_on === 'string' ? e.params.resets_on : undefined, trial_ended: e.params.trial_ended === true };
            error.value = limit.value.trial_ended ? t('app.limit.trial_ended') : t('app.limit.reached', { limit: e.params.limit ?? 0 });

            return null;
        }
        error.value = e instanceof ApiError ? (Object.values(e.fields)[0]?.[0]?.message ?? t(`errors.${e.code}`, e.params ?? {})) : t('errors.server_error');

        return null;
    } finally {
        busy.value = false;
        endProgress();
    }
}

// Help
const help = reactive({ mode: 'explain' as 'explain' | 'translate', question: '', context: '', text: '', to: 'en' as 'en' | 'ar' });
const helpText = ref<string | null>(null);

async function askHelp() {
    helpText.value = null;
    const result = await run('help', () => (help.mode === 'explain' ? ai.explain(help.question, help.context || null) : ai.translate(help.text, help.to)));
    helpText.value = result?.text ?? null;
}

// Writing: a first draft from the member's facts, or their draft improved.
const writing = reactive({ kind: 'email' as TextKind, language: 'en' as 'en' | 'ar', facts: '', draft: '' });
const written = ref<string | null>(null);

async function write() {
    written.value = null;
    const result = await run('writing', () => ai.write({ kind: writing.kind, language: writing.language, facts: writing.facts, draft: writing.draft.trim() || null }));
    written.value = result ? plain(result.text) : null;
}

// Review: feedback on a text, with fixes the member can apply to it.
const reviewForm = reactive({ kind: 'email' as TextKind, text: '' });
const feedback = ref<Review | null>(null);
type Fix = Review['fixes'][number];
/** A fix that rewords a phrase still found in the text. */
const applicable = (fix: Fix) => fix.replacement.trim() !== '' && reviewForm.text.includes(fix.quote);
const chosenFixes = ref<number[]>([]);
const applied = ref<number | null>(null);

async function review() {
    applied.value = null;
    feedback.value = await run('review', () => ai.review({ kind: reviewForm.kind, text: reviewForm.text }));
    chosenFixes.value = (feedback.value?.fixes ?? []).map((fix, index) => (applicable(fix) ? index : -1)).filter((index) => index >= 0);
}

function applyFixes() {
    const fixes = (feedback.value?.fixes ?? []).filter((fix, index) => chosenFixes.value.includes(index) && applicable(fix));
    let text = reviewForm.text;
    fixes.forEach((fix) => {
        text = text.replace(fix.quote, fix.replacement);
    });
    reviewForm.text = plain(text);
    chosenFixes.value = [];
    applied.value = fixes.length;
}

// Ask: a conversation answered from the knowledge base.
interface AskTurn { question: string; answer: AskAnswer | null; rated: 'up' | 'down' | null }
const conversation = ref<AskTurn[]>([]);
const askInput = ref('');
const askExamples = computed(() => [1, 2, 3].map((n) => t(`app.assistant.ask_assistant.examples.${n}`)));
/** Where to go next after a reply the app words itself, when that page exists. */
function askLink(kind: string): { url: string; label: string } | null {
    const links: Record<string, { url: string | null | undefined; label: string }> = {
        not_in_plan: { url: bootstrap.urls.pricing, label: 'app.limit.see_plans' },
        limit_daily: { url: bootstrap.urls.usage ? bootstrap.urls.usage + '#packs' : bootstrap.urls.pricing, label: 'app.limit.more' },
        human: { url: bootstrap.urls.help, label: 'app.assistant.ask_assistant.contact' },
    };
    const link = links[kind];

    return link?.url ? { url: link.url, label: link.label } : null;
}
const personalLeft = computed(() => {
    const entry = allowance('ask');
    if (!entry) return t('app.assistant.ask_assistant.personal_none');

    return entry.limit === null ? t('app.assistant.ask_assistant.personal_unlimited') : t('app.assistant.ask_assistant.personal_left', { remaining: entry.remaining, limit: entry.limit });
});

async function askAssistant(text?: string) {
    const question = (text ?? askInput.value).trim();
    if (!question || busy.value) return;

    askInput.value = '';
    conversation.value.push({ question, answer: null, rated: null });
    const turn = conversation.value[conversation.value.length - 1]!;
    busy.value = true;
    error.value = null;
    startProgress();

    try {
        turn.answer = await ai.ask(question);
        if (turn.answer.allowance) counted('ask', turn.answer.allowance);
    } catch {
        turn.answer = { kind: 'unavailable', text: null, sources: [], question_id: null, allowance: null };
    } finally {
        busy.value = false;
        endProgress();
    }
}

async function rate(turn: AskTurn, rating: 'up' | 'down') {
    if (!turn.answer?.question_id || turn.rated) return;

    turn.rated = rating;
    await ai.rateAnswer(turn.answer.question_id, rating).catch(() => undefined);
}

const copy = (text: string) => navigator.clipboard?.writeText(text);

const control = 'mt-1 block w-full rounded-xl border-gray-200 shadow-sm focus:border-brand-500 focus:ring-brand-500';
/** Centred under each form. */
const button = 'mx-auto flex w-fit items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-on-primary shadow-sm hover:bg-brand-700 disabled:opacity-50';
</script>

<template>
    <section class="app-workspace space-y-6">
        <AppPageHeading :title="t('app.assistant.title')" :intro="t('app.assistant.intro')" illustration="assistant" />

        <!-- The four parts as cards: icon, name, what it does, and how much is left this month. -->
        <div role="tablist" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            <button
                v-for="name in tabs"
                :key="name"
                type="button"
                role="tab"
                :aria-selected="tab === name"
                :class="['group relative flex flex-col items-start gap-2 overflow-hidden rounded-2xl border p-4 text-start transition', tab === name ? 'border-transparent bg-white shadow-md ring-2 ring-brand-500' : 'border-gray-200 bg-white hover:-translate-y-0.5 hover:shadow-sm']"
                :data-test="`assistant-tab-${name}`"
                @click="tab = name; error = null"
            >
                <span :class="['flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-sm', tabLooks[name].tone]"><component :is="tabLooks[name].icon" class="h-5 w-5" aria-hidden="true" /></span>
                <span class="flex items-center gap-1.5 text-sm font-semibold text-gray-900"><Lock v-if="!allowed(name)" class="h-3.5 w-3.5 text-gray-400" aria-hidden="true" />{{ t(`app.assistant.tabs.${name}`) }}</span>
                <span class="hidden text-xs leading-relaxed text-gray-500 sm:block">{{ t(`app.assistant.tab_hints.${name}`) }}</span>
                <!-- What is left of this month's allowance: it fills from the start side (right in Arabic). -->
                <span v-if="allowed(name) && allowance(name)?.limit" class="mt-auto block w-full space-y-1" data-test="assistant-tab-usage">
                    <span class="block h-1.5 w-full overflow-hidden rounded-full bg-gray-100" role="meter" aria-valuemin="0" :aria-valuemax="allowance(name)!.limit!" :aria-valuenow="allowance(name)!.remaining!" :aria-label="t('app.assistant.tab_left', { percent: 100 - usedShare(name), remaining: allowance(name)!.remaining, limit: allowance(name)!.limit })">
                        <span :class="['block h-full rounded-full bg-gradient-to-r rtl:bg-gradient-to-l', tabLooks[name].tone]" :style="{ width: `${100 - usedShare(name)}%` }" />
                    </span>
                    <span class="block text-[11px] font-medium tabular-nums text-gray-500">{{ t('app.assistant.tab_left', { percent: 100 - usedShare(name), remaining: allowance(name)!.remaining, limit: allowance(name)!.limit }) }}</span>
                </span>
            </button>
        </div>

        <!-- Not in the member's plan: say which plans include it. -->
        <div v-if="!allowed(tab)" class="flex flex-wrap items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900" data-test="assistant-locked">
            <Lock class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
            <div class="space-y-2">
                <p class="font-medium">{{ t('app.assistant.locked') }}</p>
                <a v-if="bootstrap.urls.pricing" :href="bootstrap.urls.pricing" class="font-medium underline">{{ t('app.limit.see_plans') }}</a>
            </div>
        </div>

        <template v-else>
            <p class="flex items-center gap-1.5 text-xs text-gray-500" data-test="assistant-allowance">
                <Sparkles class="h-3.5 w-3.5 text-brand-600" aria-hidden="true" />
                <template v-if="tab === 'ask'">{{ t('app.assistant.ask_assistant.free') }} {{ personalLeft }}</template>
                <template v-else-if="allowance(tab)?.limit === null">{{ t('app.assistant.unlimited') }}</template>
                <template v-else-if="allowance(tab)">{{ t('app.assistant.remaining', { remaining: allowance(tab)!.remaining, limit: allowance(tab)!.limit }) }}</template>
            </p>
            <div v-if="error" role="alert" class="space-y-1 rounded-md bg-red-50 p-3 text-sm text-red-800" data-test="assistant-error">
                <p>{{ error }}</p>
                <p v-if="limit?.resets_on">{{ t('app.limit.resets', { date: limit.resets_on }) }}</p>
                <a v-if="limit?.trial_ended && bootstrap.urls.pricing" :href="bootstrap.urls.pricing" class="font-medium underline" data-test="assistant-trial-plans">{{ t('app.limit.see_plans') }}</a>
                <a v-else-if="limit && bootstrap.urls.usage" :href="bootstrap.urls.usage + '#packs'" class="font-medium underline" data-test="assistant-limit-more">{{ t('app.limit.more') }}</a>
            </div>
            <div v-if="progress !== null" class="space-y-1.5 rounded-2xl border border-gray-200 bg-surface p-4 shadow-sm" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(progress)" :aria-label="t('app.assistant.progress')" data-test="assistant-progress">
                <div class="flex items-center justify-between gap-3 text-xs font-medium text-gray-600">
                    <span class="flex items-center gap-1.5"><Sparkles class="h-3.5 w-3.5 animate-pulse text-brand-600" aria-hidden="true" />{{ t('app.assistant.progress') }}</span>
                    <span>{{ t('app.assistant.progress_percent', { percent: Math.round(progress) }) }}</span>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-gradient-to-r from-brand-600 to-accent transition-[width] duration-300 ease-out" :style="{ width: `${progress}%` }" />
                </div>
            </div>

            <!-- Ask the assistant -->
            <section v-if="tab === 'ask'" class="min-w-0 space-y-4 rounded-3xl border border-t-4 border-gray-200 border-t-brand-500 bg-cream p-4 shadow-sm sm:p-6" data-test="assistant-ask">
                <p class="text-sm text-gray-600">{{ t('app.assistant.ask_assistant.intro') }}</p>
                <div v-if="!conversation.length" class="flex flex-wrap gap-2">
                    <button v-for="example in askExamples" :key="example" type="button" class="rounded-full bg-white px-3 py-1.5 text-start text-xs text-gray-700 ring-1 ring-gray-200 hover:ring-brand-500" data-test="assistant-ask-example" @click="askAssistant(example)">{{ example }}</button>
                </div>
                <ol v-else class="space-y-4" aria-live="polite">
                    <li v-for="(turn, index) in conversation" :key="index" class="space-y-2">
                        <p class="ms-auto w-fit max-w-[85%] whitespace-pre-line break-words rounded-2xl rounded-ee-sm bg-brand-600 px-4 py-2 text-sm text-on-primary" dir="auto">{{ turn.question }}</p>
                        <div v-if="turn.answer" class="max-w-[92%] space-y-3 rounded-2xl rounded-es-sm bg-white p-4 shadow-sm ring-1 ring-gray-200" data-test="assistant-ask-answer">
                            <AiText v-if="turn.answer.text" :text="turn.answer.text" />
                            <p v-else class="text-sm text-gray-800">
                                {{ t(`app.assistant.ask_assistant.replies.${turn.answer.kind}`) }}
                                <a v-if="askLink(turn.answer.kind)" :href="askLink(turn.answer.kind)!.url" class="font-medium text-brand-700 underline">{{ t(askLink(turn.answer.kind)!.label) }}</a>
                            </p>
                            <ul v-if="turn.answer.sources.length" class="space-y-1 border-t border-gray-100 pt-2 text-xs">
                                <li v-for="source in turn.answer.sources" :key="source.url">
                                    <a :href="source.url" class="inline-flex items-center gap-1 text-brand-700 hover:underline" dir="auto"><ExternalLink class="h-3 w-3" aria-hidden="true" />{{ source.title }}</a>
                                </li>
                            </ul>
                            <div v-if="turn.answer.question_id" class="flex items-center gap-2 text-xs text-gray-500">
                                <template v-if="turn.rated">{{ t(`app.assistant.ask_assistant.rated_${turn.rated}`) }}</template>
                                <template v-else>
                                    {{ t('app.assistant.ask_assistant.helpful') }}
                                    <button type="button" class="rounded-full p-1.5 hover:bg-gray-100" :aria-label="t('app.assistant.ask_assistant.up')" data-test="assistant-ask-up" @click="rate(turn, 'up')"><ThumbsUp class="h-4 w-4" aria-hidden="true" /></button>
                                    <button type="button" class="rounded-full p-1.5 hover:bg-gray-100" :aria-label="t('app.assistant.ask_assistant.down')" data-test="assistant-ask-down" @click="rate(turn, 'down')"><ThumbsDown class="h-4 w-4" aria-hidden="true" /></button>
                                </template>
                            </div>
                        </div>
                    </li>
                </ol>
                <form class="flex items-end gap-2" @submit.prevent="askAssistant()">
                    <label for="assistant-ask-question" class="sr-only">{{ t('app.assistant.ask_assistant.placeholder') }}</label>
                    <textarea id="assistant-ask-question" v-model="askInput" rows="2" maxlength="1000" dir="auto" :placeholder="t('app.assistant.ask_assistant.placeholder')" :class="control" @keydown.enter.exact.prevent="askAssistant()" />
                    <button type="submit" :disabled="busy || !askInput.trim()" class="mb-0.5 flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-on-primary shadow-sm hover:bg-brand-700 disabled:opacity-50" :aria-label="t('app.assistant.ask_assistant.send')" data-test="assistant-ask-send"><Send class="h-4 w-4 rtl:-scale-x-100" aria-hidden="true" /></button>
                </form>
            </section>

            <!-- Help -->
            <form v-else-if="tab === 'help'" class="space-y-4 rounded-3xl min-w-0 border border-t-4 border-gray-200 border-t-brand-600 bg-cream p-4 shadow-sm sm:p-6" data-test="assistant-help" @submit.prevent="askHelp">
                <fieldset class="flex flex-wrap gap-4 text-sm">
                    <legend class="sr-only">{{ t('app.assistant.tabs.help') }}</legend>
                    <label v-for="mode in ['explain', 'translate'] as const" :key="mode" class="flex items-center gap-2">
                        <input v-model="help.mode" type="radio" :value="mode" class="text-brand-600" />{{ t(`app.assistant.help.modes.${mode}`) }}
                    </label>
                </fieldset>

                <template v-if="help.mode === 'explain'">
                    <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.help.question') }}
                        <textarea v-model.trim="help.question" rows="3" required maxlength="1000" dir="auto" :class="control" />
                    </label>
                    <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.help.context') }}
                        <input v-model.trim="help.context" type="text" maxlength="300" dir="auto" :placeholder="t('app.assistant.help.context_hint')" :class="control" />
                    </label>
                </template>
                <template v-else-if="help.mode === 'translate'">
                    <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.help.text') }}
                        <textarea v-model.trim="help.text" rows="3" required maxlength="500" dir="auto" :class="control" />
                    </label>
                    <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.help.to') }}
                        <select v-model="help.to" :class="control"><option v-for="code in ['en', 'ar'] as const" :key="code" :value="code">{{ language(code) }}</option></select>
                    </label>
                </template>

                <button type="submit" :disabled="busy" :class="button"><Sparkles class="h-4 w-4" aria-hidden="true" />{{ busy ? t('app.assistant.thinking') : t('app.assistant.ask') }}</button>

                <div v-if="helpText" class="rounded-md bg-gray-50 p-4 text-gray-800" data-test="assistant-answer"><AiText :text="helpText" /></div>
            </form>

            <!-- Writing -->
            <form v-else-if="tab === 'writing'" class="min-w-0 space-y-4 rounded-3xl border border-t-4 border-gray-200 border-t-accent bg-cream p-4 shadow-sm sm:p-6" data-test="assistant-writing" @submit.prevent="write">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.kind') }}
                        <select v-model="writing.kind" :class="control"><option v-for="kind in TEXT_KINDS" :key="kind" :value="kind">{{ t(`app.assistant.kinds.${kind}`) }}</option></select>
                    </label>
                    <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.language') }}
                        <select v-model="writing.language" :class="control"><option v-for="code in ['en', 'ar'] as const" :key="code" :value="code">{{ language(code) }}</option></select>
                    </label>
                </div>
                <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.writing.facts') }}
                    <textarea v-model.trim="writing.facts" rows="5" required maxlength="4000" dir="auto" :placeholder="t('app.assistant.writing.facts_hint')" :class="control" />
                </label>
                <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.writing.draft') }}
                    <textarea v-model="writing.draft" rows="5" maxlength="10000" dir="auto" :placeholder="t('app.assistant.writing.draft_hint')" :class="control" />
                </label>
                <p class="text-xs text-gray-500">{{ t('app.assistant.writing.honesty') }}</p>
                <button type="submit" :disabled="busy" :class="button"><Sparkles class="h-4 w-4" aria-hidden="true" />{{ busy ? t('app.assistant.thinking') : t('app.assistant.writing.submit') }}</button>

                <div v-if="written" class="space-y-2" data-test="assistant-written">
                    <textarea :value="written" rows="14" readonly :dir="writing.language === 'ar' ? 'rtl' : 'ltr'" :class="control" />
                    <button type="button" class="inline-flex items-center gap-1 text-sm text-brand-700 underline" @click="copy(written)"><Copy class="h-3.5 w-3.5" aria-hidden="true" />{{ t('app.assistant.copy') }}</button>
                </div>
            </form>

            <!-- Review -->
            <form v-else class="min-w-0 space-y-4 rounded-3xl border border-t-4 border-gray-200 border-t-amber-500 bg-cream p-4 shadow-sm sm:p-6" data-test="assistant-review" @submit.prevent="review">
                <label class="block text-sm font-medium text-gray-700 sm:w-1/2">{{ t('app.assistant.kind') }}
                    <select v-model="reviewForm.kind" :class="control"><option v-for="kind in TEXT_KINDS" :key="kind" :value="kind">{{ t(`app.assistant.kinds.${kind}`) }}</option></select>
                </label>
                <label class="block text-sm font-medium text-gray-700">{{ t('app.assistant.review.paste') }}
                    <textarea v-model="reviewForm.text" rows="10" required minlength="50" maxlength="10000" dir="auto" :class="control" />
                </label>
                <button type="submit" :disabled="busy" :class="button"><Sparkles class="h-4 w-4" aria-hidden="true" />{{ busy ? t('app.assistant.thinking') : t('app.assistant.review.submit') }}</button>

                <div v-if="feedback" class="space-y-3 rounded-md bg-gray-50 p-4 text-sm" data-test="assistant-feedback">
                    <p class="text-gray-800">{{ feedback.summary }}</p>
                    <div v-if="feedback.strengths.length"><p class="font-medium text-gray-900">{{ t('app.assistant.strengths') }}</p><ul class="ms-5 list-disc text-gray-700"><li v-for="item in feedback.strengths" :key="item">{{ item }}</li></ul></div>
                    <div v-if="feedback.improve.length"><p class="font-medium text-gray-900">{{ t('app.assistant.improve') }}</p><ul class="ms-5 list-disc text-gray-700"><li v-for="item in feedback.improve" :key="item">{{ item }}</li></ul></div>
                    <div v-if="feedback.fixes.length">
                        <p class="font-medium text-gray-900">{{ t('app.assistant.review.fixes') }}</p>
                        <ul class="space-y-2">
                            <li v-for="(fix, index) in feedback.fixes" :key="fix.quote" class="flex items-start gap-3 rounded-xl bg-white p-3 ring-1 ring-gray-200">
                                <input v-if="applicable(fix)" v-model="chosenFixes" type="checkbox" :value="index" class="mt-1 rounded border-gray-300 text-brand-600" :aria-label="t('app.assistant.review.choose_fix')" data-test="assistant-fix" />
                                <div class="min-w-0 space-y-1">
                                    <q class="text-gray-900" dir="auto">{{ fix.quote }}</q>
                                    <p class="text-gray-700">{{ fix.suggestion }}</p>
                                    <p v-if="fix.replacement" class="text-brand-700" dir="auto"><span class="font-medium">{{ t('app.assistant.review.replace_with') }}</span> {{ fix.replacement }}</p>
                                </div>
                            </li>
                        </ul>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 border-t border-gray-200 pt-3">
                        <button type="button" :disabled="!chosenFixes.length || busy" class="app-btn" data-test="assistant-apply" @click="applyFixes"><Wand2 class="h-4 w-4" aria-hidden="true" />{{ t('app.assistant.review.apply', { count: chosenFixes.length }) }}</button>
                        <span class="text-xs text-gray-500">{{ t('app.assistant.review.apply_hint') }}</span>
                    </div>
                </div>
                <p v-if="applied !== null" role="status" class="rounded-md bg-green-50 p-3 text-sm text-green-800" data-test="assistant-applied">{{ t('app.assistant.review.applied', { count: applied }, applied) }}</p>
            </form>

            <p v-if="bootstrap.aiDisclaimer !== false" class="text-xs text-gray-500" data-test="ai-disclaimer">{{ t(tab === 'ask' ? 'app.assistant.ask_assistant.disclaimer' : 'app.assistant.disclaimer') }}</p>
        </template>
    </section>
</template>
