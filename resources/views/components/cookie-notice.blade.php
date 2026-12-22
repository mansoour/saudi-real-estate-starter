{{--
    The cookie notice (on unless switched off in Branding). With no marketing tags set up the site
    sets only necessary cookies, so it informs rather than asks: "OK" stores a one-year cookie.
    Once a tag is set up (Settings → Tracking) it asks, always: "Accept all" allows the tags
    (cookie_notice=all, and they start at once), "Only necessary" (or closing it) does not; an
    earlier "OK" was not a yes to them, so the question comes again. Plain script so it also works
    on the Vue page, which does not load Alpine. Sits on the start side: the verified-store badge
    and WhatsApp are on the end side.
--}}
@php
    $branding = app(\App\Branding\Branding::class);
    $asks = app(\App\Support\Tracking::class)->active();
    $answer = request()->cookie('cookie_notice');
    $show = $asks ? ! in_array($answer, [\App\Support\Tracking::CONSENT, 'necessary'], true) : ($branding->cookieNotice() && $answer === null);
@endphp
@if ($show)
    <div id="cookie-notice" role="region" aria-label="{{ __('ui.cookies.label') }}" data-test="cookie-notice"
         class="cookie-notice fixed inset-x-3 bottom-3 z-40 sm:inset-x-auto sm:bottom-5 sm:start-5 sm:w-[24rem]">
        <div class="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-[0_12px_32px_-12px_rgb(0_0_0/.22)] dark:bg-surface">
            <div class="flex items-start gap-3 p-4 sm:p-5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent shadow-sm" aria-hidden="true">@svg('lucide-cookie', 'h-6 w-6', ['aria-hidden' => 'true'])</span>
                <div class="min-w-0 flex-1">
                    <p class="font-display text-base font-bold text-gray-900">{{ __('ui.cookies.title') }}</p>
                    <p class="mt-1 text-sm leading-relaxed text-gray-600">{{ $asks ? __('ui.cookies.tracking_text') : $branding->cookieText() }}</p>
                </div>
                {{-- Closing it is «OK», or «Only necessary» when it asks. --}}
                <button type="button" data-cookie-choice="{{ $asks ? 'necessary' : 'accepted' }}" class="-me-1 -mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-800" aria-label="{{ __('ui.cookies.close') }}" title="{{ __('ui.cookies.close') }}" data-test="cookie-notice-close">@svg('lucide-x', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-gray-100 bg-cream px-4 py-3 sm:px-5">
                <a href="{{ route('cookies') }}" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold text-brand-700 hover:bg-white">@svg('lucide-list', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('ui.cookies.policy') }}</a>
                @if ($asks)
                    <button type="button" data-cookie-choice="necessary" class="inline-flex items-center rounded-xl px-3 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-200 hover:bg-white" data-test="cookie-necessary">{{ __('ui.cookies.necessary') }}</button>
                @endif
                <button type="button" id="cookie-notice-accept" data-cookie-choice="{{ $asks ? \App\Support\Tracking::CONSENT : 'accepted' }}" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2" data-test="cookie-accept">
                    @svg('lucide-check', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ $asks ? __('ui.cookies.accept_all') : __('ui.cookies.accept') }}
                </button>
            </div>
        </div>
    </div>
    <script>
        document.querySelectorAll('#cookie-notice [data-cookie-choice]').forEach(function (button) {
            button.addEventListener('click', function () {
                var choice = button.getAttribute('data-cookie-choice');
                document.cookie = 'cookie_notice=' + choice + '; max-age=31536000; path=/; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
                if (choice === @js(\App\Support\Tracking::CONSENT) && window.saasTracking) { window.saasTracking.start(); }
                var notice = document.getElementById('cookie-notice');
                notice.classList.add('is-leaving');
                setTimeout(function () { notice.remove(); }, 320);
            });
        });
    </script>
@endif
