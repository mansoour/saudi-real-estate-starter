{{-- One input per active locale for admin-edited text stored per locale (HasLocalizedFields). --}}
@props(['name', 'label', 'value' => [], 'textarea' => false, 'rows' => 4, 'required' => false, 'hint' => null])
@php($locales = app(\App\Localization\LocaleRegistry::class)->active())
@php($mainLocale = app(\App\Localization\LocalizedUrls::class)->defaultLocale())
{{-- A bracketed name (settings[x]) is read back from old input and errors in dot form. --}}
@php($dotName = str_replace(['[', ']'], ['.', ''], $name))
<fieldset class="space-y-2" data-test="localized-{{ $name }}">
    <legend class="block text-sm font-medium text-gray-700">{{ $label }}</legend>
    @if ($hint)
        <p class="text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @foreach ($locales as $code => $locale)
        @php($id = str_replace('.', '-', $dotName).'-'.$code)
        @php($current = old($dotName.'.'.$code, $value[$code] ?? ''))
        <div>
            <label for="{{ $id }}" class="block text-xs text-gray-500">{{ $locale['native_name'] }} <span dir="ltr">({{ $code }})</span></label>
            @if ($textarea)
                <textarea id="{{ $id }}" name="{{ $name }}[{{ $code }}]" rows="{{ $rows }}" dir="{{ $locale['direction'] }}" lang="{{ $code }}"
                          @required($required && $code === $mainLocale)
                          class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ $current }}</textarea>
            @else
                <input id="{{ $id }}" name="{{ $name }}[{{ $code }}]" value="{{ $current }}" dir="{{ $locale['direction'] }}" lang="{{ $code }}"
                       @required($required && $code === $mainLocale)
                       class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
            @endif
            <x-input-error :messages="$errors->get($dotName.'.'.$code)" class="mt-1" />
        </div>
    @endforeach
</fieldset>
