<script setup lang="ts">
import { computed, type Component } from 'vue';

/**
 * A section of an app page: a header with an icon tile, title, optional subtitle and
 * actions, then the content. Every header shares one neutral background; the tone colours the
 * icon tile. A highlighted panel (a call to act now) keeps its tone on the header too.
 */
export type PanelTone = 'brand' | 'accent' | 'deep';

const props = withDefaults(defineProps<{ title: string; subtitle?: string; icon?: Component; tone?: PanelTone; flush?: boolean; highlight?: boolean }>(), { tone: 'brand', flush: false, highlight: false });

const tones: Record<PanelTone, { head: string; tile: string }> = {
    brand: { head: 'bg-brand-500/10 border-brand-500/15', tile: 'from-brand-700 to-brand-500' },
    accent: { head: 'bg-accent/15 border-accent/30', tile: 'from-brand-600 to-accent' },
    deep: { head: 'bg-brand-800/10 border-brand-800/20', tile: 'from-brand-800 to-brand-500' },
};
const look = computed(() => tones[props.tone]);
</script>

<template>
    <section class="app-panel overflow-hidden rounded-3xl border border-gray-200 bg-surface shadow-sm">
        <header :class="['flex flex-wrap items-center gap-3 border-b px-5 py-4 sm:px-6', highlight ? look.head : 'app-panel-head']">
            <span v-if="icon" :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-sm', look.tile]">
                <component :is="icon" class="h-5 w-5" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="font-display text-base font-bold text-gray-900">{{ title }}</h2>
                <p v-if="subtitle" class="mt-0.5 text-sm leading-relaxed text-gray-600">{{ subtitle }}</p>
            </div>
            <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2"><slot name="actions" /></div>
        </header>
        <div :class="flush ? '' : 'p-5 sm:p-6'"><slot /></div>
    </section>
</template>
