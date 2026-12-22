<script setup lang="ts">
import { ChevronLeft, ChevronRight, CircleHelp, Cookie, FileText, Heart, House, Inbox, LayoutDashboard, LogIn, Menu, PanelLeftClose, PanelLeftOpen, Receipt, ReceiptText, Settings, ShieldCheck, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { startSectionMotion } from '../../js/section-motion';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import AppSectionNav, { type SectionGroup } from '@/components/AppSectionNav.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import SignInRequired from '@/components/SignInRequired.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import UserMenu from '@/components/UserMenu.vue';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

const { api, bootstrap } = useAppContext();
const { t, locale } = useI18n();
const route = useRoute();
// The verification badge (loaded for visitors) shows only on the app's public start page.
document.body.toggleAttribute('data-seal-off', true);
const session = useSessionStore();
const errorCode = ref<string | null>(null);

// The site name set in administration for this language, else the built-in one.
const brandName = computed(() => bootstrap.brand?.names[locale.value] ?? bootstrap.brand?.names[bootstrap.fallbackLocale] ?? t('app.brand'));

// The member's sections in the sidebar (a drawer on small screens). Sections behind a
// feature are hidden when it is switched off or not in the member's plan, and a group with
// none left is dropped. Add a section here and in router/index.ts.
const sectionGroups = computed<SectionGroup[]>(() => [
    { key: 'member', links: [
        { name: 'home', label: 'app.tabs.home', icon: House },
        { name: 'favorites', label: 'app.tabs.favorites', icon: Heart },
        { name: 'requests', label: 'app.tabs.requests', icon: Inbox },
        { name: 'payments', label: 'app.tabs.payments', icon: Receipt },
    ] },
].map((group) => ({ ...group, links: (group.links as Array<SectionGroup['links'][number] & { feature?: string }>).filter((link) => !link.feature || session.hasFeature(link.feature)) }))
    .filter((group) => group.links.length > 0));

/** The section open now, named on the small-screen menu button. */
const sectionLinks = computed(() => sectionGroups.value.flatMap((group) => group.links));
const sectionIndex = computed(() => sectionLinks.value.findIndex((link) => link.name === route.name));
const currentSection = computed(() => sectionLinks.value[sectionIndex.value] ?? null);
// The sections before and after this one, in the order of the menu (none outside the sections).
const previousSection = computed(() => (sectionIndex.value > 0 ? sectionLinks.value[sectionIndex.value - 1] : null));
const nextSection = computed(() => (sectionIndex.value >= 0 ? sectionLinks.value[sectionIndex.value + 1] ?? null : null));

// The sidebar can shrink to icons; remembered in this browser only.
const SIDEBAR_KEY = 'saas.sidebar.compact';
const readCompact = () => {
    try {
        return window.localStorage.getItem(SIDEBAR_KEY) === '1';
    } catch {
        return false;
    }
};
const sidebarCompact = ref(readCompact());
watch(sidebarCompact, (value) => {
    try {
        window.localStorage.setItem(SIDEBAR_KEY, value ? '1' : '0');
    } catch {
        // Storage unavailable: the choice lasts for this visit only.
    }
});
const drawerOpen = ref(false);

// The site menu, as on the website (Admin → Pages → Site menu). Without one (an older
// bootstrap), the built-in menu from the known addresses.
type MenuItem = { kind: 'link' | 'app'; key: string; url: string | null; label: string; external: boolean };
const siteMenu = computed<MenuItem[]>(() => {
    const items = bootstrap.siteMenu ?? [
        { kind: 'link' as const, key: 'home', url: bootstrap.urls.home, labels: { [locale.value]: t('app.nav.home') }, external: false },
        { kind: 'link' as const, key: 'about', url: bootstrap.urls.about ?? null, labels: { [locale.value]: t('app.nav.about') }, external: false },
        { kind: 'link' as const, key: 'blog', url: bootstrap.urls.blog ?? null, labels: { [locale.value]: t('app.nav.blog') }, external: false },
        { kind: 'link' as const, key: 'help', url: bootstrap.urls.help ?? null, labels: { [locale.value]: t('app.nav.help') }, external: false },
        { kind: 'app' as const, key: 'app', url: null, labels: { [locale.value]: t('app.nav.open_app') }, external: false },
    ];

    return items
        .filter((item) => item.kind === 'app' || Boolean(item.url))
        .map((item) => ({ ...item, label: item.labels[locale.value] ?? item.labels[bootstrap.fallbackLocale] ?? Object.values(item.labels)[0] ?? '' }));
});

const menuOpen = ref(false);
watch(() => route.fullPath, () => { menuOpen.value = false; drawerOpen.value = false; });

onMounted(() => session.load(api));
let stopSectionMotion: (() => void) | undefined;
onMounted(() => { stopSectionMotion = startSectionMotion(); });
onBeforeUnmount(() => stopSectionMotion?.());

</script>

<template>
    <div class="flex min-h-screen flex-col">
        <a href="#main" class="sr-only rounded-md bg-white font-medium text-brand-700 shadow focus:not-sr-only focus:px-4 focus:py-2 focus:absolute focus:start-4 focus:top-4 focus:z-50 focus:outline-none focus:ring-2 focus:ring-brand-500">
            {{ t('app.nav.skip') }}
        </a>

        <header class="sticky top-0 z-30 border-b border-gray-100 bg-white/90 backdrop-blur supports-[backdrop-filter]:bg-white/75">
            <nav :aria-label="t('app.nav.label')" :class="['mx-auto flex h-16 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8', session.user ? 'max-w-none' : 'max-w-7xl']">
                <a :href="bootstrap.urls.home" class="shrink-0 font-display text-xl font-bold text-brand-700">
                    <img v-if="bootstrap.brand?.logoUrl" :src="bootstrap.brand.logoUrl" :width="bootstrap.brand.logoSize?.[0]" :height="bootstrap.brand.logoSize?.[1]" :alt="brandName" class="h-8 w-auto" data-test="brand-logo">
                    <span v-else class="inline-flex items-center gap-2"><img :src="`${bootstrap.assetBase}images/logo-mark.svg`" alt="" width="32" height="32" class="h-8 w-8" aria-hidden="true">{{ brandName }}</span>
                </a>

                <div class="hidden items-center gap-1 xl:flex" data-test="site-links">
                    <template v-for="item in siteMenu" :key="item.key">
                        <RouterLink
                            v-if="item.kind === 'app'"
                            :to="{ name: 'home' }"
                            class="relative ms-1 inline-flex items-center gap-1.5 whitespace-nowrap rounded-md px-3 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50 hover:text-gray-900"
                        >
                            <LayoutDashboard class="h-4 w-4" aria-hidden="true" />{{ item.label }}
                        </RouterLink>
                        <a v-else :href="item.url ?? undefined" :target="item.external ? '_blank' : undefined" :rel="item.external ? 'noopener noreferrer' : undefined" class="relative whitespace-nowrap rounded-md px-2 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50 hover:text-gray-900">{{ item.label }}</a>
                    </template>
                </div>

                <div class="flex items-center gap-1.5 text-sm sm:gap-2">
                    <NotificationBell v-if="session.user" />
                    <ThemeSwitcher v-if="!session.user" />
                    <LocaleSwitcher :class="session.user ? 'max-sm:hidden' : ''" @error="errorCode = $event" />
                    <UserMenu v-if="session.user" />
                    <template v-else-if="session.status === 'ready'">
                        <a :href="bootstrap.urls.login" class="hidden items-center gap-1.5 rounded-md px-3 py-2 font-medium text-gray-700 hover:bg-gray-50 sm:inline-flex"><LogIn class="h-4 w-4 rtl:rotate-180" aria-hidden="true" />{{ t('app.nav.log_in') }}</a>
                        <a v-if="bootstrap.registrationOpen !== false" :href="bootstrap.urls.register" class="rounded-md bg-brand-600 px-3 py-2 font-medium text-on-primary shadow-sm hover:bg-brand-700">
                            {{ t('app.nav.register') }}
                        </a>
                    </template>
                    <button
                        type="button"
                        class="hamburger inline-flex h-9 w-9 items-center justify-center rounded-md text-gray-700 hover:bg-gray-100 xl:hidden"
                        :class="{ 'is-open': menuOpen }"
                        :aria-expanded="menuOpen"
                        aria-controls="app-site-menu"
                        data-test="app-menu-toggle"
                        @click="menuOpen = !menuOpen"
                    >
                        <span class="sr-only">{{ t('app.nav.label') }}</span>
                        <span class="hamburger-lines" aria-hidden="true"><span /><span /><span /></span>
                    </button>
                </div>
            </nav>

            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0 -translate-y-2"
                leave-active-class="transition ease-in duration-150"
                leave-to-class="opacity-0 -translate-y-2"
            >
                <div v-if="menuOpen" id="app-site-menu" class="border-t border-gray-100 bg-white xl:hidden">
                    <div class="mx-auto grid max-w-7xl gap-1 px-4 py-3 sm:px-6">
                        <template v-for="item in siteMenu" :key="item.key">
                            <RouterLink v-if="item.kind === 'app'" :to="{ name: 'home' }" class="rounded-lg px-3 py-2.5 text-base font-medium text-gray-700 hover:bg-gray-50">{{ item.label }}</RouterLink>
                            <a v-else :href="item.url ?? undefined" :target="item.external ? '_blank' : undefined" :rel="item.external ? 'noopener noreferrer' : undefined" class="rounded-lg px-3 py-2.5 text-base font-medium text-gray-700 hover:bg-gray-50">{{ item.label }}</a>
                        </template>
                        <div class="mt-2 flex items-center justify-between border-t border-gray-100 pt-3">
                            <LocaleSwitcher @error="errorCode = $event" />
                            <a v-if="!session.user" :href="bootstrap.urls.login" class="rounded-md px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-200">{{ t('app.nav.log_in') }}</a>
                        </div>
                    </div>
                </div>
            </Transition>
        </header>

        <div v-if="errorCode" role="alert" class="bg-red-50 px-4 py-2 text-center text-sm text-red-700">
            {{ t(`errors.${errorCode}`) }}
        </div>

        <!-- Small screens: one button opens the member's sections, with the previous and next section on either side of it
             (none before the first, none after the last). -->
        <div v-if="session.user" class="sticky top-16 z-20 flex items-center gap-2 border-b border-gray-100 bg-white/95 px-4 py-2 backdrop-blur lg:hidden sm:px-6">
            <RouterLink v-if="previousSection" :to="{ name: previousSection.name }" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" :aria-label="t('app.nav.previous_section', { section: t(previousSection.label) })" :title="t(previousSection.label)" data-test="previous-section">
                <ChevronLeft class="h-5 w-5 rtl:rotate-180" aria-hidden="true" />
            </RouterLink>
            <button type="button" class="flex min-w-0 flex-1 items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-gray-800 ring-1 ring-gray-200 hover:bg-gray-50" :aria-expanded="drawerOpen" aria-controls="app-sections-drawer" data-test="sections-toggle" @click="drawerOpen = true">
                <Menu class="h-4 w-4 shrink-0 text-brand-600" aria-hidden="true" />
                <span class="text-gray-500">{{ t('app.nav.sections') }}</span>
                <span v-if="currentSection" class="ms-auto truncate text-brand-700">{{ t(currentSection.label) }}</span>
            </button>
            <RouterLink v-if="nextSection" :to="{ name: nextSection.name }" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" :aria-label="t('app.nav.next_section', { section: t(nextSection.label) })" :title="t(nextSection.label)" data-test="next-section">
                <ChevronRight class="h-5 w-5 rtl:rotate-180" aria-hidden="true" />
            </RouterLink>
        </div>

        <Transition enter-active-class="transition duration-200" enter-from-class="opacity-0" leave-active-class="transition duration-150" leave-to-class="opacity-0">
            <div v-if="drawerOpen" class="fixed inset-0 z-40 bg-gray-900/40 lg:hidden" aria-hidden="true" @click="drawerOpen = false" />
        </Transition>
        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="ltr:-translate-x-full rtl:translate-x-full" leave-active-class="transition duration-150 ease-in" leave-to-class="ltr:-translate-x-full rtl:translate-x-full">
            <nav v-if="drawerOpen && session.user" id="app-sections-drawer" :aria-label="t('app.nav.sections')" class="fixed inset-y-0 start-0 z-50 w-72 max-w-[85vw] overflow-y-auto bg-white p-4 shadow-xl lg:hidden" data-test="sections-drawer" @keydown.escape="drawerOpen = false">
                <div class="mb-4 flex items-center justify-between">
                    <p class="font-display text-base font-bold text-gray-900">{{ t('app.nav.sections') }}</p>
                    <button type="button" class="rounded-lg p-1.5 text-gray-500 hover:bg-gray-100" :aria-label="t('app.nav.close')" @click="drawerOpen = false"><X class="h-5 w-5" aria-hidden="true" /></button>
                </div>
                <AppSectionNav :groups="sectionGroups" @navigate="drawerOpen = false" />
                <a :href="bootstrap.urls.account" class="mt-4 flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900" data-test="drawer-settings">
                    <Settings class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span>{{ t('app.nav.settings') }}</span>
                </a>
            </nav>
        </Transition>

        <div :class="['flex w-full flex-1', session.user ? '' : 'mx-auto max-w-6xl']">
            <!-- Desktop: the member's sections in a sidebar along the start edge, from the
                 header to the bottom of the screen; it can shrink to icons. -->
            <aside v-if="session.user" :class="['app-sidebar relative hidden shrink-0 border-e border-brand-100 transition-[width] duration-200 lg:block', sidebarCompact ? 'w-[4.5rem]' : 'w-80']" data-test="app-sidebar">
                <nav :aria-label="t('app.nav.sections')" class="app-sidebar-scroll sticky top-16 flex h-[calc(100vh-4rem)] flex-col overflow-y-auto px-3 py-6" data-test="app-tabs">
                    <AppSectionNav :groups="sectionGroups" :compact="sidebarCompact" />
                    <!-- The account settings, on the site's own /account pages. -->
                    <a :href="bootstrap.urls.account" :title="sidebarCompact ? t('app.nav.settings') : undefined" :class="['mt-4 flex items-center gap-2.5 rounded-xl text-sm font-medium text-gray-600 transition hover:bg-white/70 hover:text-gray-900', sidebarCompact ? 'justify-center p-2.5' : 'px-3 py-2']" data-test="sidebar-settings">
                        <Settings class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span :class="sidebarCompact ? 'sr-only' : 'min-w-0 flex-1 leading-snug'">{{ t('app.nav.settings') }}</span>
                    </a>
                    <button type="button" :class="['mt-auto flex items-center gap-2 rounded-xl text-xs font-bold text-brand-800 hover:bg-white/70', sidebarCompact ? 'justify-center p-2.5' : 'px-3 py-2']" :aria-pressed="sidebarCompact" :title="sidebarCompact ? t('app.nav.expand') : undefined" data-test="sidebar-compact" @click="sidebarCompact = !sidebarCompact">
                        <component :is="sidebarCompact ? PanelLeftOpen : PanelLeftClose" class="h-4 w-4 rtl:-scale-x-100" aria-hidden="true" />
                        <span :class="sidebarCompact ? 'sr-only' : ''">{{ sidebarCompact ? t('app.nav.expand') : t('app.nav.collapse') }}</span>
                    </button>
                </nav>
            </aside>

            <!-- At least a screen tall: the footer starts below the fold, so a page that loads its content does not push it down. -->
            <main id="main" data-scroll-page tabindex="-1" :class="['min-h-[calc(100svh-4rem)] w-full min-w-0 flex-1 py-8 focus:outline-none', session.user ? 'px-4 sm:px-6 lg:px-10' : 'px-4 sm:px-6']">
                <div :class="session.user ? 'mx-auto max-w-[96rem]' : ''">
                    <RouterView v-slot="{ Component }">
                        <Transition name="page" mode="out-in">
                            <!-- Keyed by route, so a page shared by two routes starts afresh on each. -->
                            <SignInRequired v-if="route.meta.auth && session.status === 'ready' && !session.user" key="sign-in-required" />
                            <component :is="Component" v-else :key="route.name" />
                        </Transition>
                    </RouterView>
                </div>
            </main>
        </div>


        <footer class="border-t border-gray-200 bg-cream">
            <nav :aria-label="t('app.nav.footer')" class="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-x-6 gap-y-3 px-4 py-5 text-sm text-gray-500 sm:px-6">
                <a v-if="bootstrap.urls.help" :href="bootstrap.urls.help" class="inline-flex items-center gap-2 hover:text-gray-900"><CircleHelp class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t('app.nav.help') }}</a>
                <a :href="bootstrap.urls.privacy" class="inline-flex items-center gap-2 hover:text-gray-900"><ShieldCheck class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t('app.nav.privacy') }}</a>
                <a :href="bootstrap.urls.terms" class="inline-flex items-center gap-2 hover:text-gray-900"><FileText class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t('app.nav.terms') }}</a>
                <a :href="bootstrap.urls.refunds" class="inline-flex items-center gap-2 hover:text-gray-900"><ReceiptText class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t('app.nav.refunds') }}</a>
                <a :href="bootstrap.urls.cookies" class="inline-flex items-center gap-2 hover:text-gray-900"><Cookie class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t('app.nav.cookies') }}</a>
            </nav>
            <p class="border-t border-gray-100 bg-white px-4 py-4 text-center text-sm text-gray-500" data-test="footer-rights">{{ t('app.footer.rights', { year: new Date().getFullYear() }) }}</p>
        </footer>
    </div>
</template>
