<script setup lang="ts">
import { ArrowRight, CircleCheck, CircleDashed, Gift, Hourglass, ListChecks, MailWarning, MessagesSquare, Rocket, Sparkles, Gauge } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { dashboardApi, type Dashboard } from '@/api/dashboard';
import { onboardingApi } from '@/api/onboarding';
import AppLoadError from '@/components/AppLoadError.vue';
import AppPanel from '@/components/AppPanel.vue';
import { useAppContext } from '@/context';
import { clearGuestProgress, readGuestProgress } from '@/onboarding/guestAnswers';
import { useSessionStore } from '@/stores/session';

/**
 * The member app's home: the free trial, a welcome, the getting-started checklist, the plan
 * and its allowances, and shortcuts. Visitors see an invitation to start.
 */
const { api, bootstrap } = useAppContext();
const { t } = useI18n();
const session = useSessionStore();

const dashboard = ref<Dashboard | null>(null);
const loadError = ref<string | null>(null);
const hasGuestProgress = computed(() => readGuestProgress() !== null);

async function load() {
    loadError.value = null;
    try {
        // Answers given before sign-up are carried into the new account once.
        const guest = readGuestProgress();
        if (guest) {
            await onboardingApi(api).importGuest(guest.answers);
            clearGuestProgress();
        }
        dashboard.value = await dashboardApi(api).get();
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    }
}

watch(() => session.user, (user) => { if (user) void load(); }, { immediate: true });

/** Where each getting-started item is done. */
const itemLinks: Record<Dashboard['getting_started'][number]['key'], { to?: RouteLocationRaw; href?: string }> = {
    verify_email: { href: bootstrap.urls.account },
    onboarding: { to: { name: 'onboarding' } },
    first_task: { to: { name: 'tasks' } },
    two_factor: { href: bootstrap.urls.account },
    extension: { to: { name: 'devices' } },
};
const doneCount = computed(() => dashboard.value?.getting_started.filter((item) => item.done).length ?? 0);

/** The plan's metered features with their use so far, in the catalog's order. */
const allowances = computed(() => Object.entries(session.user?.allowances ?? {}).map(([code, value]) => ({ code, ...value })));
</script>

