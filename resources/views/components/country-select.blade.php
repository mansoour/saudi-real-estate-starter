{{-- A searchable country picker with flags for server-rendered forms; submits the two-letter code under $name. --}}
@props(['name', 'id' => null, 'value' => null])
@php
    $id ??= $name;
    $countries = \App\Support\Countries::options();
@endphp
<div class="relative mt-1" data-test="country-select"
     x-data="{
        open: false, query: '', value: @js(strtoupper((string) $value)), countries: @js($countries), active: 0,
        get options() {
            const words = this.query.toLowerCase().trim().split(/\s+/).filter(Boolean);
            return words.length ? this.countries.filter((c) => words.every((w) => c.search.includes(w))) : this.countries;
        },
        get selected() { return this.countries.find((c) => c.code === this.value) ?? null; },
        choose(code) { this.value = code; this.open = false; },
        show() { this.open = true; this.query = ''; this.active = 0; this.$nextTick(() => this.$refs.search.focus()); },
        move(step) { this.active = Math.min(Math.max(this.active + step, 0), this.options.length - 1); this.$nextTick(() => this.$refs.list.querySelector(`[data-index='${this.active}']`)?.scrollIntoView({ block: 'nearest' })); },
     }"
     @click.outside="open = false" @keydown.escape="open = false">
    <input type="hidden" name="{{ $name }}" :value="value">
    <button id="{{ $id }}" type="button" @click="open ? open = false : show()" :aria-expanded="open" aria-haspopup="listbox"
            class="flex w-full items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-start text-sm shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
        <template x-if="selected">
            <span class="flex flex-1 items-center gap-2 truncate"><span class="country-code" aria-hidden="true" x-text="selected.code"></span><span class="truncate text-gray-900" x-text="selected.name"></span></span>
        </template>
        <span x-show="! selected" class="flex-1 text-gray-400">{{ __('ui.country_select.choose') }}</span>
        @svg('lucide-chevron-down', 'h-4 w-4 shrink-0 text-gray-400', ['aria-hidden' => 'true'])
    </button>
    <div x-show="open" x-cloak x-transition.opacity class="absolute z-30 mt-1 w-full min-w-[16rem] overflow-hidden rounded-lg border border-gray-200 bg-white shadow-[0_10px_28px_-12px_rgb(0_0_0/.2)]">
        <div class="border-b border-gray-100 p-2">
            <input x-ref="search" x-model="query" @input="active = 0" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="options[active] && choose(options[active].code)"
                   type="search" placeholder="{{ __('ui.country_select.search') }}" aria-label="{{ __('ui.country_select.search') }}"
                   class="block w-full rounded-md border-gray-200 py-1.5 text-sm focus:border-brand-500 focus:ring-brand-500">
        </div>
        <ul x-ref="list" role="listbox" class="max-h-64 overflow-y-auto py-1 text-sm">
            <li role="option" class="cursor-pointer px-3 py-2 text-gray-500 hover:bg-gray-50" @mousedown.prevent="choose('')">{{ __('ui.country_select.none_selected') }}</li>
            <template x-for="(country, index) in options" :key="country.code">
                <li role="option" :data-index="index" :aria-selected="country.code === value" @mouseenter="active = index" @mousedown.prevent="choose(country.code)"
                    class="flex cursor-pointer items-center gap-2 px-3 py-2" :class="index === active ? 'bg-brand-50 text-brand-800' : 'text-gray-800'">
                    <span class="country-code" aria-hidden="true" x-text="country.code"></span>
                    <span class="flex-1" x-text="country.name"></span>
                </li>
            </template>
            <li x-show="options.length === 0" class="px-3 py-4 text-center text-gray-500">{{ __('ui.country_select.none') }}</li>
        </ul>
    </div>
</div>
