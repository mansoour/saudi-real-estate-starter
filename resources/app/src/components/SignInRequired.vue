<script setup lang="ts">
import { LockKeyhole, LogIn, UserPlus } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { useAppContext } from '@/context';

/** Shown in place of a member's page to a visitor: what the page is for, and how to get in. */
const { bootstrap } = useAppContext();
const { t } = useI18n();
/** After signing in, the member comes back to this page (the login page accepts app addresses only). */
const returnTo = typeof window !== 'undefined' ? window.location.pathname : '';
const withReturn = (url: string) => (returnTo.startsWith('/app') ? `${url}${url.includes('?') ? '&' : '?'}return=${encodeURIComponent(returnTo)}` : url);
</script>

<template>
    <section class="mx-auto max-w-xl py-10 text-center" data-test="sign-in-required">
        <div class="relative overflow-hidden rounded-3xl bg-primary px-6 py-10 text-on-primary shadow-lg sm:px-10">
            <div class="pointer-events-none absolute -end-16 -top-16 h-48 w-48 rounded-full bg-accent/25 blur-2xl" aria-hidden="true" />
            <span class="relative mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-accent text-on-accent shadow-sm">
                <LockKeyhole class="h-8 w-8" aria-hidden="true" />
            </span>
            <h1 class="relative mt-5 font-display text-2xl font-bold sm:text-3xl">{{ t('app.sign_in_required.title') }}</h1>
            <p class="relative mx-auto mt-3 max-w-md leading-relaxed text-on-primary/85">{{ t('app.sign_in_required.body') }}</p>
            <div class="relative mt-7 flex flex-wrap justify-center gap-3">
                <a :href="withReturn(bootstrap.urls.login)" class="inline-flex items-center gap-2 rounded-xl bg-accent px-5 py-3 text-sm font-bold text-on-accent shadow-sm hover:brightness-95" data-test="sign-in-required-login">
                    <LogIn class="h-4 w-4 rtl:rotate-180" aria-hidden="true" />{{ t('app.nav.log_in') }}
                </a>
                <a v-if="bootstrap.registrationOpen !== false" :href="bootstrap.urls.register" class="inline-flex items-center gap-2 rounded-xl border border-white/30 px-5 py-3 text-sm font-semibold hover:bg-white/10">
                    <UserPlus class="h-4 w-4" aria-hidden="true" />{{ t('app.nav.register') }}
                </a>
            </div>
        </div>
        <p class="mt-5 text-sm text-gray-600">
            {{ t('app.sign_in_required.meanwhile') }}
            <RouterLink :to="{ name: 'onboarding' }" class="font-semibold text-brand-700 underline">{{ t('app.sign_in_required.browse') }}</RouterLink>
        </p>
    </section>
</template>