<template>
    <section class="app-workspace space-y-6">
        <h1 class="sr-only">{{ t('app.home.title') }}</h1>

        <div v-if="session.status === 'loading' || session.status === 'idle'" role="status" class="animate-pulse space-y-4">
            <span class="sr-only">{{ t('app.status.loading') }}</span>
            <div class="h-40 rounded-2xl bg-gray-100" aria-hidden="true" />
        </div>

        <div v-else-if="session.status === 'error'" role="alert">
            <p class="text-red-700">{{ t(`errors.${session.errorCode ?? 'server_error'}`) }}</p>
        </div>

        <!-- Visitor -->
        <template v-else-if="!session.user">
            <div class="relative overflow-hidden rounded-3xl bg-primary p-6 text-on-primary sm:p-10">
                <div class="pointer-events-none absolute -end-16 -top-16 h-64 w-64 rounded-full bg-white/10 blur-2xl" aria-hidden="true" />
                <p class="max-w-2xl text-xl font-semibold leading-snug sm:text-2xl" data-test="guest">{{ t('app.home.guest_intro') }}</p>
                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <RouterLink :to="{ name: 'onboarding' }" class="inline-flex items-center gap-2 rounded-md bg-white px-5 py-2.5 font-medium text-brand-700 shadow-sm hover:bg-brand-50" data-test="start">{{ hasGuestProgress ? t('app.onboarding.resume') : t('app.home.start') }}</RouterLink>
                    <a v-if="bootstrap.registrationOpen !== false" :href="bootstrap.urls.register" class="rounded-md px-4 py-2.5 font-medium text-white ring-1 ring-white/40 hover:bg-white/10">{{ t('app.nav.register') }}</a>
                </div>
            </div>
        </template>

        <!-- Signed in -->
        <template v-else>
            <!-- The member's trial (the free plan's, or a paid plan's): until when it runs, or that it has ended. -->
            <div
                v-if="session.user.trial?.ends_on"
                :class="['flex flex-wrap items-center justify-between gap-3 rounded-2xl p-4 text-sm ring-1', session.user.trial.ended ? 'bg-amber-50 text-amber-900 ring-amber-200' : 'bg-brand-50 text-gray-800 ring-brand-100']"
                :data-test="session.user.trial.ended ? 'trial-ended' : 'trial-active'"
            >
                <p class="flex items-start gap-2">
                    <component :is="session.user.trial.ended ? Hourglass : Gift" class="mt-0.5 h-5 w-5 shrink-0 text-brand-700" aria-hidden="true" />
                    {{ t(session.user.trial.plan ? 'app.trial.plan_active' : session.user.trial.ended ? 'app.trial.ended' : 'app.trial.active', { date: session.user.trial.ends_on, plan: session.user.trial.plan ?? '' }) }}
                </p>
                <a v-if="bootstrap.urls.pricing" :href="bootstrap.urls.pricing" class="font-semibold underline">{{ t('app.trial.choose') }}</a>
            </div>

            <div class="relative overflow-hidden rounded-3xl bg-primary p-6 text-on-primary sm:p-8">
                <div class="pointer-events-none absolute -end-16 -top-16 h-64 w-64 rounded-full bg-accent/20 blur-2xl" aria-hidden="true" />
                <p class="relative inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs text-white/80 ring-1 ring-white/15" data-test="signed-in">
                    <span class="h-1.5 w-1.5 rounded-full bg-accent" aria-hidden="true" />{{ t('app.home.signed_in_as', { name: session.user.name }) }}
                </p>
                <p class="relative mt-3 font-display text-2xl font-bold sm:text-3xl">{{ t('app.home.welcome', { name: session.user.name.split(' ')[0] }) }}</p>
                <p v-if="session.user.plan" class="relative mt-2 text-sm text-white/80">{{ t('app.home.your_plan', { plan: session.user.plan }) }}</p>
            </div>

            <p v-if="!session.user.email_verified" class="flex items-center gap-2 rounded-2xl bg-amber-50 p-3 text-sm text-amber-800" data-test="verify-notice">
                <MailWarning class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t('app.verify_notice') }}
            </p>

            <AppLoadError v-if="loadError" :code="loadError" @retry="load" />

            <div v-if="dashboard" class="grid gap-6 lg:grid-cols-2">
                <AppPanel :title="t('app.home.getting_started.title')" :subtitle="t('app.home.getting_started.progress', { done: doneCount, total: dashboard.getting_started.length })" :icon="Rocket" data-test="getting-started">
                    <ul class="space-y-2">
                        <li v-for="item in dashboard.getting_started" :key="item.key" class="flex items-center gap-3" :data-test="`getting-started-${item.key}`">
                            <CircleCheck v-if="item.done" class="h-5 w-5 shrink-0 text-green-600" aria-hidden="true" />
                            <CircleDashed v-else class="h-5 w-5 shrink-0 text-gray-400" aria-hidden="true" />
                            <span :class="['min-w-0 flex-1 text-sm', item.done ? 'text-gray-500 line-through' : 'text-gray-900']">{{ t(`app.home.getting_started.items.${item.key}`) }}</span>
                            <template v-if="!item.done">
                                <RouterLink v-if="itemLinks[item.key].to" :to="itemLinks[item.key].to!" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">{{ t('app.home.getting_started.go') }}<ArrowRight class="h-3.5 w-3.5 rtl:rotate-180" aria-hidden="true" /></RouterLink>
                                <a v-else :href="itemLinks[item.key].href" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">{{ t('app.home.getting_started.go') }}<ArrowRight class="h-3.5 w-3.5 rtl:rotate-180" aria-hidden="true" /></a>
                            </template>
                        </li>
                    </ul>
                </AppPanel>

                <AppPanel :title="t('app.home.usage.title')" :icon="Gauge" data-test="usage">
                    <ul v-if="allowances.length" class="space-y-3">
                        <li v-for="item in allowances" :key="item.code" class="text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-gray-700">{{ t(`app.features.${item.code}`) }}</span>
                                <span class="tabular-nums text-gray-500">{{ item.limit === null ? t('app.home.usage.unlimited', { used: item.used }) : t('app.home.usage.of', { used: item.used, limit: item.limit }) }}</span>
                            </div>
                            <div v-if="item.limit" class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100">
                                <div class="h-full rounded-full bg-brand-600" :style="{ width: `${Math.min(100, Math.round((item.used / item.limit) * 100))}%` }" />
                            </div>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-gray-600">{{ t('app.home.usage.none') }}</p>
                    <div class="mt-4 flex flex-wrap gap-3 text-sm">
                        <a :href="bootstrap.urls.usage" class="font-semibold text-brand-700 hover:underline">{{ t('app.home.usage.details') }}</a>
                        <a :href="bootstrap.urls.billing" class="font-semibold text-brand-700 hover:underline">{{ t('app.home.usage.billing') }}</a>
                    </div>
                </AppPanel>
            </div>

            <ul class="grid gap-4 sm:grid-cols-3">
                <li v-if="session.hasFeature('tasks')">
                    <RouterLink :to="{ name: 'tasks' }" class="dash-card" data-test="shortcut-tasks">
                        <span class="dash-tile bg-gradient-to-br from-brand-700 to-brand-500"><ListChecks class="h-5 w-5" aria-hidden="true" /></span>
                        <span class="dash-title">{{ t('app.tabs.tasks') }}<span v-if="dashboard" class="block text-xs font-normal text-gray-500">{{ t('app.home.tasks_open', { count: dashboard.tasks.open }, dashboard.tasks.open) }}</span></span>
                    </RouterLink>
                </li>
                <li v-if="session.hasFeature('ai_basic')">
                    <RouterLink :to="{ name: 'assistant' }" class="dash-card"><span class="dash-tile bg-gradient-to-br from-brand-600 to-accent"><Sparkles class="h-5 w-5" aria-hidden="true" /></span><span class="dash-title">{{ t('app.tabs.assistant') }}</span></RouterLink>
                </li>
                <li v-if="bootstrap.urls.community">
                    <a :href="bootstrap.urls.community" class="dash-card"><span class="dash-tile bg-gradient-to-br from-brand-800 to-brand-500"><MessagesSquare class="h-5 w-5" aria-hidden="true" /></span><span class="dash-title">{{ t('app.nav.community') }}</span></a>
                </li>
            </ul>
        </template>
    </section>
</template>
