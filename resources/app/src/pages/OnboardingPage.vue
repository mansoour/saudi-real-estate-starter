<script setup lang="ts">
import AppLoader from '@/components/AppLoader.vue';
import { ArrowLeft, ArrowRight, BadgeCheck, Briefcase, CheckCheck, PencilLine, RotateCcw, Sparkles, Users } from 'lucide-vue-next';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '@/api/client';
import type { SuggestedPlan } from '@/api/dashboard';
import { GOALS, onboardingApi, pick, ROLES, SOURCES, STEPS, TEAM_SIZES, type Answers, type StepName } from '@/api/onboarding';
import OnboardingSignup from '@/components/OnboardingSignup.vue';
import { useAppContext } from '@/context';
import { clearGuestProgress, readGuestProgress, writeGuestProgress } from '@/onboarding/guestAnswers';
import { trackJourneyStep } from '@/onboarding/journeyTracking';
import { useSessionStore } from '@/stores/session';

/**
 * The start journey (/app/start): a few short questions, one per step, then a suggested plan.
 * Visitors answer without an account (kept in this browser, ADR-006) and sign up at the end;
 * members' answers are saved step by step. Change the questions here and in
 * App\Onboarding\OnboardingSteps; Admin -> Visits -> Start journey shows how far visitors get.
 */
const { api, bootstrap } = useAppContext();
const onboarding = onboardingApi(api);
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();

const answers = reactive<Answers>({});
const step = ref<StepName>('welcome');
const revision = ref(1);
const completed = ref(false);
const suggestedPlan = ref<SuggestedPlan | null>(null);
const errorCode = ref<string | null>(null);
const busy = ref(false);
const ready = ref(false);
const heading = ref<HTMLElement | null>(null);
/** Changing one answer from the result goes back to the result. */
const returnToPlan = ref(false);
/** Answers on this device that differ from the account's: which to keep. */
const conflict = ref<Answers | null>(null);

const signedIn = computed(() => session.isSignedIn);
const index = computed(() => Math.max(0, STEPS.indexOf(step.value)));
/** The question steps (not welcome or the result), for the progress bar. */
const questions = STEPS.filter((s) => s !== 'welcome' && s !== 'plan');
const required: Partial<Record<StepName, keyof Answers>> = { goal: 'goal', role: 'role', team: 'team_size' };
const canContinue = computed(() => {
    const key = required[step.value];

    return key === undefined || Boolean(answers[key]);
});
const optional = computed(() => step.value === 'preferences');

/** Each question's choices and their icons. */
const choices = {
    goal: GOALS,
    role: ROLES,
    team: TEAM_SIZES,
} as const;
const stepIcons = { goal: Sparkles, role: Briefcase, team: Users } as const;
const answerKey = { goal: 'goal', role: 'role', team: 'team_size' } as const;

function fail(error: unknown) {
    errorCode.value = error instanceof ApiError ? error.code : 'server_error';
}

function apply(serverAnswers: Answers) {
    for (const key of Object.keys(answers) as (keyof Answers)[]) {
        delete answers[key];
    }
    Object.assign(answers, serverAnswers);
}

async function goTo(next: StepName) {
    step.value = STEPS.includes(next) ? next : 'goal';
    errorCode.value = null;

    if (step.value === 'plan') {
        returnToPlan.value = false;
        await loadPlan();
    }

    await nextTick();
    heading.value?.focus();
}

function nextStep(): StepName {
    return returnToPlan.value ? 'plan' : STEPS[Math.min(index.value + 1, STEPS.length - 1)]!;
}

/** The result: the answers are complete (saved for members), and the plan they point to. */
async function loadPlan() {
    busy.value = true;
    try {
        if (signedIn.value && !completed.value) {
            revision.value = (await onboarding.complete(revision.value)).data.revision;
            completed.value = true;
        }
        if (!signedIn.value) {
            writeGuestProgress({ answers: { ...answers }, step: 'plan' });
        }
        suggestedPlan.value = (await onboarding.preview({ ...answers })).data.suggested_plan;
    } catch (error) {
        fail(error);
    } finally {
        busy.value = false;
    }
}

