{{--
    The animated site logo over the page while it loads (the same loader as the app). It fades out as soon as
    the page's content is ready (pictures and outside scripts such as reCAPTCHA keep loading behind it), or
    after 3 seconds at most, so it never holds anyone up. The drawing is part of the page itself, so it shows
    on the very first frame instead of waiting behind the page's large pictures.

    On public pages ($showFor) it also covers the moves between pages: following a link or sending a search
    shows it at once on the page being left, so the wait for the next page is not a frozen screen, and the
    next page opens with the same loader. It stays at least $first ms on the first page of a visit and $each
    ms on the next ones, counted from the click. Pages restored from the browser's back/forward cache skip
    it, and visitors who ask for less motion get no extra wait. Without JavaScript it is not shown at all.
--}}
@props(['showFor' => false, 'first' => 1800, 'each' => 1000])
<div class="preloader" role="status" aria-live="polite" data-preloader data-test="page-preloader" @if ($showFor) data-min-first="{{ (int) $first }}" data-min-each="{{ (int) $each }}" @endif>
    <span class="logo-loader"><span class="logo-loader-svg" aria-hidden="true">{!! once(fn () => (string) @file_get_contents(public_path('images/logo-loader.svg'))) !!}</span></span>
    <span class="sr-only">{{ __('ui.loading') }}</span>
</div>
<noscript><style>[data-preloader] { display: none !important; }</style></noscript>
<script>
    (function () {
        var loader = document.currentScript.previousElementSibling.previousElementSibling;
        var between = loader.hasAttribute('data-min-first');
        var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var gone = false;
        var started = Date.now();
        var least = 0;
        if (between) {
            // The first page of a visit stays longer; the next ones count from the click on the page before.
            var seen = false;
            var clicked = 0;
            try {
                seen = sessionStorage.getItem('preloader.seen') === '1';
                sessionStorage.setItem('preloader.seen', '1');
                clicked = parseInt(sessionStorage.getItem('preloader.clicked') || '0', 10);
                sessionStorage.removeItem('preloader.clicked');
            } catch (e) {}
            if (clicked && started - clicked < 15000) { started = clicked; }
            least = calm ? 0 : parseInt(loader.getAttribute(seen ? 'data-min-each' : 'data-min-first'), 10) || 0;
        }
        function hide() {
            if (gone) { return; }
            gone = true;
            loader.classList.add('is-done');
        }
        function ready() { setTimeout(hide, Math.max(0, least - (Date.now() - started))); }
        if (document.readyState !== 'loading') { ready(); } else { document.addEventListener('DOMContentLoaded', ready, { once: true }); }
        setTimeout(hide, Math.max(3000, least));
        if (!between) {
            window.addEventListener('pageshow', function (event) { if (event.persisted) { hide(); } });

            return;
        }

        // Leaving for another page of the site: show it now, while the browser waits for that page.
        var giveUp = 0;
        function show() {
            gone = false;
            loader.classList.remove('is-done');
            try { sessionStorage.setItem('preloader.clicked', String(Date.now())); } catch (e) {}
            clearTimeout(giveUp);
            // A download or a page that never comes: give the screen back.
            giveUp = setTimeout(hide, 10000);
        }
        document.addEventListener('click', function (event) {
            var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
            if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
            if ((link.target && link.target !== '_self') || link.hasAttribute('download') || link.hasAttribute('data-no-loader')) { return; }
            var url = new URL(link.href, location.href);
            if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) { return; }
            if (url.pathname === location.pathname && url.search === location.search) { return; }
            if (/^\/(media|storage|build)\//.test(url.pathname) || /\.(pdf|jpe?g|png|webp|zip)$/i.test(url.pathname)) { return; }
            // Decided once the click is over: links the page handles itself (the sign-in window) stay put.
            setTimeout(function () { if (!event.defaultPrevented) { show(); } }, 0);
        });
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (form.target === '_blank' || form.hasAttribute('data-no-loader')) { return; }
            setTimeout(function () { if (!event.defaultPrevented) { show(); } }, 0);
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) { clearTimeout(giveUp); hide(); }
        });
    })();
</script>
