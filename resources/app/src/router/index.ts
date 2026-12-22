import { nextTick } from 'vue';
import { createRouter, createWebHistory, type RouterHistory } from 'vue-router';

/**
 * The website serves the app under /app (Laravel's catch-all route). A packaged
 * mobile build will pass its own history (e.g. hash-based) instead.
 */
export function createAppRouter(history: RouterHistory = createWebHistory('/app')) {
    const router = createRouter({
        history,
        routes: [
            // The member's area: an overview, the properties they keep, the requests they sent and what they paid for them.
            { path: '/', name: 'home', component: () => import('@/pages/HomePage.vue'), meta: { auth: true } },
            { path: '/favorites', name: 'favorites', component: () => import('@/pages/FavoritesPage.vue'), meta: { auth: true } },
            { path: '/requests', name: 'requests', component: () => import('@/pages/RequestsPage.vue'), meta: { auth: true } },
            { path: '/requests/:id(\\d+)', name: 'request', component: () => import('@/pages/RequestPage.vue'), props: (route) => ({ id: Number(route.params.id) }), meta: { auth: true } },
            { path: '/payments', name: 'payments', component: () => import('@/pages/PaymentsPage.vue'), meta: { auth: true } },
            // Old addresses of pages that are gone.
            { path: '/start', redirect: { name: 'home' } },
            { path: '/tasks', redirect: { name: 'home' } },
            { path: '/assistant', redirect: { name: 'home' } },
            { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/pages/NotFoundPage.vue') },
        ],
        // A new page starts at the top; changing only the filters in the address (same page) keeps the place.
        scrollBehavior: (to, from, saved) => saved ?? (to.path === from.path ? false : { top: 0 }),
    });

    // After an in-app navigation (not the first load), move focus to the new page so
    // screen readers announce it instead of staying on the link that was activated.
    router.afterEach((_to, from, failure) => {
        if (!failure && from.matched.length > 0) {
            void nextTick(() => document.getElementById('main')?.focus({ preventScroll: true }));
        }
    });

    return router;
}
