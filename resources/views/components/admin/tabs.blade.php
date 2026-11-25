{{--
    Tabs for a crowded admin page. $tabs is [key => ['label' => …, 'icon' => lucide name, 'tone' => optional icon colour class,
    'dot' => optional true/false shown as a green or grey dot instead of an icon, 'badge' => optional text]];
    the slot holds one <x-admin.tab-panel name="key"> per tab. Every panel stays in the page (only hidden), so a form
    spanning several tabs still sends all its fields. The tab that opens: the one in the address (#{id}-key), else
    the one showing an error, else $initial (chosen by the page), else the one showing a "saved" message, else the first.
    A form saved inside the tabs comes back to the open tab (resources/js/keep-tab.ts).
--}}
@props(['tabs', 'id', 'label', 'initial' => null])

<div x-data="{
        tab: @js(array_key_first($tabs)),
        keys: @js(array_keys($tabs)),
        open(key) { this.tab = key; history.replaceState(null, '', '#{{ $id }}-' + key); },
        step(by) { const i = (this.keys.indexOf(this.tab) + by + this.keys.length) % this.keys.length; this.open(this.keys[i]); this.$nextTick(() => document.getElementById('{{ $id }}-tab-' + this.tab)?.focus()); },
     }"
     x-init="
        const fromHash = location.hash.slice(1).replace(/^{{ $id }}-/, '');
        const panelWith = (selector) => [...$el.querySelectorAll('[data-tab-panel]')].find((panel) => panel.querySelector(selector))?.dataset.tabPanel;
        tab = panelWith('ul.text-red-600 li, [role=alert]') ?? @js($initial) ?? (keys.includes(fromHash) ? fromHash : null) ?? panelWith('[role=status]') ?? tab;
     "
     data-keep-tab {{ $attributes }}>
    <div role="tablist" aria-label="{{ $label }}" class="admin-tabs mt-5 flex gap-1 overflow-x-auto border-b border-gray-200"
         @keydown.arrow-right.prevent="step(document.dir === 'rtl' ? -1 : 1)" @keydown.arrow-left.prevent="step(document.dir === 'rtl' ? 1 : -1)">
        @foreach ($tabs as $key => $tab)
            <button type="button" role="tab" id="{{ $id }}-tab-{{ $key }}" aria-controls="{{ $id }}-{{ $key }}" data-test="tab-{{ $key }}"
                    :aria-selected="(tab === @js($key)).toString()" :tabindex="tab === @js($key) ? 0 : -1"
                    @click="open(@js($key))"
                    class="-mb-px inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-t-lg border-b-2 px-3 py-2 text-sm font-medium"
                    :class="tab === @js($key) ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:text-gray-900'">
                @isset($tab['dot'])
                    <span @class(['h-2 w-2 shrink-0 rounded-full', 'bg-green-500' => $tab['dot'], 'bg-gray-300' => ! $tab['dot']]) aria-hidden="true"></span>
                @else
                    @svg('lucide-'.$tab['icon'], 'h-4 w-4 '.($tab['tone'] ?? ''), ['aria-hidden' => 'true'])
                @endisset
                {{ $tab['label'] }}
                @if (filled($tab['badge'] ?? null))
                    <span class="rounded-full bg-gray-100 px-1.5 text-xs tabular-nums text-gray-600">{{ $tab['badge'] }}</span>
                @endif
            </button>
        @endforeach
    </div>

    {{ $slot }}
</div>
