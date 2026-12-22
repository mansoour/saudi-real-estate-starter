{{--
    The welcome card (Admin → Live cards): once per visitor, a few minutes after their first page on the site
    (counted across pages), a card like the cookie notice greets them and offers to find them a property.
    Shown once: closing it or following a link keeps it away in that browser. Plain script, no Alpine.
--}}
@php
    $settings = app(\App\Settings\SettingsService::class);
    $texts = fn (string $key) => ($values = array_filter((array) $settings->get($key))) ? ($values[app()->getLocale()] ?? $values[config('app.fallback_locale', 'en')] ?? reset($values)) : null;
    $brand = app(\App\Branding\Branding::class)->name();
    $sitePages = app(\App\Support\SitePages::class);
@endphp
@if ($settings->get('engagement.welcome_card'))
    <div id="welcome-card" role="dialog" aria-labelledby="welcome-card-title" hidden data-test="welcome-card"
         data-delay="{{ (int) $settings->get('engagement.welcome_card_minutes') * 60000 }}"
         class="welcome-card fixed inset-x-3 bottom-3 z-40 sm:inset-x-auto sm:bottom-5 sm:start-5 sm:w-[24rem]">
        <div class="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-[0_12px_32px_-12px_rgb(0_0_0/.22)] dark:bg-surface">
            <div class="p-4 sm:p-5">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-house-heart', 'h-6 w-6', ['aria-hidden' => 'true'])</span>
                    <p id="welcome-card-title" class="min-w-0 flex-1 font-display text-base font-black text-gray-900">{{ str_replace(':brand', $brand, (string) $texts('engagement.welcome_card_title')) }}</p>
                    <button type="button" data-welcome-close class="-me-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-800" aria-label="{{ __('ui.welcome_card.close') }}">@svg('lucide-x', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
                </div>
                <p class="mt-3 text-sm leading-relaxed text-gray-600">{{ str_replace(':brand', $brand, (string) $texts('engagement.welcome_card_body')) }}</p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-gray-100 bg-cream px-4 py-3 sm:px-5">
                @if ($sitePages->url('properties'))
                    <a href="{{ route('properties.index') }}" data-welcome-close class="inline-flex items-center rounded-xl px-3 py-2 text-sm font-semibold text-brand-700 hover:bg-white">{{ __('ui.welcome_card.browse') }}</a>
                @endif
                @if ($sitePages->url('wanted'))
                    <a href="{{ route('requests.wanted') }}" data-welcome-close class="inline-flex items-center gap-1.5 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="welcome-card-request">{{ __('ui.welcome_card.request') }} @svg('lucide-arrow-right', 'h-4 w-4 text-accent rtl:rotate-180', ['aria-hidden' => 'true'])</a>
                @endif
            </div>
        </div>
    </div>
    <script>
        (function () {
            var card = document.getElementById('welcome-card');
            var store = window.localStorage;
            try {
                if (store.getItem('welcome-card-shown') === '1') { return; }
                var first = +store.getItem('welcome-card-first') || Date.now();
                store.setItem('welcome-card-first', String(first));
            } catch (e) { return; }
            function show() {
                // Waits while the cookie notice is open, then takes its corner.
                if (document.getElementById('cookie-notice')) { setTimeout(show, 5000); return; }
                card.hidden = false;
                try { store.setItem('welcome-card-shown', '1'); } catch (e) {}
            }
            card.querySelectorAll('[data-welcome-close]').forEach(function (element) {
                element.addEventListener('click', function () { card.hidden = true; });
            });
            setTimeout(show, Math.max(0, first + (+card.dataset.delay) - Date.now()));
        })();
    </script>
@endif
