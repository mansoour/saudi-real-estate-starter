<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { useAppContext } from '@/context';
import { applyDocumentLocale, ensureCatalog } from '@/i18n';
import type { LocaleOption } from '@/bootstrap';

const emit = defineEmits<{ error: [code: string] }>();

const { api, bootstrap, i18n } = useAppContext();
const { t, locale } = useI18n();
const busy = ref(false);

const choices = computed(() => bootstrap.locales.filter((option) => option.code !== locale.value));

async function choose(option: LocaleOption) {
    busy.value = true;

    try {
        // Persist first (session, and the account when signed in), then switch the UI.
        await api.put('/locale', { locale: option.code });
        await ensureCatalog(i18n, api, option.code);
        locale.value = option.code;
        applyDocumentLocale(option.code, option.direction);
        // An address naming a language (?lang=en, from a search result) would bring it back on reload.
        const url = new URL(window.location.href);
        if (url.searchParams.has('lang')) {
            url.searchParams.set('lang', option.code);
            window.history.replaceState(window.history.state, '', url);
        }
    } catch (error) {
        emit('error', error instanceof ApiError ? error.code : 'request_failed');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div v-if="choices.length" class="flex items-center gap-1" role="group" :aria-label="t('app.locale.label')">
        <button
            v-for="option in choices"
            :key="option.code"
            type="button"
            :lang="option.code"
            :dir="option.direction"
            :disabled="busy"
            :aria-label="t('app.locale.switch_to', { language: option.nativeName })"
            class="rounded-md px-2 py-1 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-50"
            @click="choose(option)"
        >
            {{ option.nativeName }}
        </button>
    </div>
</template>
