<script setup lang="ts">
import { computed } from 'vue';
import { useAppContext } from '@/context';

/**
 * An app page's heading: title, intro and an illustration (public/images/headings/*.svg,
 * neutral placeholders shared with the website: replace them to rebrand).
 */
const props = defineProps<{ title: string; intro?: string; illustration: 'home' | 'tasks' | 'devices' | 'assistant' }>();
const { bootstrap } = useAppContext();

const images = { home: 'about', tasks: 'document', devices: 'extension', assistant: 'help' } as const;
const imageUrl = computed(() => `${(bootstrap?.assetBase ?? bootstrap?.urls?.home ?? '/').replace(/\/?$/, '/')}images/headings/${images[props.illustration]}.svg`);
</script>

<template>
    <header class="public-page-heading public-page-heading--app">
        <div class="public-heading-layout public-heading-layout--illustrated">
            <div class="min-w-0">
                <slot name="eyebrow" />
                <h1 class="public-heading-title">{{ title }}</h1>
                <p v-if="intro" class="public-heading-intro">{{ intro }}</p>
                <slot />
            </div>
            <div class="public-heading-art is-revealed" aria-hidden="true">
                <img :src="imageUrl" alt="" width="1536" height="1024" fetchpriority="high" decoding="async" />
            </div>
        </div>
    </header>
</template>
