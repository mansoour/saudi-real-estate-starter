{{--
    The animated site logo over the page while it loads (the same loader as the app). It fades out as soon as
    the page's content is ready (pictures and outside scripts such as reCAPTCHA keep loading behind it), or
    after 3 seconds at most, so it never holds anyone up. Pages
    restored from the browser's back/forward cache skip it. Without JavaScript it is not shown at all.
--}}
<div class="preloader" role="status" aria-live="polite" data-preloader data-test="page-preloader">
    <span class="logo-loader"><img src="{{ asset('images/logo-loader.svg') }}" alt="{{ app(\App\Branding\Branding::class)->name() }}" class="logo-loader-svg" width="200" height="200"></span>
    <span class="sr-only">{{ __('ui.loading') }}</span>
</div>
<noscript><style>[data-preloader] { display: none !important; }</style></noscript>
<script>
    (function () {
        var loader = document.currentScript.previousElementSibling.previousElementSibling;
        var gone = false;
        function hide() {
            if (gone) { return; }
            gone = true;
            loader.classList.add('is-done');
            setTimeout(function () { loader.remove(); }, 350);
        }
        if (document.readyState !== 'loading') { hide(); } else { document.addEventListener('DOMContentLoaded', hide, { once: true }); }
        window.addEventListener('pageshow', function (event) { if (event.persisted) { hide(); } });
        setTimeout(hide, 3000);
    })();
</script>
