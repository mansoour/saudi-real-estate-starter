<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { memberApi, type PropertyCard } from '@/api/member';
import AppLoadError from '@/components/AppLoadError.vue';
import MemberPropertyCard from '@/components/MemberPropertyCard.vue';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/** The properties the member keeps (the heart on the website), newest first. */
const { api, bootstrap } = useAppContext();
const { t } = useI18n();
const session = useSessionStore();
const properties = ref<PropertyCard[] | null>(null);
const page = ref(1);
const lastPage = ref(1);
const loadError = ref<string | null>(null);
const busy = ref<number | null>(null);

async function load(next = 1) {
    loadError.value = null;
    try {
        const result = await memberApi(api).favorites(next);
        properties.value = next === 1 ? result.data : [...(properties.value ?? []), ...result.data];
        page.value = result.meta.current_page;
        lastPage.value = result.meta.last_page;
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    }
}

async function remove(id: number) {
    busy.value = id;
    try {
        await memberApi(api).forget(id);
        properties.value = (properties.value ?? []).filter((property) => property.id !== id);
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    } finally {
        busy.value = null;
    }
}

watch(() => session.user, (user) => { if (user) void load(); }, { immediate: true });
</script>

<template>
    <section class="app-workspace space-y-6">
        <div>
            <h1 class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ t('app.tabs.favorites') }}</h1>
            <p class="mt-1 text-gray-600">{{ t('app.favorites.intro') }}</p>
        </div>
        <AppLoadError v-if="loadError" :code="loadError" @retry="load()" />
        <div v-if="properties === null && !loadError" role="status" class="grid animate-pulse gap-5 sm:grid-cols-2 xl:grid-cols-3"><span class="sr-only">{{ t('app.status.loading') }}</span><div v-for="n in 3" :key="n" class="h-72 rounded-3xl bg-gray-100" aria-hidden="true" /></div>
        <template v-else-if="properties">
            <div v-if="properties.length" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3" data-test="favorites">
                <MemberPropertyCard v-for="property in properties" :key="property.id" :property="property" removable :busy="busy === property.id" @remove="remove" />
            </div>
            <p v-else class="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-8 text-center text-gray-600" data-test="no-favorites">
                {{ t('app.favorites.empty') }}
                <a v-if="bootstrap.urls.properties" :href="bootstrap.urls.properties" class="ms-1 font-semibold text-brand-700 hover:underline">{{ t('app.favorites.browse') }}</a>
            </p>
            <div v-if="page < lastPage" class="text-center">
                <button type="button" class="rounded-full px-5 py-2 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-white" @click="load(page + 1)">{{ t('app.more') }}</button>
            </div>
        </template>
    </section>
</template>