async function saveAndContinue() {
    const current = step.value;
    const next = nextStep();

    if (!signedIn.value) {
        writeGuestProgress({ answers: { ...answers }, step: next });
        await goTo(next);

        return;
    }
    if (current === 'welcome') {
        await goTo(next);

        return;
    }

    busy.value = true;
    errorCode.value = null;
    try {
        const response = await onboarding.saveStep(current, revision.value, pick(answers, current));
        apply(response.data.answers);
        revision.value = response.data.revision;
        await goTo(next);
    } catch (error) {
        fail(error);
        if (error instanceof ApiError && error.code === 'stale_revision') {
            // Changed in another tab: load the latest answers before trying again.
            const state = (await onboarding.show()).data;
            apply(state.answers);
            revision.value = state.revision;
        }
    } finally {
        busy.value = false;
    }
}

function skip() {
    void goTo(nextStep());
}

function back() {
    if (returnToPlan.value) {
        void goTo('plan');

        return;
    }
    void goTo(STEPS[Math.max(index.value - 1, 0)]!);
}

/** From the result: change one answer, then come back. */
async function change(target: StepName) {
    await goTo(target);
    returnToPlan.value = true;
}

/** The visitor created an account here: save their answers into it and open the app. */
async function accountCreated() {
    busy.value = true;
    try {
        await session.load(api);
        const state = (await onboarding.importGuest({ ...answers })).data;
        await onboarding.complete(state.revision);
        clearGuestProgress();
        await router.push({ name: 'home' });
    } catch (error) {
        fail(error);
    } finally {
        busy.value = false;
    }
}

async function resolveConflict(useDevice: boolean) {
    const device = conflict.value;
    conflict.value = null;
    clearGuestProgress();
    if (!useDevice || !device) return;

    const state = (await onboarding.importGuest(device, true)).data;
    apply(state.answers);
    revision.value = state.revision;
    completed.value = state.completed;
    await goTo(state.completed ? 'plan' : state.current_step);
}

/** "Start over": every answer cleared (on the account too), back to the first question. */
async function startOver() {
    if (!window.confirm(t('app.onboarding.result.start_over_confirm'))) return;

    busy.value = true;
    try {
        if (signedIn.value) {
            revision.value = (await onboarding.reset()).data.revision;
        }
        clearGuestProgress();
        apply({});
        completed.value = false;
        suggestedPlan.value = null;
        await goTo('goal');
    } catch (error) {
        fail(error);
    } finally {
        busy.value = false;
    }
}

/** The answers as the result lists them, each with the step that changes it. */
const summary = computed(() => {
    const none = t('app.onboarding.summary.none');
    const choice = (key: string, value: string | null | undefined) => (value ? t(`app.onboarding.choices.${key}.${value}`) : none);

    return [
        { step: 'goal' as StepName, label: t('app.onboarding.summary.goal'), value: choice('goal', answers.goal) },
        { step: 'role' as StepName, label: t('app.onboarding.summary.role'), value: choice('role', answers.role) },
        { step: 'team' as StepName, label: t('app.onboarding.summary.team'), value: choice('team_size', answers.team_size) },
    ];
});
const firstName = computed(() => session.user?.name?.split(' ')[0] ?? null);
const loginUrl = computed(() => `${bootstrap.urls.login}?return=${encodeURIComponent('/app/start')}`);
const illustration = computed(() => `${(bootstrap?.assetBase ?? '/').replace(/\/?$/, '/')}images/headings/${step.value === 'welcome' ? 'about' : step.value === 'preferences' ? 'contact' : 'help'}.svg`);

