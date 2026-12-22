<script setup lang="ts">
import { useI18n } from 'vue-i18n';

/** The loader pages show while their content loads: the animated site logo (the same as the site preloader). */
withDefaults(defineProps<{ small?: boolean; label?: string }>(), { small: false, label: undefined });
const { t } = useI18n();
// Served from public/ as it is (the file carries its own animation), not bundled.
// The version makes browsers fetch a new loader when it changes.
const logo = '/images/logo-loader.svg?v=3';
</script>

<template>
    <div :class="['flex flex-col items-center justify-center gap-4', small ? 'py-6' : 'py-16']" role="status" data-test="app-loader">
        <span :class="['logo-loader', small && 'is-small']"><img :src="logo" alt="" class="logo-loader-svg" width="210" height="82" /></span>
        <span class="loader-caption">{{ label ?? t('app.status.loading') }}</span>
    </div>
</template>
