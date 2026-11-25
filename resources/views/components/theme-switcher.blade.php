{{-- Light / dark / device theme, when switching is on (Settings → Appearance). Wired by resources/js/theme.ts. --}}
@if ($theme['switchable'] ?? false)
    <div class="relative" data-theme-switcher data-test="theme-switcher">
        <button type="button" data-theme-toggle aria-haspopup="true" aria-expanded="false" aria-label="{{ __('ui.theme.label') }}"
                {{ $attributes->merge(['class' => 'inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500']) }}>
            <span data-theme-icon="light">@svg('lucide-sun', 'h-5 w-5', ['aria-hidden' => 'true'])</span>
            <span data-theme-icon="dark" hidden>@svg('lucide-moon', 'h-5 w-5', ['aria-hidden' => 'true'])</span>
        </button>
        <div data-theme-menu hidden role="menu" aria-label="{{ __('ui.theme.label') }}"
             class="absolute end-0 z-40 mt-2 w-44 overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
            @foreach (['light' => 'sun', 'dark' => 'moon', 'system' => 'monitor'] as $choice => $icon)
                <button type="button" role="menuitemradio" aria-checked="false" data-theme-option="{{ $choice }}"
                        class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm text-gray-700 hover:bg-gray-50 aria-checked:font-semibold aria-checked:text-brand-700">
                    @svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true'])
                    {{ __("ui.theme.{$choice}") }}
                </button>
            @endforeach
        </div>
    </div>
@endif
