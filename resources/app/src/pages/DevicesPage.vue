<script setup lang="ts">
import { CalendarPlus, Chrome, ChevronDown, CircleCheck, Clock3, ClipboardPaste, Hourglass, Laptop, Link2, MousePointerClick, Puzzle, Unlink } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';
import AppLoadError from '@/components/AppLoadError.vue';
import AppPageHeading from '@/components/AppPageHeading.vue';
import AppPanel from '@/components/AppPanel.vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { devicesApi, type ConnectedDevice } from '@/api/devices';
import { useLocalized } from '@/composables/useLocalized';
import { useAppContext } from '@/context';

const { api, bootstrap } = useAppContext();
const client = devicesApi(api);
const { t } = useI18n();
const { date } = useLocalized();

const devices = ref<ConnectedDevice[]>([]);
const status = ref<'loading' | 'ready' | 'error'>('loading');
const loadError = ref('server_error');

const code = ref('');
const confirmed = ref(false);
const connecting = ref(false);
const connectError = ref<string | null>(null);
const connected = ref(false);

async function load() {
    try {
        devices.value = await client.list();
        status.value = 'ready';
        // Linking or unlinking changes this step's progress in the heading and the sidebar.
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
        status.value = 'error';
    }
}

async function connect() {
    connectError.value = null;
    connected.value = false;
    connecting.value = true;

    try {
        await client.approvePairing(code.value);
        connected.value = true;
        addingAnother.value = false;
        code.value = '';
        confirmed.value = false;
        await load();
    } catch (error) {
        connectError.value = error instanceof ApiError ? error.code : 'server_error';
    } finally {
        connecting.value = false;
    }
}

async function revoke(device: ConnectedDevice) {
    if (!window.confirm(t('app.devices.revoke_confirm'))) {
        return;
    }

    try {
        await client.revoke(device.id);
        await load();
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
        status.value = 'error';
    }
}

/** How connecting works, in three steps. */
const steps = [
    { key: 'install', icon: Puzzle, tone: 'from-brand-700 to-brand-500' },
    { key: 'open', icon: MousePointerClick, tone: 'from-brand-600 to-accent' },
    { key: 'paste', icon: ClipboardPaste, tone: 'from-brand-800 to-brand-500' },
];

/** With a browser already linked, pairing another one waits behind a button. */
const addingAnother = ref(false);

onMounted(load);
</script>

