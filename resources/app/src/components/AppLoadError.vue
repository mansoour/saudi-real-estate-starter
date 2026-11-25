<script setup lang="ts">
import { MailCheck, RefreshCw, TriangleAlert } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/**
 * A page that could not load. An unverified email gets its own notice, with the link sent
 * again on request; anything else says what went wrong, with an optional "try again".
 */
withDefaults(defineProps<{ code: string | null; retry?: boolean }>(), { retry: true });
defineEmits<{ retry: [] }>();
const { t } = useI18n();
const { api } = useAppContext();
const session = useSessionStore();

const sending = ref(false);
const outcome = ref<'sent' | 'verified' | null>(null);
const sendError = ref<string | null>(null);

async function resend(): Promise<void> {
    sending.value = true;
    sendError.value = null;
    try {
        const response = await api.post<{ data: { sent: boolean; verified: boolean } }>('/me/verification-email');
        outcome.value = response.data.verified ? 'verified' : 'sent';
    } catch (e) {
        sendError.value = e instanceof ApiError ? e.code : 'server_error';
    } finally {
        sending.value = false;
    }
}

function reload(): void {
    window.location.reload();
}
</script>

<template>
    <div v-if="code === 'email_unverified'" role="alert" class="rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-200 sm:p-6" data-test="verify-email-notice">
        <div class="flex gap-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-800"><MailCheck class="h-5 w-5" aria-hidden="true" /></span>
            <div class="min-w-0 flex-1">
                <p class="font-display font-bold text-gray-900">{{ t('app.verify_notice.title') }}</p>
                <p class="mt-1 text-sm leading-relaxed text-gray-700">{{ t('app.verify_notice.text', { email: session.user?.email ?? '' }) }}</p>
                <p v-if="outcome" role="status" class="mt-3 rounded-xl bg-white px-3 py-2 text-sm font-medium text-green-800 ring-1 ring-brand-300" data-test="verify-email-outcome">
                    {{ outcome === 'sent' ? t('app.verify_notice.sent', { email: session.user?.email ?? '' }) : t('app.verify_notice.verified') }}
                </p>
                <p v-if="sendError" role="alert" class="mt-3 text-sm text-red-700">{{ t(`errors.${sendError}`) }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button v-if="outcome !== 'verified'" type="button" class="app-btn" :disabled="sending" data-test="verify-email-resend" @click="resend">{{ t('app.verify_notice.resend') }}</button>
                    <button type="button" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-white" @click="reload">
                        <RefreshCw class="h-4 w-4" aria-hidden="true" />{{ t('app.verify_notice.reload') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div v-else-if="code" role="alert" class="flex flex-wrap items-center gap-3 rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-100" data-test="load-error">
        <TriangleAlert class="h-5 w-5 shrink-0" aria-hidden="true" />
        <p class="min-w-0 flex-1">
            <slot>{{ t(`errors.${code}`) }}</slot>
        </p>
        <button v-if="retry" type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 font-semibold text-red-800 ring-1 ring-red-200 hover:bg-red-100" @click="$emit('retry')">
            <RefreshCw class="h-4 w-4" aria-hidden="true" />{{ t('app.status.retry') }}
        </button>
    </div>
</template>
