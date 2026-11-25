<script setup lang="ts">
import type { Component } from 'vue';

/** A friendly empty state: a floating icon, a line of text and an optional action. */
defineProps<{ icon: Component; title?: string; text: string }>();
</script>

<template>
    <div class="flex flex-col items-center px-4 py-8 text-center" data-test="empty">
        <span class="app-empty-icon flex h-14 w-14 items-center justify-center rounded-2xl bg-accent/30 text-brand-700 ring-8 ring-accent/10">
            <component :is="icon" class="h-6 w-6" aria-hidden="true" />
        </span>
        <p v-if="title" class="mt-4 font-semibold text-gray-900">{{ title }}</p>
        <p class="mt-1 max-w-md text-sm leading-relaxed text-gray-600">{{ text }}</p>
        <div v-if="$slots.default" class="mt-4 flex flex-wrap justify-center gap-2"><slot /></div>
    </div>
</template>