<template>
    <section class="app-workspace space-y-6">
        <AppPageHeading :title="t('app.devices.title')" :intro="t('app.devices.intro')" illustration="devices" />

        <div v-if="status === 'loading'" role="status" class="h-32 animate-pulse rounded-3xl bg-gray-100"><span class="sr-only">{{ t('app.status.loading') }}</span></div>
        <AppLoadError v-else-if="status === 'error'" :code="loadError" :retry="false" />

        <template v-else>
            <p v-if="connected" role="status" class="flex items-center gap-2 rounded-2xl bg-accent/20 px-4 py-3 text-sm font-semibold text-brand-900 ring-1 ring-accent/40" data-test="connected"><CircleCheck class="h-5 w-5 text-brand-700" aria-hidden="true" />{{ t('app.devices.connected') }}</p>

            <!-- Linked browsers first, once there are any. -->
            <AppPanel v-if="devices.length" :title="t('app.devices.list_title')" :icon="Laptop" tone="accent" flush data-test="devices-panel">
                <template #actions>
                    <span class="rounded-full bg-accent/30 px-2.5 py-0.5 text-xs font-bold text-brand-900">{{ devices.length }}</span>
                </template>
                <ul class="divide-y divide-gray-100">
                    <li v-for="device in devices" :key="device.id" class="flex flex-wrap items-center gap-4 px-5 py-4 sm:px-6" data-test="device">
                        <span :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-white shadow-sm', device.expired ? 'bg-gray-400' : 'bg-gradient-to-br from-brand-600 to-accent']"><Chrome class="h-5 w-5" aria-hidden="true" /></span>
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="flex flex-wrap items-center gap-2 font-semibold text-gray-900">
                                {{ t('app.devices.kinds.chrome_extension') }}
                                <span v-if="device.extension_version" class="rounded-md bg-gray-100 px-1.5 py-0.5 font-mono text-xs font-normal text-gray-600" dir="ltr">{{ device.extension_version }}</span>
                                <span :class="['rounded-full px-2 py-0.5 text-xs font-medium', device.expired ? 'bg-amber-100 text-amber-800' : 'bg-accent/30 text-brand-900']">{{ device.expired ? t('app.devices.expired_short') : t('app.devices.active') }}</span>
                                <span v-if="device.platform" class="text-xs font-normal text-gray-500">{{ device.platform }}</span>
                            </p>
                            <dl class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">
                                <div class="flex items-center gap-1.5"><CalendarPlus class="h-3.5 w-3.5 text-brand-600" aria-hidden="true" /><dd>{{ t('app.devices.connected_at', { date: date(device.connected_at) }) }}</dd></div>
                                <div class="flex items-center gap-1.5"><Clock3 class="h-3.5 w-3.5 text-brand-600" aria-hidden="true" /><dd>{{ device.last_used_at ? t('app.devices.last_used', { date: date(device.last_used_at) }) : t('app.devices.never_used') }}</dd></div>
                                <div v-if="device.expires_at" :class="['flex items-center gap-1.5', device.expired && 'text-amber-800']"><Hourglass class="h-3.5 w-3.5" aria-hidden="true" /><dd>{{ device.expired ? t('app.devices.expired') : t('app.devices.expires', { date: date(device.expires_at) }) }}</dd></div>
                            </dl>
                        </div>
                        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50" @click="revoke(device)"><Unlink class="h-4 w-4" aria-hidden="true" />{{ t('app.devices.revoke') }}</button>
                    </li>
                </ul>
                <div class="border-t border-gray-100 px-5 py-3 sm:px-6">
                    <button type="button" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline" :aria-expanded="addingAnother" aria-controls="connect-form" data-test="add-another" @click="addingAnother = !addingAnother">
                        <ChevronDown :class="['h-4 w-4 transition-transform duration-300', addingAnother && 'rotate-180']" aria-hidden="true" />{{ t('app.devices.add_another') }}
                    </button>
                </div>
            </AppPanel>

            <!-- Pairing: the main panel until a browser is linked, then on request. -->
            <AppPanel v-if="!devices.length || addingAnother" id="connect-form" :title="t('app.devices.connect_title')" :subtitle="t('app.devices.connect_help')" :icon="Link2" tone="brand">
                <form class="space-y-5" data-test="connect-form" @submit.prevent="connect">
                    <ol class="grid gap-3 md:grid-cols-3">
                        <li v-for="(step, index) in steps" :key="step.key" class="flex items-start gap-3 rounded-2xl bg-gray-50 p-4 text-sm">
                            <span :class="['flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-sm', step.tone]"><component :is="step.icon" class="h-4 w-4" aria-hidden="true" /></span>
                            <span class="min-w-0">
                                <span class="block text-xs font-semibold text-gray-500">{{ t('app.devices.step', { number: index + 1 }) }}</span>
                                <span class="mt-0.5 block leading-relaxed text-gray-800">{{ t(`app.devices.steps.${step.key}`) }}</span>
                                <a v-if="step.key === 'install' && bootstrap?.urls?.extension_store" :href="bootstrap?.urls?.extension_store ?? undefined" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-1.5 rounded-xl bg-accent px-3 py-1.5 text-xs font-semibold text-on-accent shadow-sm hover:brightness-95" data-test="extension-store">
                                    <Chrome class="h-3.5 w-3.5" aria-hidden="true" />{{ t('app.devices.open_store') }}
                                </a>
                            </span>
                        </li>
                    </ol>

                    <div class="grid items-end gap-4 lg:grid-cols-[minmax(0,1fr)_auto]">
                        <div>
                            <label for="pairing-code" class="block text-sm font-medium text-gray-700">{{ t('app.devices.code') }}</label>
                            <input
                                id="pairing-code"
                                v-model.trim="code"
                                dir="ltr"
                                autocomplete="off"
                                autocapitalize="characters"
                                spellcheck="false"
                                maxlength="12"
                                placeholder="ABCD-EFGH"
                                class="mt-2 block w-full rounded-2xl border-2 border-dashed border-brand-200 bg-brand-50/50 px-4 py-3.5 text-center font-mono text-2xl uppercase tracking-[0.3em] text-brand-800 placeholder:text-brand-200 focus:border-brand-500 focus:bg-white focus:ring-brand-500"
                                :aria-invalid="connectError ? 'true' : undefined"
                                :aria-describedby="connectError ? 'pairing-error' : undefined"
                            />
                        </div>
                        <button type="submit" :disabled="!confirmed || code.length < 8 || connecting" class="app-btn !min-h-[3.75rem] !px-8 disabled:cursor-not-allowed disabled:opacity-50">
                            <Link2 class="h-4 w-4" aria-hidden="true" />{{ t('app.devices.connect') }}
                        </button>
                    </div>

                    <label class="flex items-start gap-2 text-sm text-gray-700" data-test="confirm">
                        <input v-model="confirmed" type="checkbox" class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500" />
                        <span>{{ t('app.devices.confirm') }}</span>
                    </label>

                    <p v-if="connectError" id="pairing-error" role="alert" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ t(`errors.${connectError}`) }}</p>
                </form>
            </AppPanel>

            <p v-if="!devices.length" class="flex items-center gap-2 text-sm text-gray-500" data-test="empty"><Puzzle class="h-4 w-4 text-brand-600" aria-hidden="true" />{{ t('app.devices.empty') }}</p>

        </template>
    </section>
</template>
