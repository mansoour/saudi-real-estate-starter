@if (! empty($localePreview))
    <div role="status" class="border-b border-amber-200 bg-amber-50">
        <form method="POST" action="{{ route('admin.translations.preview.stop') }}"
              class="mx-auto flex max-w-7xl flex-wrap items-center gap-3 px-4 py-2 text-sm sm:px-6 lg:px-8">
            @csrf
            <p class="text-amber-900">{{ __('admin.translations.preview_banner', ['language' => app(\App\Localization\LocaleRegistry::class)->find($localePreview)['native_name'] ?? $localePreview]) }}</p>
            <button type="submit" class="font-medium text-amber-900 underline">{{ __('admin.translations.preview_stop') }}</button>
        </form>
    </div>
@endif

{{-- Offered when the browser prefers another active language; never switches automatically. --}}
@if (! empty($localeSuggestion))
    @php($suggested = app(\App\Localization\LocaleRegistry::class)->active()[$localeSuggestion] ?? null)

    @if ($suggested)
        <div role="region" aria-label="{{ __('ui.locale.label', [], $localeSuggestion) }}" lang="{{ $localeSuggestion }}" dir="{{ $suggested['direction'] }}"
             class="border-b border-brand-100 bg-brand-50">
            <form method="POST" action="{{ route('locale.update') }}"
                  class="mx-auto flex max-w-7xl flex-wrap items-center gap-3 px-4 py-2 text-sm sm:px-6 lg:px-8">
                @csrf
                <p class="text-gray-800">{{ __('ui.locale.suggestion', [], $localeSuggestion) }}</p>
                <button type="submit" name="locale" value="{{ $localeSuggestion }}"
                        class="rounded-md bg-brand-600 px-3 py-1 font-medium text-on-primary hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    {{ __('ui.locale.suggestion_accept', [], $localeSuggestion) }}
                </button>
                <button type="submit" name="locale" value="{{ app()->getLocale() }}"
                        class="font-medium text-gray-600 underline hover:text-gray-900">
                    {{ __('ui.locale.suggestion_dismiss', [], $localeSuggestion) }}
                </button>
            </form>
        </div>
    @endif
@endif
