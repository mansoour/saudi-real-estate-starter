@php
    $locales = app(\App\Localization\LocaleRegistry::class)->active();
    $current = app()->getLocale();
    /* Flag shown next to each language (outhebox/blade-flags). */
    $flags = ['ar' => 'flag-country-sa', 'en' => 'flag-country-gb'];
@endphp

@if (count($locales) > 1)
    <form method="POST" action="{{ route('locale.update') }}" {{ $attributes->merge(['class' => 'flex items-center gap-1']) }}>
        @csrf
        <span class="sr-only">{{ __('ui.locale.label') }}</span>
        @foreach ($locales as $code => $locale)
            @continue($code === $current)
            <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" dir="{{ $locale['direction'] }}"
                    aria-label="{{ __('ui.locale.switch_to', ['language' => $locale['native_name']]) }}"
                    class="inline-flex items-center gap-2 rounded-md bg-gray-100 px-2.5 py-1 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-200 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    data-test="locale-switch-{{ $code }}">
                @isset($flags[$code])
                    @svg($flags[$code], 'h-4 w-[1.375rem] shrink-0', ['aria-hidden' => 'true'])
                @endisset
                {{ $locale['native_name'] }}
            </button>
        @endforeach
    </form>
@endif
