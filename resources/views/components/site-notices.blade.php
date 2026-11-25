{{-- Site notices (Admin → Site notices) at one position, above or below the header. Dismissing is remembered in this browser; plain script so it also works on the Vue page, which does not load Alpine. --}}
@props(['position' => 'above'])
@php($notices = \App\Models\SiteNotice::showing($position))
@foreach ($notices as $notice)
    <div id="site-notice-{{ $notice['id'] }}" role="region" aria-label="{{ __('ui.notices.label') }}" data-test="site-notice" data-notice="{{ $notice['id'] }}"
         @class([
             'relative z-40 px-4 py-2 text-center text-sm',
             'bg-brand-600 text-on-primary' => $notice['tone'] === 'info',
             'bg-green-600 text-white' => $notice['tone'] === 'success',
             'bg-amber-300 text-amber-950' => $notice['tone'] === 'warning',
             'bg-red-600 text-white' => $notice['tone'] === 'urgent',
         ])>
        <p class="mx-auto max-w-5xl pe-6 ps-6">
            <span dir="auto">{{ $notice['message'] }}</span>
            @if ($notice['link_url'])
                <a href="{{ $notice['link_url'] }}" class="ms-2 font-semibold underline underline-offset-2">{{ $notice['link_label'] ?: __('ui.notices.more') }}</a>
            @endif
        </p>
        @if ($notice['dismissible'])
            <button type="button" class="absolute end-2 top-1/2 -translate-y-1/2 rounded p-1 opacity-80 hover:opacity-100" aria-label="{{ __('ui.notices.dismiss') }}" data-notice-dismiss="{{ $notice['id'] }}">
                @svg('lucide-x', 'h-4 w-4', ['aria-hidden' => 'true'])
            </button>
        @endif
    </div>
@endforeach
@if ($notices !== [])
    <script>
        (function () {
            var read = function (id) { try { return localStorage.getItem('saas.notice.' + id); } catch (e) { return null; } };
            document.querySelectorAll('[data-notice]').forEach(function (bar) {
                if (read(bar.dataset.notice)) { bar.remove(); }
            });
            document.querySelectorAll('[data-notice-dismiss]').forEach(function (button) {
                button.addEventListener('click', function () {
                    try { localStorage.setItem('saas.notice.' + button.dataset.noticeDismiss, '1'); } catch (e) {}
                    document.getElementById('site-notice-' + button.dataset.noticeDismiss).remove();
                });
            });
        })();
    </script>
@endif
