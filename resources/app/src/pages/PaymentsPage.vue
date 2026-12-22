<script setup lang="ts">
import { Download, FileText } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { memberApi, type MemberPayment } from '@/api/member';
import AppLoadError from '@/components/AppLoadError.vue';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/** What the member paid or owes for their requests (deposits, fees, refunds), with the way to pay one still open. */
const { api } = useAppContext();
const { t, locale } = useI18n();
const session = useSessionStore();
const payments = ref<MemberPayment[] | null>(null);
const page = ref(1);
const lastPage = ref(1);
const loadError = ref<string | null>(null);

async function load(next = 1) {
    loadError.value = null;
    try {
        const result = await memberApi(api).payments(next);
        payments.value = next === 1 ? result.data : [...(payments.value ?? []), ...result.data];
        page.value = result.meta.current_page;
        lastPage.value = result.meta.last_page;
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    }
}

watch(() => session.user, (user) => { if (user) void load(); }, { immediate: true });

const tone: Record<MemberPayment['status'], string> = {
    pending: 'bg-amber-100 text-amber-900',
    review: 'bg-sky-100 text-sky-900',
    paid: 'bg-green-100 text-green-900',
    waived: 'bg-gray-100 text-gray-700',
    refunded: 'bg-red-50 text-red-800',
    partly_refunded: 'bg-red-50 text-red-800',
};
const date = (value: string | null) => (value ? new Date(value).toLocaleDateString(locale.value, { day: 'numeric', month: 'long', year: 'numeric' }) : '');
</script>

<template>
    <section class="app-workspace space-y-6">
        <div>
            <h1 class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ t('app.tabs.payments') }}</h1>
            <p class="mt-1 text-gray-600">{{ t('app.payments.intro') }}</p>
        </div>
        <AppLoadError v-if="loadError" :code="loadError" @retry="load()" />
        <div v-if="payments === null && !loadError" role="status" class="h-40 animate-pulse rounded-3xl bg-gray-100"><span class="sr-only">{{ t('app.status.loading') }}</span></div>
        <template v-else-if="payments">
            <ul v-if="payments.length" class="space-y-3" data-test="payments">
                <li v-for="payment in payments" :key="payment.id" class="rounded-3xl bg-white p-5 ring-1 ring-gray-200/70">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-900">{{ payment.kind_label }} <span class="font-normal text-gray-500" dir="ltr">· {{ payment.reference }}</span></p>
                            <p class="mt-0.5 text-xs text-gray-500">{{ t('app.payments.sent_on', { date: date(payment.created_at) }) }}</p>
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="tone[payment.status]">{{ payment.status_label }}</span>
                    </div>
                    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-4">
                        <div><dt class="text-xs text-gray-500">{{ payment.mode_label }}</dt><dd class="font-semibold text-gray-900">{{ payment.due }}</dd></div>
                        <div v-if="payment.total"><dt class="text-xs text-gray-500">{{ t('app.payments.total') }}</dt><dd class="text-gray-900">{{ payment.total }}</dd></div>
                        <div v-if="payment.paid"><dt class="text-xs text-gray-500">{{ t('app.payments.paid') }}</dt><dd class="text-gray-900">{{ payment.paid }}<span v-if="payment.paid_at" class="block text-xs text-gray-500">{{ date(payment.paid_at) }}</span></dd></div>
                        <div v-if="payment.refunded"><dt class="text-xs text-gray-500">{{ t('app.payments.refunded') }}</dt><dd class="text-red-700">{{ payment.refunded }}</dd></div>
                        <div v-if="payment.paid_into"><dt class="text-xs text-gray-500">{{ t('app.payments.paid_into') }}</dt><dd class="text-gray-900">{{ payment.paid_into }}</dd></div>
                    </dl>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a v-if="payment.url" :href="payment.url" class="inline-flex items-center rounded-full bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="payment-open">
                            {{ payment.status === 'review' ? t('app.payments.resend') : t('app.payments.pay') }}
                        </a>
                        <a v-if="payment.invoice" :href="payment.invoice.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-full bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="payment-invoice"><FileText class="h-4 w-4 text-accent" aria-hidden="true" />{{ t('app.payments.invoice', { number: payment.invoice.number }) }}</a>
                        <a v-if="payment.invoice" :href="payment.invoice.download" class="inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-gray-50"><Download class="h-4 w-4" aria-hidden="true" />{{ t('app.payments.invoice_download') }}</a>
                        <RouterLink :to="{ name: 'request', params: { id: payment.id } }" class="inline-flex items-center rounded-full px-4 py-2 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-gray-50" data-test="payment-request">{{ t('app.payments.view_request') }}</RouterLink>
                    </div>
                </li>
            </ul>
            <p v-else class="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-8 text-center text-gray-600" data-test="no-payments">{{ t('app.payments.empty') }}</p>
            <div v-if="page < lastPage" class="text-center">
                <button type="button" class="rounded-full px-5 py-2 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-white" @click="load(page + 1)">{{ t('app.more') }}</button>
            </div>
        </template>
    </section>
</template>
