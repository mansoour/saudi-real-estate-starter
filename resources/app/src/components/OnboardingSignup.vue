<script setup lang="ts">
import PasswordInput from '@/components/PasswordInput.vue';
import { Gift } from 'lucide-vue-next';
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import SocialButtons from '@/components/SocialButtons.vue';
import { useAppContext } from '@/context';

/**
 * Sign-up at the end of onboarding, without leaving the page: the same account form as
 * the sign-up page (terms required, news and offers optional, reCAPTCHA when switched on).
 * On success the page imports the visitor's answers into the new account.
 */
const emit = defineEmits<{ created: [] }>();
const { bootstrap } = useAppContext();
const { t } = useI18n();

const form = reactive({ name: '', email: '', password: '', password_confirmation: '', terms: false, marketing: false });
const errors = ref<Record<string, string[]>>({});
const general = ref<string | null>(null);
const busy = ref(false);

declare global {
    interface Window {
        grecaptcha?: { ready: (callback: () => void) => void; execute: (key: string, options: { action: string }) => Promise<string> };
    }
}

/** A reCAPTCHA v3 token for "register", loading Google's script the first time. */
async function recaptchaToken(): Promise<string | null> {
    const key = bootstrap.recaptchaRegister;
    if (!key) return null;

    if (!window.grecaptcha) {
        await new Promise<void>((resolve, reject) => {
            const script = document.createElement('script');
            script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(key)}`;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('recaptcha'));
            document.head.appendChild(script);
        });
    }

    return new Promise((resolve) => window.grecaptcha!.ready(() => void window.grecaptcha!.execute(key, { action: 'register' }).then(resolve, () => resolve(null))));
}

function xsrf(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]!) : '';
}

async function submit() {
    busy.value = true;
    errors.value = {};
    general.value = null;

    try {
        const response = await fetch(bootstrap.urls.register, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ ...form, terms: form.terms ? 1 : 0, marketing: form.marketing ? 1 : 0, recaptcha_token: await recaptchaToken() }),
        });

        if (response.ok) {
            emit('created');
            return;
        }

        const body = (await response.json().catch(() => ({}))) as { errors?: Record<string, string[]>; message?: string; error?: { message?: string } };
        errors.value = body.errors ?? {};
        general.value = body.errors ? null : body.error?.message ?? t('errors.server_error');
    } catch {
        general.value = t('errors.server_error');
    } finally {
        busy.value = false;
    }
}

const control = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500';
</script>

<template>
    <form id="onboarding-signup" class="space-y-4 rounded-3xl border border-brand-200 bg-surface p-6 shadow-sm" data-test="onboarding-signup" @submit.prevent.stop="submit">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">{{ t('app.onboarding.signup.title') }}</h2>
            <p class="text-sm text-gray-600">{{ t('app.onboarding.signup.intro') }}</p>
        </div>
        <!-- Or in one tap with Google / Apple, coming back here to save the answers. -->
        <SocialButtons return-to="/app/start" stacked />

        <p v-if="general" role="alert" class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ general }}</p>

        <div class="grid gap-3 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="su-name" class="block text-sm font-medium text-gray-700">{{ t('app.onboarding.signup.name') }}</label>
                <input id="su-name" v-model.trim="form.name" type="text" required maxlength="255" autocomplete="name" :class="control" />
                <p v-if="errors.name" class="mt-1 text-xs text-red-600">{{ errors.name[0] }}</p>
            </div>
            <div class="sm:col-span-2">
                <label for="su-email" class="block text-sm font-medium text-gray-700">{{ t('app.onboarding.signup.email') }}</label>
                <input id="su-email" v-model.trim="form.email" type="email" required autocomplete="email" dir="ltr" :class="control" />
                <p v-if="errors.email" class="mt-1 text-xs text-red-600">{{ errors.email[0] }}</p>
            </div>
            <div>
                <label for="su-password" class="block text-sm font-medium text-gray-700">{{ t('app.onboarding.signup.password') }}</label>
                <PasswordInput id="su-password" v-model="form.password" required autocomplete="new-password" :class="control" />
                <p v-if="errors.password" class="mt-1 text-xs text-red-600">{{ errors.password[0] }}</p>
            </div>
            <div>
                <label for="su-password2" class="block text-sm font-medium text-gray-700">{{ t('app.onboarding.signup.password_confirmation') }}</label>
                <PasswordInput id="su-password2" v-model="form.password_confirmation" required autocomplete="new-password" :class="control" />
            </div>
        </div>

        <div class="space-y-2 text-sm">
            <label class="flex items-start gap-2 text-gray-700">
                <input v-model="form.terms" type="checkbox" required class="mt-0.5 rounded border-gray-300 text-brand-600" data-test="signup-terms" />
                <span>
                    {{ t('app.onboarding.signup.agree') }}
                    <a :href="bootstrap.urls.terms" target="_blank" class="text-brand-700 underline">{{ t('app.onboarding.signup.terms') }}</a>
                    {{ t('app.onboarding.signup.and') }}
                    <a :href="bootstrap.urls.privacy" target="_blank" class="text-brand-700 underline">{{ t('app.onboarding.signup.privacy') }}</a>
                </span>
            </label>
            <p v-if="errors.terms" class="text-xs text-red-600">{{ errors.terms[0] }}</p>
            <label class="flex items-start gap-2 text-gray-700">
                <input v-model="form.marketing" type="checkbox" class="mt-0.5 rounded border-gray-300 text-brand-600" />
                <span>{{ t('app.onboarding.signup.marketing') }}</span>
            </label>
            <p v-if="errors.recaptcha_token" class="text-xs text-red-600">{{ errors.recaptcha_token[0] }}</p>
        </div>

        <!-- The free plan's trial from sign-up (Settings → Trials). -->
        <p v-if="bootstrap.freeTrial" class="flex items-start gap-2 rounded-xl bg-brand-50 px-3 py-2.5 text-sm text-gray-800 ring-1 ring-brand-300" data-test="signup-trial">
            <Gift class="mt-0.5 h-4 w-4 shrink-0 text-brand-700" aria-hidden="true" />{{ t('app.onboarding.signup.trial', { days: bootstrap.freeTrialDays ?? 0 }) }}
        </p>

        <button type="submit" :disabled="busy" class="w-full rounded-md bg-brand-600 px-5 py-2.5 font-medium text-on-primary hover:bg-brand-700 disabled:opacity-50" data-test="signup-submit">
            {{ busy ? t('app.onboarding.saving') : t('app.onboarding.signup.submit') }}
        </button>
    </form>
</template>
