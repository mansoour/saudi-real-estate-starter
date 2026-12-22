<script setup lang="ts">
import { ArrowLeft, CalendarClock, CircleCheck, Download, FileText, MessageSquareText, Receipt } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { memberApi, type MemberRequestDetail } from '@/api/member';
import AppLoadError from '@/components/AppLoadError.vue';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/**
 * One of the member's requests in full: what they asked and the details they gave, the property,
 * the payment, and its history with the team's replies.
 */
const props = defineProps<{ id: number }>();
const { api } = useAppContext();
const { t, locale } = useI18n();
const session = useSessionStore();
const request = ref<MemberRequestDetail | null>(null);
const loadError = ref<string | null>(null);

async function load() {
    loadError.value = null;
    try {
        request.value = await memberApi(api).request(props.id);
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    }
}

watch([() => session.user, () => props.id], ([user]) => { if (user) void load(); }, { immediate: true });

const tone: Record<MemberRequestDetail['status'], string> = {
    new: 'bg-amber-100 text-amber-900',
    in_progress: 'bg-sky-100 text-sky-900',
    completed: 'bg-green-100 text-green-900',
    closed: 'bg-gray-200 text-gray-800',
    cancelled: 'bg-gray-100 text-gray-700',
};
const when = (value: string | null, withTime = false) => (value
    ? new Date(value).toLocaleString(locale.value, withTime ? { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' } : { day: 'numeric', month: 'long', year: 'numeric' })
    : '');
const preferred = computed(() => [request.value?.preferred_date ? when(request.value.preferred_date) : null, request.value?.preferred_time].filter(Boolean).join(' · '));
</script>

<template>
    <section class="app-workspace space-y-6">
        <RouterLink :to="{ name: 'requests' }" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline">
            <ArrowLeft class="h-4 w-4 rtl:rotate-180" aria-hidden="true" />{{ t('app.requests.back') }}
        </RouterLink>
        <p v-if="loadError === 'not_found'" class="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-8 text-center text-gray-600" data-test="request-not-found">{{ t('app.requests.not_found') }}</p>
        <AppLoadError v-else-if="loadError" :code="loadError" @retry="load()" />
        <div v-if="request === null && !loadError" role="status" class="h-56 animate-pulse rounded-3xl bg-gray-100"><span class="sr-only">{{ t('app.status.loading') }}</span></div>

        <template v-else-if="request">
            <header class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ request.kind_label }}</h1>
                    <p class="mt-1 text-sm text-gray-500"><span class="font-mono" dir="ltr">{{ request.reference }}</span> · {{ t('app.requests.sent_on', { date: when(request.created_at) }) }}</p>
                </div>
                <span :class="['rounded-full px-3 py-1 text-sm font-semibold', tone[request.status]]" data-test="request-status">{{ request.status_label }}</span>
            </header>

            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]">
                <div class="space-y-6">
                    <!-- What they asked for -->
                    <section class="rounded-3xl bg-white p-6 ring-1 ring-gray-200/70" aria-labelledby="request-details">
                        <h2 id="request-details" class="font-semibold text-gray-900">{{ t('app.requests.details') }}</h2>
                        <dl class="mt-4 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2" data-test="request-details">
                            <div v-if="request.property" class="sm:col-span-2">
                                <dt class="text-xs text-gray-500">{{ t('app.requests.property') }}</dt>
                                <dd class="font-medium text-gray-900"><a v-if="request.property.url" :href="request.property.url" class="text-brand-700 hover:underline">{{ request.property.title }}</a><span v-else>{{ request.property.title }}</span></dd>
                            </div>
                            <div v-if="preferred">
                                <dt class="text-xs text-gray-500">{{ t('app.requests.preferred') }}</dt>
                                <dd class="font-medium text-gray-900">{{ preferred }}</dd>
                            </div>
                            <div v-for="detail in request.details" :key="detail.label">
                                <dt class="text-xs text-gray-500">{{ detail.label }}</dt>
                                <dd class="font-medium text-gray-900" :dir="detail.ltr ? 'ltr' : undefined">{{ detail.value }}</dd>
                            </div>
                        </dl>
                        <div v-if="request.message" class="mt-5 rounded-2xl bg-gray-50 p-4 text-sm">
                            <p class="text-xs text-gray-500">{{ t('app.requests.your_message') }}</p>
                            <p class="mt-1 whitespace-pre-line text-gray-800" dir="auto">{{ request.message }}</p>
                        </div>
                        <p v-if="request.listed_property" class="mt-5 flex items-center gap-2 rounded-2xl bg-green-50 p-4 text-sm text-green-900">
                            <CircleCheck class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>{{ t('app.requests.listed_property') }}:
                                <a v-if="request.listed_property.url" :href="request.listed_property.url" class="font-semibold underline">{{ request.listed_property.title }}</a>
                                <span v-else class="font-semibold">{{ request.listed_property.title }}</span>
                            </span>
                        </p>
                    </section>

                    <!-- Updates and the team's replies, oldest first -->
                    <section class="rounded-3xl bg-white p-6 ring-1 ring-gray-200/70" aria-labelledby="request-history">
                        <h2 id="request-history" class="font-semibold text-gray-900">{{ t('app.requests.history') }}</h2>
                        <ol class="mt-5 space-y-5" data-test="request-history">
                            <li v-for="(event, index) in request.events" :key="index" class="relative flex gap-4">
                                <span class="relative flex flex-col items-center">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent">
                                        <MessageSquareText v-if="event.message" class="h-4 w-4" aria-hidden="true" />
                                        <Receipt v-else-if="['receipt_uploaded', 'mark_paid', 'refund', 'waive', 'reject_receipt'].includes(event.type)" class="h-4 w-4" aria-hidden="true" />
                                        <CalendarClock v-else class="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <span v-if="index < request.events.length - 1" class="mt-1 w-px flex-1 bg-gray-200" aria-hidden="true" />
                                </span>
                                <div class="min-w-0 pb-1">
                                    <p class="font-medium text-gray-900">{{ event.label }}</p>
                                    <p class="text-xs text-gray-500">{{ when(event.at, true) }}</p>
                                    <div v-if="event.message" class="mt-2 rounded-2xl bg-brand-50 p-3 text-sm text-gray-800">
                                        <p class="text-xs font-semibold text-brand-800">{{ t('app.requests.team_reply') }}</p>
                                        <p class="mt-1 whitespace-pre-line" dir="auto">{{ event.message }}</p>
                                    </div>
                                </div>
                            </li>
                        </ol>
                    </section>
                </div>

                <!-- The payment -->
                <aside v-if="request.payment && request.payment_details" class="rounded-3xl bg-white p-6 ring-1 ring-gray-200/70" aria-labelledby="request-payment" data-test="request-payment">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="request-payment" class="font-semibold text-gray-900">{{ t('app.requests.payment_title') }}</h2>
                        <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-700">{{ request.payment.label }}</span>
                    </div>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ request.payment_details.mode_label }}</dt><dd class="font-semibold text-gray-900">{{ request.payment_details.due }}</dd></div>
                        <div v-if="request.payment_details.total" class="flex justify-between gap-3"><dt class="text-gray-500">{{ t('app.payments.total') }}</dt><dd class="text-gray-900">{{ request.payment_details.total }}</dd></div>
                        <div v-if="request.payment_details.paid" class="flex justify-between gap-3"><dt class="text-gray-500">{{ t('app.payments.paid') }}</dt><dd class="text-gray-900">{{ request.payment_details.paid }}</dd></div>
                        <div v-if="request.payment_details.refunded" class="flex justify-between gap-3"><dt class="text-gray-500">{{ t('app.payments.refunded') }}</dt><dd class="text-red-700">{{ request.payment_details.refunded }}</dd></div>
                        <div v-if="request.payment_details.paid_into" class="flex justify-between gap-3"><dt class="text-gray-500">{{ t('app.payments.paid_into') }}</dt><dd class="text-end text-gray-900">{{ request.payment_details.paid_into }}</dd></div>
                    </dl>
                    <div v-if="request.payment_details.receipt_note" class="mt-4 rounded-2xl bg-amber-50 p-3 text-sm text-amber-900">
                        <p class="text-xs font-semibold">{{ t('app.requests.receipt_note') }}</p>
                        <p class="mt-1 whitespace-pre-line" dir="auto">{{ request.payment_details.receipt_note }}</p>
                    </div>
                    <div v-if="request.payment_details.invoice" class="mt-5 flex flex-wrap gap-2">
                        <a :href="request.payment_details.invoice.url" target="_blank" rel="noopener" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-full bg-brand-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-900" data-test="request-invoice"><FileText class="h-4 w-4 text-accent" aria-hidden="true" />{{ t('app.payments.invoice', { number: request.payment_details.invoice.number }) }}</a>
                        <a :href="request.payment_details.invoice.download" class="inline-flex items-center justify-center gap-1.5 rounded-full px-4 py-2.5 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-gray-50"><Download class="h-4 w-4" aria-hidden="true" />{{ t('app.payments.invoice_download') }}</a>
                    </div>
                    <a v-if="request.payment.url && ['pending', 'review'].includes(request.payment.status)" :href="request.payment.url" class="mt-5 flex w-full items-center justify-center rounded-full bg-brand-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-900">
                        {{ request.payment.status === 'review' ? t('app.payments.resend') : t('app.payments.pay') }}
                    </a>
                </aside>
            </div>
        </template>
    </section>
</template>
