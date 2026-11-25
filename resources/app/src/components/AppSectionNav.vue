<script setup lang="ts">
import type { Component } from 'vue';
import { useI18n } from 'vue-i18n';

/**
 * The member's sections, in groups: in the sidebar (optionally as icons only) and in the
 * drawer on small screens. The first group has no heading.
 */
export interface SectionGroup {
    key: string;
    links: Array<{ name: string; label: string; icon: Component }>;
}

defineProps<{ groups: SectionGroup[]; compact?: boolean }>();
defineEmits<{ navigate: [] }>();
const { t } = useI18n();
</script>

<template>
    <div class="space-y-4">
        <div v-for="(group, index) in groups" :key="group.key" :data-test="`section-group-${group.key}`">
            <p v-if="index > 0 && !compact" class="mb-1 px-3 text-[11px] font-semibold uppercase tracking-wide text-brand-700/70">{{ t(`app.nav.groups.${group.key}`) }}</p>
            <div v-else-if="index > 0" class="mx-3 mb-2 border-t border-brand-100" aria-hidden="true" />
            <ul class="space-y-0.5">
                <li v-for="link in group.links" :key="link.name">
                    <RouterLink
                        :to="{ name: link.name }"
                        :title="compact ? t(link.label) : undefined"
                        :class="['group relative flex items-center gap-2.5 rounded-xl text-sm font-medium text-gray-600 transition hover:bg-white/70 hover:text-gray-900', compact ? 'justify-center p-2.5' : 'px-3 py-2']"
                        exact-active-class="app-section-active"
                        :data-test="`section-${link.name}`"
                        @click="$emit('navigate')"
                    >
                        <component :is="link.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span :class="compact ? 'sr-only' : 'min-w-0 flex-1 leading-snug'">{{ t(link.label) }}</span>
                    </RouterLink>
                </li>
            </ul>
        </div>
    </div>
</template>
