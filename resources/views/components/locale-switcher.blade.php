@php
    $locales = app(\App\Localization\LocaleRegistry::class)->active();
    $current = app()->getLocale();
@endphp

@if (count($locales) > 1)
    <form method="POST" action="{{ route('locale.update') }}" {{ $attributes->merge(['class' => 'flex items-center gap-1']) }}>
        @csrf
        <span class="sr-only">{{ __('ui.locale.label') }}</span>
        @foreach ($locales as $code => $locale)
            @continue($code === $current)
            <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" dir="{{ $locale['direction'] }}"
                    aria-label="{{ __('ui.locale.switch_to', ['language' => $locale['native_name']]) }}"
                    class="rounded-md px-2 py-1 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
                {{ $locale['native_name'] }}
            </button>
        @endforeach
    </form>
@endif
