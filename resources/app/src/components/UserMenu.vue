<script setup lang="ts">
import { Bell, ChevronDown, Handshake, Heart, Inbox, LayoutDashboard, LogOut, Moon, Receipt, Settings, Shield } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { applyTheme, isDark, themeSwitchable } from '../../../js/theme';

/** The signed-in member's menu: their pages, account, administration and sign out. */
const { bootstrap } = useAppContext();
const { t } = useI18n();
const session = useSessionStore();
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const switchable = themeSwitchable();
const dark = ref(isDark());
const syncDark = () => {
    dark.value = isDark();
};

function toggleDark() {
    applyTheme(dark.value ? 'light' : 'dark');
}

const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

function onDocumentClick(event: MouseEvent) {
    if (root.value && !root.value.contains(event.target as Node)) {
        open.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    window.addEventListener('themechange', syncDark);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
    window.removeEventListener('themechange', syncDark);
});
</script>

<template>
    <div v-if="session.user" ref="root" class="relative" data-test="user-menu" @keydown.escape="open = false">
        <button
            type="button"
            :class="['user-menu-trigger group flex items-center gap-2.5 rounded-full bg-white py-1 pe-1 ps-1 text-start shadow-sm ring-1 ring-gray-200 transition hover:-translate-y-px hover:shadow-md hover:ring-brand-300', open && 'shadow-md ring-brand-400']"
            :aria-expanded="open"
            aria-haspopup="true"
            data-test="user-menu-button"
            @click="open = !open"
        >
            <span class="relative shrink-0">
                <img v-if="session.user.avatar_url" :src="session.user.avatar_url" alt="" class="user-menu-avatar h-8 w-8 rounded-full object-cover ring-2 ring-accent ring-offset-1" data-test="user-menu-photo" />
                <span v-else class="user-menu-avatar flex h-8 w-8 items-center justify-center rounded-full bg-brand-800 text-xs font-bold uppercase text-accent ring-2 ring-accent ring-offset-1" aria-hidden="true">{{ session.user.name.charAt(0) }}</span>
                <span class="absolute -bottom-0.5 -end-0.5 h-2.5 w-2.5 rounded-full bg-brand-500 ring-2 ring-white" aria-hidden="true" />
            </span>
            <span class="hidden min-w-0 leading-tight sm:block">
                <span class="block max-w-[8rem] truncate text-sm font-semibold text-gray-900">{{ session.user.name.split(' ')[0] }}</span>
            </span>
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-50 text-gray-500 transition group-hover:bg-brand-50 group-hover:text-brand-700">
                <ChevronDown :class="['h-4 w-4 transition-transform duration-200', open && 'rotate-180']" aria-hidden="true" />
            </span>
        </button>

        <Transition leave-active-class="transition ease-in duration-100" leave-to-class="opacity-0 -translate-y-1">
            <div v-if="open" class="user-menu-panel absolute end-0 z-40 mt-2 w-72 space-y-2 rounded-3xl border border-gray-200 bg-white p-2 user-menu-shadow" role="menu" @click="open = false">
                <div class="flex items-center gap-3 px-2 pb-1 pt-2">
                    <img v-if="session.user.avatar_url" :src="session.user.avatar_url" alt="" class="user-menu-avatar h-10 w-10 shrink-0 rounded-full object-cover ring-2 ring-accent ring-offset-2" />
                    <span v-else class="user-menu-avatar flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-800 text-sm font-bold uppercase text-accent ring-2 ring-accent ring-offset-2" aria-hidden="true">{{ session.user.name.charAt(0) }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-gray-900">{{ session.user.name }}</p>
                        <p class="truncate text-start text-xs text-gray-500"><bdi dir="ltr">{{ session.user.email }}</bdi></p>
                    </div>
                </div>
                <div class="user-menu-group">
                    <RouterLink :to="{ name: 'home' }" role="menuitem" class="user-menu-item"><LayoutDashboard aria-hidden="true" />{{ t('app.user_menu.dashboard') }}</RouterLink>
                    <RouterLink :to="{ name: 'favorites' }" role="menuitem" class="user-menu-item"><Heart aria-hidden="true" />{{ t('app.user_menu.favorites') }}</RouterLink>
                    <RouterLink :to="{ name: 'requests' }" role="menuitem" class="user-menu-item"><Inbox aria-hidden="true" />{{ t('app.user_menu.requests') }}</RouterLink>
                    <RouterLink :to="{ name: 'payments' }" role="menuitem" class="user-menu-item"><Receipt aria-hidden="true" />{{ t('app.user_menu.payments') }}</RouterLink>
                    <a :href="bootstrap.urls.notifications ?? '/notifications'" role="menuitem" class="user-menu-item"><Bell aria-hidden="true" />{{ t('app.user_menu.notifications') }}</a>
                </div>
                <div class="user-menu-group">
                    <a :href="bootstrap.urls.account" role="menuitem" class="user-menu-item"><Settings aria-hidden="true" />{{ t('app.user_menu.account') }}</a>
                    <a v-if="bootstrap.urls.partners" :href="bootstrap.urls.partners" role="menuitem" class="user-menu-item" data-test="menu-partners"><Handshake aria-hidden="true" />{{ t('app.user_menu.partners') }}</a>
                    <a v-if="session.user.capabilities.access_admin" :href="bootstrap.urls.admin" role="menuitem" class="user-menu-item"><Shield aria-hidden="true" />{{ t('app.user_menu.admin') }}</a>
                </div>
                <div class="user-menu-group sm:hidden" data-test="user-menu-locale" @click.stop>
                    <LocaleSwitcher class="user-menu-locale" />
                </div>
                <div v-if="switchable" class="user-menu-group">
                    <button type="button" role="menuitemcheckbox" :aria-checked="dark" class="user-menu-item" data-test="user-menu-dark-mode" @click.stop="toggleDark">
                        <Moon aria-hidden="true" />
                        <span class="flex-1">{{ t('app.user_menu.dark_mode') }}</span>
                        <span :class="['relative h-5 w-9 rounded-full transition', dark ? 'bg-brand-700' : 'bg-gray-300']" aria-hidden="true"><span :class="['absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all', dark ? 'start-[1.125rem]' : 'start-0.5']" /></span>
                    </button>
                </div>
                <form method="POST" :action="bootstrap.urls.logout">
                    <input type="hidden" name="_token" :value="csrf">
                    <button type="submit" role="menuitem" class="user-menu-sign-out flex w-full items-center gap-2.5 rounded-2xl bg-red-50 px-3.5 py-2.5 text-start text-sm font-medium text-red-600 transition hover:bg-red-100"><LogOut class="h-[1.125rem] w-[1.125rem] rtl:rotate-180" aria-hidden="true" />{{ t('app.user_menu.log_out') }}</button>
                </form>
            </div>
        </Transition>
    </div>
</template>
