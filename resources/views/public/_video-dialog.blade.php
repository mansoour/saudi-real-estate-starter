{{-- The video plays over the page; closing it stops it. Privacy-enhanced YouTube. --}}
<dialog class="hero-video" data-hero-video-dialog aria-label="{{ __('public.home.hero_video') }}">
    <button type="button" class="hero-video-close" data-hero-video-close aria-label="{{ __('app.nav.close') }}">@svg('lucide-x', 'h-5 w-5', ['aria-hidden' => 'true'])</button>
    <div class="hero-video-frame"></div>
</dialog>
<script>
    (function () {
        var dialog = document.querySelector('[data-hero-video-dialog]');
        var frame = dialog.querySelector('.hero-video-frame');
        function close() { frame.innerHTML = ''; if (dialog.open) { dialog.close(); } }
        document.querySelectorAll('[data-hero-video]').forEach(function (button) {
            button.addEventListener('click', function () {
                var iframe = document.createElement('iframe');
                iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(button.dataset.heroVideo) + '?autoplay=1&rel=0';
                iframe.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
                iframe.allowFullscreen = true;
                iframe.title = button.textContent.trim();
                frame.replaceChildren(iframe);
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-hero-video-close]').addEventListener('click', close);
        dialog.addEventListener('click', function (event) { if (event.target === dialog) { close(); } });
        dialog.addEventListener('close', function () { frame.innerHTML = ''; });
    })();
</script>
