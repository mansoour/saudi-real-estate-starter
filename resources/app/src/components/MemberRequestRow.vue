<script setup lang="ts">
import { ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { MemberRequest } from '@/api/member';

/** One of the member's requests: what it is, its number, when, and where it stands. */
const props = defineProps<{ request: MemberRequest }>();
const { t, locale } = useI18n();
const tone: Record<MemberRequest['status'], string> = {
    new: 'bg-amber-100 text-amber-900',
    in_progress: 'bg-sky-100 text-sky-900',
    completed: 'bg-green-100 text-green-900',
    closed: 'bg-gray-200 text-gray-800',
    cancelled: 'bg-gray-100 text-gray-700',
};
const sent = computed(() => (props.request.created_at ? new Date(props.request.created_at).toLocaleDateString(locale.value, { day: 'numeric', month: 'short', year: 'numeric' }) : ''));
</script>

<template>
    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4" data-test="member-request">
        <div class="min-w-0">
            <p class="font-semibold text-gray-900">{{ request.kind_label }} <span class="ms-1 font-mono text-xs font-normal text-gray-400" dir="ltr">{{ request.reference }}</span></p>
            <p class="mt-0.5 text-sm text-gray-600">
                <a v-if="request.property?.url" :href="request.property.url" class="text-brand-700 hover:underline">{{ request.property.title }}</a>
                <span v-else-if="request.property">{{ request.property.title }}</span>
                <span v-else-if="request.summary">{{ request.summary }}</span>
            </p>
            <p class="mt-0.5 text-xs text-gray-500">{{ t('app.requests.sent_on', { date: sent }) }}</p>
            <p v-if="request.payment" class="mt-1 text-xs text-gray-600" data-test="member-request-payment">
                {{ request.payment.amount }} · {{ request.payment.label }}
                <a v-if="request.payment.status === 'pending' && request.payment.url" :href="request.payment.url" class="ms-1 font-semibold text-brand-700 hover:underline">{{ t('app.requests.payment') }}</a>
            </p>
        </div>
        <div class="flex items-center gap-3">
            <span :class="['rounded-full px-2.5 py-1 text-xs font-semibold', tone[request.status]]">{{ request.status_label }}</span>
            <RouterLink :to="{ name: 'request', params: { id: request.id } }" class="inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-sm font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-gray-50" data-test="member-request-view">
                {{ t('app.requests.view') }}<ChevronRight class="h-4 w-4 rtl:rotate-180" aria-hidden="true" />
            </RouterLink>
        </div>
    </li>
</template>
