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
            { path: '/', name: 'home', component: () => import('@/pages/HomePage.vue') },
            { path: '/start', name: 'onboarding', component: () => import('@/pages/OnboardingPage.vue') },
            // The example feature (docs/adding-a-feature.md).
            { path: '/tasks', name: 'tasks', component: () => import('@/pages/TasksPage.vue'), meta: { auth: true } },
            { path: '/devices', name: 'devices', component: () => import('@/pages/DevicesPage.vue'), meta: { auth: true } },
            { path: '/assistant', name: 'assistant', component: () => import('@/pages/AssistantPage.vue'), meta: { auth: true } },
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
