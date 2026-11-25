<script setup lang="ts">
import { Monitor, Moon, Sun } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { applyTheme, currentTheme, isDark, themeSwitchable, type ThemeChoice } from '../../../js/theme';

const { t } = useI18n();
const switchable = themeSwitchable();
const choice = ref<ThemeChoice>(currentTheme());
const dark = ref(isDark());
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const options = [
    { value: 'light' as const, icon: Sun },
    { value: 'dark' as const, icon: Moon },
    { value: 'system' as const, icon: Monitor },
];

const sync = () => {
    choice.value = currentTheme();
    dark.value = isDark();
};

function choose(value: ThemeChoice) {
    applyTheme(value);
    open.value = false;
}

function onDocumentClick(event: MouseEvent) {
    if (root.value && !root.value.contains(event.target as Node)) {
        open.value = false;
    }
}

onMounted(() => {
    window.addEventListener('themechange', sync);
    document.addEventListener('click', onDocumentClick);
});
onBeforeUnmount(() => {
    window.removeEventListener('themechange', sync);
    document.removeEventListener('click', onDocumentClick);
});
</script>

<template>
    <div v-if="switchable" ref="root" class="relative" data-test="theme-switcher" @keydown.escape="open = false">
        <button
            type="button"
            aria-haspopup="true"
            :aria-expanded="open"
            :aria-label="t('app.theme.label')"
            class="inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            @click="open = !open"
        >
            <Moon v-if="dark" class="h-5 w-5" aria-hidden="true" />
            <Sun v-else class="h-5 w-5" aria-hidden="true" />
        </button>
        <div v-if="open" role="menu" :aria-label="t('app.theme.label')" class="absolute end-0 z-40 mt-2 w-44 overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                role="menuitemradio"
                :aria-checked="choice === option.value"
                class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm text-gray-700 hover:bg-gray-50"
                :class="{ 'font-semibold text-brand-700': choice === option.value }"
                @click="choose(option.value)"
            >
                <component :is="option.icon" class="h-4 w-4" aria-hidden="true" />
                {{ t(`app.theme.${option.value}`) }}
            </button>
        </div>
    </div>
</template>
