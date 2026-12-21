<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { memberApi, type MemberRequest } from '@/api/member';
import AppLoadError from '@/components/AppLoadError.vue';
import MemberRequestRow from '@/components/MemberRequestRow.vue';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/** The member's requests (viewings, interest, properties wanted or to list, valuations) and where each stands. */
const { api, bootstrap } = useAppContext();
const { t } = useI18n();
const session = useSessionStore();
const requests = ref<MemberRequest[] | null>(null);
const page = ref(1);
const lastPage = ref(1);
const loadError = ref<string | null>(null);

async function load(next = 1) {
    loadError.value = null;
    try {
        const result = await memberApi(api).requests(next);
        requests.value = next === 1 ? result.data : [...(requests.value ?? []), ...result.data];
        page.value = result.meta.current_page;
        lastPage.value = result.meta.last_page;
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    }
}

watch(() => session.user, (user) => { if (user) void load(); }, { immediate: true });

const forms = (['wanted', 'listing', 'valuation'] as const).filter((key) => bootstrap.urls[key]);
</script>

<template>
    <section class="app-workspace space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ t('app.tabs.requests') }}</h1>
                <p class="mt-1 text-gray-600">{{ t('app.requests.intro') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a v-for="key in forms" :key="key" :href="bootstrap.urls[key]!" class="rounded-full px-4 py-2 text-sm font-medium text-brand-800 ring-1 ring-gray-200 hover:bg-white">{{ t(`app.home.forms.${key}.title`) }}</a>
            </div>
        </div>
        <AppLoadError v-if="loadError" :code="loadError" @retry="load()" />
        <div v-if="requests === null && !loadError" role="status" class="h-40 animate-pulse rounded-3xl bg-gray-100"><span class="sr-only">{{ t('app.status.loading') }}</span></div>
        <template v-else-if="requests">
            <ul v-if="requests.length" class="divide-y divide-gray-100 overflow-hidden rounded-3xl bg-white ring-1 ring-gray-200/70" data-test="requests">
                <MemberRequestRow v-for="request in requests" :key="request.id" :request="request" />
            </ul>
            <p v-else class="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-8 text-center text-gray-600" data-test="no-requests">{{ t('app.requests.empty') }}</p>
            <div v-if="page < lastPage" class="text-center">
                <button type="button" class="rounded-full px-5 py-2 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-white" @click="load(page + 1)">{{ t('app.more') }}</button>
            </div>
        </template>
    </section>
</template>
