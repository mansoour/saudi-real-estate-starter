<script setup lang="ts">
import { Eye, EyeOff } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

/** A password field with an eye button to show what was typed. Other attributes go to the input. */
defineOptions({ inheritAttrs: false });
const model = defineModel<string>({ required: true });
const { t } = useI18n();
const shown = ref(false);
</script>

<template>
    <span class="relative block">
        <input v-model="model" v-bind="$attrs" :type="shown ? 'text' : 'password'" style="padding-inline-end: 2.75rem" />
        <button
            type="button"
            class="absolute inset-y-0 end-0 flex w-10 items-center justify-center text-gray-400 hover:text-gray-700 focus:outline-none focus-visible:text-brand-700"
            :aria-label="shown ? t('app.password.hide') : t('app.password.show')"
            :title="shown ? t('app.password.hide') : t('app.password.show')"
            :aria-pressed="shown"
            data-test="password-toggle"
            @click="shown = !shown"
        >
            <EyeOff v-if="shown" class="h-[18px] w-[18px]" aria-hidden="true" />
            <Eye v-else class="h-[18px] w-[18px]" aria-hidden="true" />
        </button>
    </span>
</template>
