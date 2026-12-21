<script setup lang="ts">
import { ArrowRight, Calculator, Heart, HousePlus, Inbox, MailWarning, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { memberApi, type Dashboard } from '@/api/member';
import AppLoadError from '@/components/AppLoadError.vue';
import MemberPropertyCard from '@/components/MemberPropertyCard.vue';
import MemberRequestRow from '@/components/MemberRequestRow.vue';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/**
 * The member's area: a welcome, their favourite properties and their requests at a glance, and
 * the request forms. Visitors are asked to sign in (the route needs an account).
 */
const { api, bootstrap } = useAppContext();
const { t } = useI18n();
const session = useSessionStore();
const dashboard = ref<Dashboard | null>(null);
const loadError = ref<string | null>(null);

async function load() {
    loadError.value = null;
    try {
        dashboard.value = await memberApi(api).dashboard();
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    }
}

watch(() => session.user, (user) => { if (user) void load(); }, { immediate: true });

/** The request forms on the website (hidden ones have no address). */
const forms = [
    { key: 'wanted', icon: Search, url: bootstrap.urls.wanted },
    { key: 'listing', icon: HousePlus, url: bootstrap.urls.listing },
    { key: 'valuation', icon: Calculator, url: bootstrap.urls.valuation },
].filter((form) => form.url);
</script>

<template>
    <section v-if="session.user" class="app-workspace space-y-6">
        <div class="relative overflow-hidden rounded-3xl bg-primary p-6 text-on-primary sm:p-8">
            <div class="pointer-events-none absolute -end-16 -top-16 h-64 w-64 rounded-full bg-accent/20 blur-2xl" aria-hidden="true" />
            <h1 class="relative font-display text-2xl font-bold sm:text-3xl" data-test="signed-in">{{ t('app.home.welcome', { name: session.user.name.split(' ')[0] }) }}</h1>
            <p class="relative mt-2 max-w-xl text-on-primary/80">{{ t('app.home.intro') }}</p>
            <div v-if="dashboard" class="relative mt-6 flex flex-wrap gap-3">
                <RouterLink :to="{ name: 'favorites' }" class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 text-sm ring-1 ring-white/20 hover:bg-white/15" data-test="favorites-count">
                    <Heart class="h-4 w-4 text-accent" aria-hidden="true" />{{ t('app.home.favorites_count', { count: dashboard.favorites.count }, dashboard.favorites.count) }}
                </RouterLink>
                <RouterLink :to="{ name: 'requests' }" class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 text-sm ring-1 ring-white/20 hover:bg-white/15" data-test="requests-count">
                    <Inbox class="h-4 w-4 text-accent" aria-hidden="true" />{{ t('app.home.requests_count', { count: dashboard.requests.count, open: dashboard.requests.open }, dashboard.requests.count) }}
                </RouterLink>
            </div>
        </div>

        <p v-if="!session.user.email_verified" class="flex items-center gap-2 rounded-2xl bg-amber-50 p-3 text-sm text-amber-800" data-test="verify-notice">
            <MailWarning class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t('app.verify_notice') }}
        </p>

        <AppLoadError v-if="loadError" :code="loadError" @retry="load" />

        <template v-if="dashboard">
            <section aria-labelledby="home-favorites" class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="home-favorites" class="font-display text-xl font-bold text-gray-900">{{ t('app.tabs.favorites') }}</h2>
                    <RouterLink v-if="dashboard.favorites.count" :to="{ name: 'favorites' }" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">{{ t('app.home.see_all') }}<ArrowRight class="h-3.5 w-3.5 rtl:rotate-180" aria-hidden="true" /></RouterLink>
                </div>
                <div v-if="dashboard.favorites.latest.length" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                    <MemberPropertyCard v-for="property in dashboard.favorites.latest" :key="property.id" :property="property" />
                </div>
                <p v-else class="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-6 text-sm text-gray-600" data-test="no-favorites">
                    {{ t('app.favorites.empty') }}
                    <a v-if="bootstrap.urls.properties" :href="bootstrap.urls.properties" class="ms-1 font-semibold text-brand-700 hover:underline">{{ t('app.favorites.browse') }}</a>
                </p>
            </section>

            <section aria-labelledby="home-requests" class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="home-requests" class="font-display text-xl font-bold text-gray-900">{{ t('app.tabs.requests') }}</h2>
                    <RouterLink v-if="dashboard.requests.count" :to="{ name: 'requests' }" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">{{ t('app.home.see_all') }}<ArrowRight class="h-3.5 w-3.5 rtl:rotate-180" aria-hidden="true" /></RouterLink>
                </div>
                <ul v-if="dashboard.requests.latest.length" class="divide-y divide-gray-100 overflow-hidden rounded-3xl bg-white ring-1 ring-gray-200/70">
                    <MemberRequestRow v-for="request in dashboard.requests.latest" :key="request.id" :request="request" />
                </ul>
                <p v-else class="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-6 text-sm text-gray-600" data-test="no-requests">{{ t('app.requests.empty') }}</p>
            </section>
        </template>

        <section v-if="forms.length" aria-labelledby="home-forms" class="space-y-4">
            <h2 id="home-forms" class="font-display text-xl font-bold text-gray-900">{{ t('app.home.forms_title') }}</h2>
            <ul class="grid gap-4 md:grid-cols-3">
                <li v-for="form in forms" :key="form.key">
                    <a :href="form.url!" class="flex h-full items-center gap-3 rounded-3xl bg-white p-5 ring-1 ring-gray-200/70 transition hover:-translate-y-0.5 hover:shadow-md" :data-test="`form-${form.key}`">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-sage text-brand-800" aria-hidden="true"><component :is="form.icon" class="h-5 w-5" /></span>
                        <span class="min-w-0">
                            <span class="block font-semibold text-gray-900">{{ t(`app.home.forms.${form.key}.title`) }}</span>
                            <span class="mt-0.5 block text-sm text-gray-600">{{ t(`app.home.forms.${form.key}.body`) }}</span>
                        </span>
                    </a>
                </li>
            </ul>
        </section>
    </section>
</template>
