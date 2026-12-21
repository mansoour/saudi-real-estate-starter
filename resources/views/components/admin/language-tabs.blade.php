{{--
    Texts kept in every language, one tab per language instead of every language under each
    other. Staff may fill one language only; the site shows it in the other language too.
    $fields: list of [name, label, kind (input|textarea), max length, rows].
    $values: name => [locale => text]. A dot marks a tab whose first field is filled.
--}}
@props(['fields', 'values' => [], 'hint' => null])
@php
    $locales = app(\App\Localization\LocaleRegistry::class)->active();
    $first = $fields[0][0];
    $filled = collect($locales)->mapWithKeys(fn ($locale, $code) => [$code => filled(old($first.'.'.$code, $values[$first][$code] ?? ''))])->all();
    $start = old('_language_tab') ?: (collect($filled)->filter()->keys()->first() ?? array_key_first($locales));
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
@endphp
<div x-data="{ tab: @js($start), filled: @js($filled) }" data-test="language-tabs">
    <div class="flex flex-wrap items-center gap-1 border-b border-gray-200" role="tablist" aria-label="{{ __('admin.language_tabs.label') }}">
        @foreach ($locales as $code => $locale)
            <button type="button" role="tab" id="tab-{{ $first }}-{{ $code }}" aria-controls="panel-{{ $first }}-{{ $code }}" :aria-selected="(tab === @js($code)).toString()"
                    @click="tab = @js($code)" class="relative -mb-px inline-flex items-center gap-2 border-b-2 px-4 py-2 text-sm font-medium transition"
                    :class="tab === @js($code) ? 'border-brand-700 text-brand-800' : 'border-transparent text-gray-500 hover:text-gray-800'" data-test="language-tab-{{ $code }}">
                {{ $locale['native_name'] }}
                <span class="h-1.5 w-1.5 rounded-full" :class="filled[@js($code)] ? 'bg-green-600' : 'bg-gray-300'" aria-hidden="true"></span>
            </button>
        @endforeach
        <input type="hidden" name="_language_tab" :value="tab">
    </div>
    @if ($hint)<p class="mt-3 text-xs text-gray-500">{{ $hint }}</p>@endif
    @foreach ($locales as $code => $locale)
        <div id="panel-{{ $first }}-{{ $code }}" role="tabpanel" aria-labelledby="tab-{{ $first }}-{{ $code }}" class="mt-4 space-y-4" x-show="tab === @js($code)" @if ($code !== $start) x-cloak @endif>
            @foreach ($fields as [$name, $label, $kind, $max, $rows])
                @php($id = $name.'-'.$code)
                @php($current = old($name.'.'.$code, $values[$name][$code] ?? ''))
                <div>
                    <label for="{{ $id }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
                    @if ($kind === 'textarea')
                        <textarea id="{{ $id }}" name="{{ $name }}[{{ $code }}]" rows="{{ $rows }}" maxlength="{{ $max }}" dir="{{ $locale['direction'] }}" lang="{{ $code }}" class="{{ $field }}">{{ $current }}</textarea>
                    @else
                        <input id="{{ $id }}" name="{{ $name }}[{{ $code }}]" maxlength="{{ $max }}" dir="{{ $locale['direction'] }}" lang="{{ $code }}" value="{{ $current }}" class="{{ $field }}"
                               @if ($loop->first) @input="filled[@js($code)] = $event.target.value.trim() !== ''" @endif>
                    @endif
                    <x-input-error :messages="$errors->get($name.'.'.$code)" class="mt-1" />
                </div>
            @endforeach
        </div>
    @endforeach
    <x-input-error :messages="$errors->get($first)" class="mt-2" />
</div>
