<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useSessionStore } from '@/stores/session';

/**
 * A message shown once, as a dialog over the page: the member reads it, presses
 * "Got it" and it does not come back on this browser for this account.
 */
const props = defineProps<{ name: string }>();
const { t } = useI18n();
const session = useSessionStore();

const storageKey = () => `saas.seen.${props.name}.${session.user?.id ?? 'guest'}`;
const open = ref(false);
const button = ref<HTMLButtonElement | null>(null);

function seen(): boolean {
    try {
        return window.localStorage.getItem(storageKey()) === '1';
    } catch {
        return false;
    }
}

function dismiss() {
    try {
        window.localStorage.setItem(storageKey(), '1');
    } catch {
        // Storage unavailable: it closes now and may show again next visit.
    }
    open.value = false;
}

onMounted(async () => {
    if (!seen()) {
        open.value = true;
        await nextTick();
        button.value?.focus();
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="opacity-0" leave-active-class="transition duration-150 ease-in" leave-to-class="opacity-0">
            <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" :data-test="`once-dialog-${name}`" @keydown.escape="dismiss">
                <div class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-3xl shadow-2xl">
                    <slot />
                    <div class="flex justify-end rounded-b-3xl bg-surface px-5 pb-5 sm:px-6">
                        <button ref="button" type="button" class="app-btn !px-8" data-test="once-dialog-ok" @click="dismiss">{{ t('app.once_dialog.ok') }}</button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
