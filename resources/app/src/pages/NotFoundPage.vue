<script setup lang="ts">
import { CircleHelp, Compass, Home } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { useAppContext } from '@/context';

const { t } = useI18n();
const { bootstrap } = useAppContext();
</script>

<template>
    <section class="mx-auto max-w-xl py-10 text-center" data-test="not-found">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-accent text-on-accent shadow-sm">
            <Compass class="h-7 w-7" aria-hidden="true" />
        </span>
        <p class="mt-5 font-display text-7xl font-bold leading-none text-brand-800 sm:text-8xl" aria-hidden="true">404</p>
        <h1 class="mt-5 font-display text-2xl font-bold text-gray-900">{{ t('app.not_found.title') }}</h1>
        <p class="mx-auto mt-2 max-w-md text-gray-600">{{ t('app.not_found.body') }}</p>
        <div class="mt-7 flex flex-wrap justify-center gap-3">
            <RouterLink :to="{ name: 'home' }" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-5 py-3 text-sm font-semibold text-white hover:bg-brand-900">
                <Home class="h-4 w-4" aria-hidden="true" />{{ t('app.not_found.back') }}
            </RouterLink>
            <a v-if="bootstrap.urls.help" :href="bootstrap.urls.help" class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50">
                <CircleHelp class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.help') }}
            </a>
        </div>
    </section>
</template>
