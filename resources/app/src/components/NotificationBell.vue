<script setup lang="ts">
import { Bell } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { useAppContext } from '@/context';

interface NotificationItem {
    id: string;
    type: string;
    title: string;
    body: string;
    url: string | null;
    read: boolean;
    created_at: string;
    ago: string;
}

interface NotificationList {
    data: NotificationItem[];
    meta: { unread_count: number; all_url: string };
}

/**
 * Polls the unread count while the page is open; text comes from the server in the current language.
 * Each page opened in the app is sent along, so the notifications pointing at it are read.
 */
const POLL_MS = 60_000;

const { api } = useAppContext();
const { t, locale } = useI18n();
const route = useRoute();
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const items = ref<NotificationItem[]>([]);
const unread = ref(0);
const allUrl = ref('/notifications');
let timer: ReturnType<typeof setInterval> | undefined;

async function load() {
    try {
        const list = await api.get<NotificationList>(`/notifications?seen=${encodeURIComponent(window.location.pathname)}`);
        items.value = list.data;
        unread.value = list.meta.unread_count;
        allUrl.value = list.meta.all_url;
    } catch {
        // The bell stays as it was; the next poll tries again.
    }
}

async function openItem(item: NotificationItem) {
    if (!item.read) {
        await api.post(`/notifications/${item.id}/read`).catch(() => undefined);
    }

    window.location.href = item.url ?? allUrl.value;
}

async function readAll() {
    await api.post('/notifications/read-all').catch(() => undefined);
    await load();
}

/** A click anywhere outside the bell and its list closes the list, as the user menu does. */
function onDocumentClick(event: MouseEvent) {
    if (root.value && !root.value.contains(event.target as Node)) {
        open.value = false;
    }
}

function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        open.value = false;
    }
}

onMounted(() => {
    void load();
    timer = setInterval(() => void load(), POLL_MS);
    window.addEventListener('keydown', onKey);
    document.addEventListener('click', onDocumentClick);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('click', onDocumentClick);
});
watch(locale, () => void load());
watch(() => route.path, () => void load());
</script>

<template>
    <div ref="root" class="relative" data-test="notification-bell">
        <button
            type="button"
            class="relative inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :aria-expanded="open"
            aria-haspopup="true"
            :aria-label="unread > 0 ? t('notifications.bell.label', { count: unread }, unread) : t('notifications.title')"
            @click="open = !open"
        >
            <Bell class="h-5 w-5" aria-hidden="true" />
            <span
                v-if="unread > 0"
                data-test="unread-count"
                class="absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-none text-white"
            >{{ unread > 99 ? '99+' : unread }}</span>
        </button>

        <div v-if="open" class="absolute end-0 z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg max-sm:fixed max-sm:inset-x-3 max-sm:top-16 max-sm:mt-0 max-sm:w-auto max-sm:max-w-none">
            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-2">
                <p class="text-sm font-semibold text-gray-900">{{ t('notifications.title') }}</p>
                <button v-if="unread > 0" type="button" class="text-xs font-medium text-brand-700 hover:underline" @click="readAll">
                    {{ t('notifications.mark_all_read') }}
                </button>
            </div>
            <ul class="max-h-96 divide-y divide-gray-100 overflow-y-auto">
                <li v-for="item in items" :key="item.id">
                    <button type="button" class="flex w-full flex-col px-4 py-3 text-start hover:bg-gray-50" :class="{ 'bg-brand-50/60': !item.read }" @click="openItem(item)">
                        <span class="truncate text-sm font-medium text-gray-900">{{ item.title }}</span>
                        <span class="line-clamp-2 text-xs text-gray-600">{{ item.body }}</span>
                        <span class="mt-1 text-[11px] text-gray-500">{{ item.ago }}</span>
                    </button>
                </li>
                <li v-if="items.length === 0" class="px-4 py-6 text-center text-sm text-gray-500">{{ t('notifications.empty') }}</li>
            </ul>
            <a :href="allUrl" class="block border-t border-gray-100 px-4 py-2 text-center text-sm font-medium text-brand-700 hover:bg-gray-50">{{ t('notifications.see_all') }}</a>
        </div>
    </div>
</template>
