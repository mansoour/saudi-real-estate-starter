<script setup lang="ts">
import { CircleCheck, Circle, ListChecks, Plus, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { tasksApi, type Task, type TaskAllowance } from '@/api/tasks';
import AppEmpty from '@/components/AppEmpty.vue';
import AppLoadError from '@/components/AppLoadError.vue';
import AppLoader from '@/components/AppLoader.vue';
import AppPageHeading from '@/components/AppPageHeading.vue';
import AppPanel from '@/components/AppPanel.vue';
import { useAppContext } from '@/context';
import { useSessionStore } from '@/stores/session';

/**
 * Tasks: the starter's example feature (docs/adding-a-feature.md). A member keeps a list of
 * tasks, ticks them done and removes them; how many they may keep comes from their plan
 * (the `tasks` feature, a "count" allowance), plus extra places bought as an extra-use pack.
 */
const { api, bootstrap } = useAppContext();
const { t } = useI18n();
const session = useSessionStore();
const tasks = tasksApi(api);

const items = ref<Task[]>([]);
const allowance = ref<TaskAllowance>({ limit: null, remaining: null });
const loading = ref(true);
const loadError = ref<string | null>(null);
const actionError = ref<string | null>(null);
const title = ref('');
const saving = ref(false);

const open = computed(() => items.value.filter((task) => !task.done));
const done = computed(() => items.value.filter((task) => task.done));
const atLimit = computed(() => allowance.value.remaining === 0);

function show(list: { data: Task[]; meta: TaskAllowance }) {
    items.value = list.data;
    allowance.value = list.meta;
}

function fail(error: unknown) {
    actionError.value = error instanceof ApiError ? error.code : 'server_error';
}

async function load() {
    loading.value = true;
    loadError.value = null;
    try {
        show(await tasks.list());
    } catch (error) {
        loadError.value = error instanceof ApiError ? error.code : 'server_error';
    } finally {
        loading.value = false;
    }
}

async function add() {
    const value = title.value.trim();
    if (!value || saving.value) return;
    saving.value = true;
    actionError.value = null;
    try {
        show(await tasks.add(value));
        title.value = '';
        void session.load(api);
    } catch (error) {
        fail(error);
    } finally {
        saving.value = false;
    }
}

async function toggle(task: Task) {
    actionError.value = null;
    try {
        show(await tasks.update(task.id, { done: !task.done }));
    } catch (error) {
        fail(error);
    }
}

async function remove(task: Task) {
    if (!window.confirm(t('app.tasks.delete_confirm'))) return;
    actionError.value = null;
    try {
        await tasks.remove(task.id);
        items.value = items.value.filter((item) => item.id !== task.id);
        if (allowance.value.remaining !== null) allowance.value = { ...allowance.value, remaining: allowance.value.remaining + 1 };
        void session.load(api);
    } catch (error) {
        fail(error);
    }
}

onMounted(load);
</script>

<template>
    <div class="space-y-6" data-test="tasks-page">
        <AppPageHeading :title="t('app.tasks.title')" :intro="t('app.tasks.intro')" illustration="tasks" />

        <AppLoader v-if="loading" />
        <AppLoadError v-else-if="loadError" :code="loadError" @retry="load" />

        <template v-else>
            <AppPanel :title="t('app.tasks.add')" :icon="Plus">
                <form class="flex flex-wrap gap-2" data-test="task-form" @submit.prevent="add">
                    <label for="task-title" class="sr-only">{{ t('app.tasks.title_label') }}</label>
                    <input id="task-title" v-model="title" type="text" maxlength="200" required :disabled="atLimit" :placeholder="t('app.tasks.placeholder')" class="min-w-0 flex-1 rounded-xl border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                    <button type="submit" class="app-btn" :disabled="saving || atLimit || !title.trim()">
                        <Plus class="h-4 w-4" aria-hidden="true" />{{ t('app.tasks.add_button') }}
                    </button>
                </form>
                <p v-if="allowance.limit !== null" class="mt-3 text-sm text-gray-600" data-test="task-allowance">
                    {{ t('app.tasks.allowance', { used: allowance.limit - (allowance.remaining ?? 0), limit: allowance.limit }) }}
                </p>
                <p v-if="atLimit" class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200" role="status" data-test="task-limit">
                    {{ t('app.tasks.limit_reached') }}
                    <a :href="bootstrap.urls.pricing" class="font-semibold underline">{{ t('app.tasks.see_plans') }}</a>
                </p>
                <p v-if="actionError" role="alert" class="mt-2 text-sm text-red-700">{{ t(`errors.${actionError}`) }}</p>
            </AppPanel>

            <AppPanel :title="t('app.tasks.open')" :icon="ListChecks" flush>
                <AppEmpty v-if="items.length === 0" :icon="ListChecks" :text="t('app.tasks.empty')" />
                <ul v-else class="divide-y divide-gray-100" data-test="task-list">
                    <li v-for="task in [...open, ...done]" :key="task.id" class="flex items-center gap-3 px-5 py-3" :data-test="`task-${task.id}`">
                        <button type="button" class="shrink-0 text-brand-600 hover:text-brand-800" :aria-pressed="task.done" :aria-label="task.done ? t('app.tasks.mark_open', { title: task.title }) : t('app.tasks.mark_done', { title: task.title })" @click="toggle(task)">
                            <CircleCheck v-if="task.done" class="h-5 w-5" aria-hidden="true" />
                            <Circle v-else class="h-5 w-5" aria-hidden="true" />
                        </button>
                        <span :class="['min-w-0 flex-1 text-sm', task.done ? 'text-gray-400 line-through' : 'text-gray-900']" dir="auto">{{ task.title }}</span>
                        <button type="button" class="shrink-0 rounded-lg p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-700" :aria-label="t('app.tasks.delete_named', { title: task.title })" @click="remove(task)">
                            <Trash2 class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
            </AppPanel>
        </template>
    </div>
</template>
