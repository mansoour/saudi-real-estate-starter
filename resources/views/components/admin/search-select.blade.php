{{--
    A searchable picker for a long list in a server-rendered form; submits the chosen value under $name.
    $options is a list of ['value' => …, 'label' => …, 'hint' => optional text, 'image' => optional URL, 'search' => lower-case words to match].
    Only the first 50 matches are drawn, so lists of a few thousand stay quick.
--}}
@props(['name', 'options', 'id' => null, 'value' => null, 'placeholder' => '', 'searchLabel' => '', 'emptyLabel' => ''])
@php($id ??= $name)
<div class="relative mt-1" data-test="search-select-{{ $name }}"
     x-data="{
        open: false, query: '', value: @js($value === null ? '' : (string) $value), items: @js($options), active: 0,
        get matches() {
            const words = this.query.toLowerCase().trim().split(/\s+/).filter(Boolean);
            return (words.length ? this.items.filter((item) => words.every((word) => item.search.includes(word))) : this.items).slice(0, 50);
        },
        get selected() { return this.items.find((item) => String(item.value) === this.value) ?? null; },
        choose(value) { this.value = String(value); this.open = false; },
        show() { this.open = true; this.query = ''; this.active = 0; this.$nextTick(() => this.$refs.search.focus()); },
        move(step) { this.active = Math.min(Math.max(this.active + step, 0), this.matches.length - 1); this.$nextTick(() => this.$refs.list.querySelector(`[data-index='${this.active}']`)?.scrollIntoView({ block: 'nearest' })); },
     }"
     @click.outside="open = false" @keydown.escape="open = false" {{ $attributes }}>
    <input type="hidden" name="{{ $name }}" :value="value">
    <button id="{{ $id }}" type="button" @click="open ? open = false : show()" :aria-expanded="open" aria-haspopup="listbox"
            class="flex w-full items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-start text-sm shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
        <template x-if="selected">
            <span class="flex min-w-0 flex-1 items-center gap-2">
                <img x-show="selected.image" :src="selected.image" alt="" class="h-6 w-6 shrink-0 rounded bg-white object-contain">
                <span class="truncate text-gray-900" dir="auto" x-text="selected.label"></span>
            </span>
        </template>
        <span x-show="! selected" class="flex-1 text-gray-400">{{ $placeholder }}</span>
        @svg('lucide-chevron-down', 'h-4 w-4 shrink-0 text-gray-400', ['aria-hidden' => 'true'])
    </button>
    <div x-show="open" x-cloak x-transition.opacity class="absolute z-30 mt-1 w-full min-w-[16rem] overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xl">
        <div class="border-b border-gray-100 p-2">
            <input x-ref="search" x-model="query" @input="active = 0" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="matches[active] && choose(matches[active].value)"
                   type="search" placeholder="{{ $searchLabel }}" aria-label="{{ $searchLabel }}"
                   class="block w-full rounded-md border-gray-200 py-1.5 text-sm focus:border-brand-500 focus:ring-brand-500">
        </div>
        <ul x-ref="list" role="listbox" class="max-h-72 overflow-y-auto py-1 text-sm">
            <template x-for="(item, index) in matches" :key="item.value">
                <li role="option" :data-index="index" :aria-selected="String(item.value) === value" @mouseenter="active = index" @mousedown.prevent="choose(item.value)"
                    class="flex cursor-pointer items-center gap-2 px-3 py-2" :class="index === active ? 'bg-brand-50 text-brand-800' : 'text-gray-800'">
                    <img x-show="item.image" :src="item.image" alt="" loading="lazy" class="h-7 w-7 shrink-0 rounded bg-white object-contain ring-1 ring-gray-100">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate" dir="auto" x-text="item.label"></span>
                        <span x-show="item.hint" class="block truncate text-xs text-gray-500" x-text="item.hint"></span>
                    </span>
                </li>
            </template>
            <li x-show="matches.length === 0" class="px-3 py-4 text-center text-gray-500">{{ $emptyLabel }}</li>
        </ul>
    </div>
</div>