onMounted(async () => {
    if (session.status === 'idle') {
        await session.load(api);
    }

    const guest = readGuestProgress();

    if (signedIn.value) {
        let state = (await onboarding.show()).data;
        const saved = Object.keys(state.answers).length > 0;

        if (guest && Object.keys(guest.answers).length > 0) {
            if (!saved && !state.completed) {
                state = (await onboarding.importGuest(guest.answers)).data;
                clearGuestProgress();
            } else if (JSON.stringify(guest.answers) !== JSON.stringify({ ...state.answers })) {
                conflict.value = guest.answers;
            } else {
                clearGuestProgress();
            }
        }

        apply(state.answers);
        revision.value = state.revision;
        completed.value = state.completed;
        step.value = state.completed ? 'plan' : (STEPS.includes(state.current_step) ? state.current_step : 'welcome');
    } else if (guest) {
        apply(guest.answers);
        step.value = guest.step;
    }

    ready.value = true;
    // Where this visit starts the journey (not when coming back to an already finished result).
    if (!(completed.value && step.value === 'plan')) {
        trackJourneyStep(step.value, answers);
    }
    if (step.value === 'plan') {
        await loadPlan();
    }
});

// Each step reached afterwards, with the answers so far.
watch(step, (current) => {
    if (ready.value) {
        trackJourneyStep(current, answers);
    }
});

/** An answer card: dark text on white, highlighted with a ring once chosen. */
const option = 'group relative flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-gray-200 bg-white p-4 text-gray-900 transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:shadow-md';
</script>

