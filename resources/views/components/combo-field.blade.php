{{--
    A search field visitors can type in or pick from (resources/js/combo-field.ts): an icon, a small
    label, the text, and a list under it that narrows as they type. $items: list of
    ['label', 'hint' (optional), 'group' (optional), 'fields' => [name => value], 'search' => words in
    every language]. $fields: the hidden fields it fills; empty ones are not sent.
--}}
@props(['id', 'icon', 'label', 'placeholder', 'items', 'fields', 'values' => [], 'empty'])
<div {{ $attributes->merge(['class' => 'home-search-field relative']) }} x-data="comboField(@js(['items' => $items, 'fields' => $fields, 'values' => $values]))"
     @click.outside="open = false" @keydown.escape="open = false" data-test="combo-{{ $id }}">
    <span class="home-search-icon" aria-hidden="true">@svg('lucide-'.$icon, 'h-4 w-4')</span>
    <span class="min-w-0 flex-1">
        <label for="combo-{{ $id }}" class="block text-xs font-semibold text-gray-900">{{ $label }}</label>
        <input id="combo-{{ $id }}" type="text" autocomplete="off" x-model="query" placeholder="{{ $placeholder }}"
               role="combobox" aria-autocomplete="list" :aria-expanded="open.toString()" aria-controls="combo-{{ $id }}-list" :aria-activedescendant="open ? 'combo-{{ $id }}-' + active : null"
               @focus="show()" @click="show()" @input="type()" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter="enter($event)" @keydown.tab="open = false"
               class="mt-0.5 block w-full border-0 bg-transparent p-0 text-sm text-gray-900 placeholder:text-gray-500 focus:ring-0">
    </span>
    <span class="shrink-0 text-gray-400 transition" :class="open && 'rotate-180'" aria-hidden="true">@svg('lucide-chevron-down', 'h-4 w-4')</span>
    @foreach ($fields as $field)
        <input type="hidden" name="{{ $field }}" :value="values[@js($field)]" :disabled="! values[@js($field)]" @disabled(blank($values[$field] ?? null)) value="{{ $values[$field] ?? '' }}">
    @endforeach

    <div x-show="open" x-cloak x-transition.opacity.duration.150ms
         class="combo-panel absolute inset-x-0 top-full z-30 mt-3 min-w-[16rem] overflow-hidden rounded-2xl bg-white shadow-[0_24px_60px_-20px_rgb(0_0_0/.35)] ring-1 ring-gray-200 md:w-[22rem]">
        <ul id="combo-{{ $id }}-list" role="listbox" x-ref="list" class="max-h-[min(20rem,55vh)] overflow-y-auto overscroll-contain p-2">
            <template x-for="(item, index) in matches" :key="index + item.label">
                <li :id="'combo-{{ $id }}-' + index" role="option" :data-index="index" :aria-selected="(index === active).toString()"
                    @mouseenter="active = index" @mousedown.prevent="choose(item)"
                    class="flex cursor-pointer items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm"
                    :class="index === active ? 'bg-sage text-brand-900' : 'text-gray-800'">
                    <span class="min-w-0">
                        <span class="block truncate font-medium" x-text="item.label"></span>
                        <span x-show="item.hint" class="block truncate text-xs text-gray-500" x-text="item.hint"></span>
                    </span>
                    <span x-show="item.group" class="shrink-0 rounded-full bg-cream px-2 py-0.5 text-[11px] text-gray-600 ring-1 ring-gray-200" x-text="item.group"></span>
                </li>
            </template>
            <li x-show="matches.length === 0" class="px-3 py-4 text-center text-sm text-gray-500">{{ $empty }}</li>
        </ul>
    </div>
</div>
