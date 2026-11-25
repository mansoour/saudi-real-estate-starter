<script setup lang="ts">
import { ArrowRight, ClipboardPaste, Link2, MousePointerClick, Puzzle } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppPanel from '@/components/AppPanel.vue';

/**
 * Everything is ready except a linked browser: how to link the site's Chrome extension, with the
 * way to the page where the code is entered.
 */
const { t } = useI18n();

const steps = [
    { key: 'install', icon: Puzzle, tone: 'from-brand-700 to-brand-500' },
    { key: 'open', icon: MousePointerClick, tone: 'from-brand-600 to-accent' },
    { key: 'paste', icon: ClipboardPaste, tone: 'from-brand-800 to-brand-500' },
] as const;
</script>

<template>
    <AppPanel :title="t('app.link_extension.title')" :subtitle="t('app.link_extension.intro')" :icon="Link2" tone="accent" highlight data-test="link-extension">
        <template #actions>
            <RouterLink :to="{ name: 'devices' }" class="app-btn" data-test="link-extension-open">{{ t('app.link_extension.open') }}<ArrowRight class="h-4 w-4 rtl:rotate-180" aria-hidden="true" /></RouterLink>
        </template>
        <ol class="grid gap-3 md:grid-cols-3">
            <li v-for="(step, index) in steps" :key="step.key" class="flex items-start gap-3 rounded-2xl bg-gray-50 p-4 text-sm">
                <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-sm', step.tone]"><component :is="step.icon" class="h-4 w-4" aria-hidden="true" /></span>
                <span class="min-w-0">
                    <span class="block text-xs font-semibold text-gray-500">{{ t('app.devices.step', { number: index + 1 }) }}</span>
                    <span class="mt-0.5 block leading-relaxed text-gray-800">{{ t(`app.link_extension.steps.${step.key}`) }}</span>
                </span>
            </li>
        </ol>
    </AppPanel>
</template>