<template>
    <section class="app-workspace mx-auto max-w-5xl" :aria-busy="busy">
        <AppLoader v-if="!ready" />

        <template v-else>
            <!-- Answers on this device and on the account differ: ask once which to keep. -->
            <div v-if="conflict" role="alertdialog" aria-labelledby="conflict-title" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4" data-test="answers-conflict">
                <p id="conflict-title" class="font-semibold text-amber-900">{{ t('app.onboarding.conflict.title') }}</p>
                <p class="mt-1 text-sm text-amber-900">{{ t('app.onboarding.conflict.body') }}</p>
                <div class="mt-3 flex flex-wrap gap-2 text-sm">
                    <button type="button" class="rounded-md bg-amber-600 px-3 py-1.5 font-medium text-white hover:bg-amber-700" data-test="keep-device" @click="resolveConflict(true)">{{ t('app.onboarding.conflict.device') }}</button>
                    <button type="button" class="rounded-md bg-white px-3 py-1.5 font-medium text-amber-900 ring-1 ring-amber-300 hover:bg-amber-100" data-test="keep-saved" @click="resolveConflict(false)">{{ t('app.onboarding.conflict.saved') }}</button>
                </div>
            </div>

            <!-- Progress: one segment per question. -->
            <template v-if="step !== 'plan' && step !== 'welcome'">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-brand-900" data-test="step-count">{{ t('app.onboarding.step_of', { current: questions.indexOf(step) + 1, total: questions.length }) }}</p>
                    <p v-if="!signedIn" class="flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-900"><Sparkles class="h-3.5 w-3.5" aria-hidden="true" />{{ t('app.onboarding.guest_note') }}</p>
                </div>
                <ol class="mb-6 flex gap-1.5" aria-hidden="true">
                    <li v-for="(s, i) in questions" :key="s" :class="['h-2 flex-1 rounded-full transition-all duration-500', i < questions.indexOf(step) ? 'bg-brand-600' : i === questions.indexOf(step) ? 'bg-accent' : 'bg-gray-200']" />
                </ol>
            </template>

            <div v-if="errorCode" role="alert" class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200" data-test="onboarding-error">
                {{ t(`errors.${errorCode}`) }}
            </div>

            <Transition name="step" mode="out-in">
                <!-- The result is not a form: it holds the sign-up form, and forms do not nest. -->
                <component :is="step === 'plan' ? 'div' : 'form'" :key="step" :class="step !== 'plan' ? 'overflow-hidden rounded-3xl border border-gray-200 bg-surface shadow-sm lg:grid lg:grid-cols-[16rem_minmax(0,1fr)]' : 'space-y-6'" :data-test="`step-${step}`" @submit.prevent="saveAndContinue">
                    <aside v-if="step !== 'plan'" class="relative hidden items-center justify-center overflow-hidden bg-brand-50 p-6 lg:flex" aria-hidden="true">
                        <img :src="illustration" alt="" class="w-full object-contain" decoding="async" />
                    </aside>

                    <div :class="step !== 'plan' ? 'space-y-6 p-6 sm:p-8' : 'space-y-6'">
                        <!-- Welcome -->
                        <template v-if="step === 'welcome'">
                            <h1 ref="heading" tabindex="-1" class="font-display text-3xl font-bold leading-tight text-gray-900 focus:outline-none">{{ t('app.onboarding.steps.welcome.title') }}</h1>
                            <p class="text-base leading-relaxed text-gray-700">{{ t('app.onboarding.steps.welcome.body') }}</p>
                        </template>

                        <!-- One question with cards to choose from -->
                        <fieldset v-else-if="step === 'goal' || step === 'role' || step === 'team'" class="space-y-4">
                            <legend ref="heading" tabindex="-1" class="mb-1 font-display text-2xl font-bold text-gray-900 focus:outline-none sm:text-3xl">{{ t(`app.onboarding.steps.${step}.title`) }}</legend>
                            <p class="text-gray-700">{{ t(`app.onboarding.steps.${step}.body`) }}</p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label v-for="value in choices[step]" :key="value" :class="option" :data-test="`choice-${value}`">
                                    <input v-model="answers[answerKey[step]]" type="radio" :name="answerKey[step]" :value="value" class="sr-only" />
                                    <component :is="stepIcons[step]" class="h-5 w-5 shrink-0 text-brand-600" aria-hidden="true" />
                                    <span class="font-medium">{{ t(`app.onboarding.choices.${answerKey[step]}.${value}`) }}</span>
                                </label>
                            </div>
                        </fieldset>

                        <!-- Preferences (optional) -->
                        <fieldset v-else-if="step === 'preferences'" class="space-y-5">
                            <legend ref="heading" tabindex="-1" class="mb-1 font-display text-2xl font-bold text-gray-900 focus:outline-none sm:text-3xl">{{ t('app.onboarding.steps.preferences.title') }}</legend>
                            <label class="flex items-start gap-3 rounded-2xl border border-gray-200 bg-white p-4 text-sm text-gray-800">
                                <input v-model="answers.product_updates" type="checkbox" class="mt-0.5 rounded border-gray-300 text-brand-600" data-test="product-updates" />
                                <span>{{ t('app.onboarding.steps.preferences.product_updates') }}</span>
                            </label>
                            <div>
                                <label for="heard-from" class="block text-sm font-medium text-gray-800">{{ t('app.onboarding.steps.preferences.heard_from') }}</label>
                                <select id="heard-from" v-model="answers.heard_from" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 text-gray-900 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                    <option :value="null">{{ t('app.onboarding.summary.none') }}</option>
                                    <option v-for="value in SOURCES" :key="value" :value="value">{{ t(`app.onboarding.choices.heard_from.${value}`) }}</option>
                                </select>
                            </div>
                        </fieldset>

                        <!-- The result: the answers and the plan they point to -->
                        <template v-else-if="step === 'plan'">
                            <header class="relative overflow-hidden rounded-3xl bg-primary p-6 text-on-primary shadow-lg sm:p-8" data-test="result-hero">
                                <div class="pointer-events-none absolute -end-16 -top-16 h-64 w-64 rounded-full bg-accent/20 blur-2xl" aria-hidden="true" />
                                <div class="relative flex flex-wrap items-start justify-between gap-4">
                                    <h1 ref="heading" tabindex="-1" class="font-display text-3xl font-bold leading-tight focus:outline-none sm:text-4xl">
                                        {{ signedIn && firstName ? t('app.onboarding.steps.plan.title_named', { name: firstName }) : t('app.onboarding.steps.plan.title') }}
                                    </h1>
                                    <button type="button" class="inline-flex items-center gap-1.5 rounded-xl bg-white/10 px-3.5 py-2 text-sm font-medium text-white ring-1 ring-white/25 hover:bg-white/15" data-test="start-over" @click="startOver">
                                        <RotateCcw class="h-4 w-4" aria-hidden="true" />{{ t('app.onboarding.result.start_over') }}
                                    </button>
                                </div>
                                <dl class="relative mt-5 flex flex-wrap gap-2" data-test="result-basis">
                                    <button v-for="row in summary" :key="row.step" type="button" class="group rounded-xl bg-white/10 px-3 py-2 text-start ring-1 ring-white/15 transition hover:bg-white/15" :aria-label="`${row.label}: ${row.value}. ${t('app.onboarding.summary.change')}`" :data-test="`change-${row.step}`" @click="change(row.step)">
                                        <dt class="flex items-center gap-1 text-[11px] font-medium uppercase tracking-wide text-white/70">{{ row.label }}<PencilLine class="h-3 w-3 opacity-0 transition group-hover:opacity-100" aria-hidden="true" /></dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-white">{{ row.value }}</dd>
                                    </button>
                                </dl>
                            </header>

                            <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start">
                                <section class="rounded-3xl border border-gray-200 bg-surface p-6 shadow-sm" data-test="suggested-plan">
                                    <AppLoader v-if="busy" small />
                                    <template v-else-if="suggestedPlan">
                                        <p class="flex items-center gap-2 text-sm font-semibold text-brand-700"><BadgeCheck class="h-5 w-5" aria-hidden="true" />{{ t('app.onboarding.plan.suggested') }}</p>
                                        <p class="mt-2 font-display text-2xl font-bold text-gray-900">{{ suggestedPlan.name }}</p>
                                        <p class="mt-1 text-gray-700">{{ suggestedPlan.price }}</p>
                                        <p class="mt-3 text-sm text-gray-600">{{ t(suggestedPlan.is_free ? 'app.onboarding.plan.why_free' : 'app.onboarding.plan.why_paid') }}</p>
                                        <a v-if="bootstrap.urls.pricing" :href="bootstrap.urls.pricing" class="app-btn-soft mt-4">{{ t('app.onboarding.plan.compare_plans') }}<ArrowRight class="h-4 w-4 rtl:rotate-180" aria-hidden="true" /></a>
                                    </template>
                                    <p v-else class="text-gray-700">{{ t('app.onboarding.plan.no_plan') }}</p>
                                </section>

                                <aside class="space-y-3">
                                    <template v-if="!signedIn">
                                        <OnboardingSignup @created="accountCreated" />
                                        <p class="text-center text-sm text-gray-700">
                                            {{ t('app.onboarding.plan.have_account') }}
                                            <a :href="loginUrl" class="font-semibold text-brand-700 hover:underline" data-test="sign-in">{{ t('app.onboarding.plan.log_in') }}</a>
                                        </p>
                                    </template>
                                    <div v-else class="space-y-3 rounded-3xl border border-gray-200 bg-surface p-6 shadow-sm">
                                        <p class="flex items-center gap-2 font-semibold text-gray-900"><CheckCheck class="h-5 w-5 text-brand-700" aria-hidden="true" />{{ t('app.onboarding.result.saved') }}</p>
                                        <button type="button" class="app-btn w-full justify-center" data-test="go-dashboard" @click="router.push({ name: 'home' })">{{ t('app.onboarding.plan.go_dashboard') }}</button>
                                    </div>
                                </aside>
                            </div>
                        </template>

                        <!-- Navigation -->
                        <div v-if="step !== 'plan'" class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-5">
                            <button v-if="index > 0 || returnToPlan" type="button" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-100" @click="back"><ArrowLeft class="h-4 w-4 rtl:rotate-180" aria-hidden="true" />{{ returnToPlan ? t('app.onboarding.summary.back') : t('app.onboarding.back') }}</button>
                            <span v-else></span>
                            <div class="flex items-center gap-2">
                                <button v-if="optional && !returnToPlan" type="button" class="rounded-xl px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100" data-test="skip" @click="skip">{{ t('app.onboarding.skip') }}</button>
                                <button type="submit" :disabled="busy || !canContinue" class="app-btn !px-6 disabled:opacity-50" data-test="continue">
                                    {{ busy ? t('app.onboarding.saving') : step === 'welcome' ? t('app.onboarding.start') : returnToPlan ? t('app.onboarding.summary.save') : t('app.onboarding.next') }}<ArrowRight class="h-4 w-4 rtl:rotate-180" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>
                </component>
            </Transition>
        </template>
    </section>
</template>
