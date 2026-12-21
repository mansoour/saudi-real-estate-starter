<script setup lang="ts">
import { Building2, Heart, MapPin } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import type { PropertyCard } from '@/api/member';

/** A property the member keeps: its picture, title, place, price, and a way to let it go. */
defineProps<{ property: PropertyCard; removable?: boolean; busy?: boolean }>();
defineEmits<{ remove: [id: number] }>();
const { t } = useI18n();
</script>

<template>
    <article class="group relative flex h-full flex-col overflow-hidden rounded-3xl bg-white p-2.5 shadow-sm ring-1 ring-gray-200/70" data-test="member-property">
        <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-sage">
            <img v-if="property.image" :src="property.image" :alt="property.title" loading="lazy" class="h-full w-full object-cover" />
            <span v-else class="flex h-full w-full items-center justify-center text-brand-300"><Building2 class="h-10 w-10" aria-hidden="true" /></span>
            <span class="absolute end-3 top-3 rounded-full bg-white/95 px-3 py-1 text-xs font-medium text-gray-900">{{ property.purpose_label }}</span>
            <span v-if="!property.listed" class="absolute bottom-3 start-3 rounded-full bg-gray-900/80 px-2.5 py-1 text-xs font-medium text-white">{{ property.status_label }}</span>
        </div>
        <div class="flex flex-1 flex-col px-2.5 pb-1.5 pt-4">
            <h3 class="font-semibold text-gray-900">
                <a v-if="property.url" :href="property.url" class="hover:underline">{{ property.title }}</a>
                <span v-else>{{ property.title }}</span>
            </h3>
            <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500"><MapPin class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ property.location }}</p>
            <div class="mt-auto flex items-center justify-between gap-3 pt-4">
                <p class="font-semibold text-gray-900">{{ property.price }}</p>
                <button v-if="removable" type="button" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium text-gray-600 ring-1 ring-gray-200 hover:text-red-700 disabled:opacity-50" :disabled="busy" data-test="forget" @click="$emit('remove', property.id)">
                    <Heart class="h-3.5 w-3.5 fill-current text-accent" aria-hidden="true" />{{ t('app.favorites.remove') }}
                </button>
            </div>
        </div>
    </article>
</template>
