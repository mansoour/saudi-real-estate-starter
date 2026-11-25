<script setup lang="ts">
import { computed } from 'vue';
import { formatAiText } from '@/composables/aiText';

/** An AI answer, formatted: headings, lists and bold, never raw Markdown or HTML. */
const props = defineProps<{ text: string }>();
const blocks = computed(() => formatAiText(props.text));
</script>

<template>
    <div class="space-y-2 text-sm leading-relaxed" dir="auto" data-test="ai-text">
        <template v-for="(block, index) in blocks" :key="index">
            <h3 v-if="block.type === 'heading'" class="pt-1 font-semibold text-gray-900">
                <template v-for="(part, p) in block.content" :key="p"><strong v-if="part.strong">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template>
            </h3>
            <component :is="block.ordered ? 'ol' : 'ul'" v-else-if="block.type === 'list'" :class="['space-y-1 ps-5', block.ordered ? 'list-decimal' : 'list-disc']">
                <li v-for="(item, i) in block.items" :key="i">
                    <template v-for="(part, p) in item" :key="p"><strong v-if="part.strong" class="font-semibold text-gray-900">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template>
                </li>
            </component>
            <p v-else>
                <template v-for="(part, p) in block.content" :key="p"><strong v-if="part.strong" class="font-semibold text-gray-900">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template>
            </p>
        </template>
    </div>
</template>
