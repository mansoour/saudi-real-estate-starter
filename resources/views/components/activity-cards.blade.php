{{--
    Live cards (Settings → Engagement). Real ones: something a visitor did after this page opened (a viewing
    booked, interest in a property, a favourite saved, a valuation asked for, an order placed), checked every few
    seconds and shown once as it happens, never who did it.
    Sample ones, when switched on: one of those about a listed property, every few minutes (a little earlier or later each time).
    A visitor's first card, when switched on: on their first visit, one card a set number of minutes after their first page
    (counted across pages, once per browser); the usual timing takes over after it.
    Each card slides in, stays a few seconds and slides away. Plain script, so it also works on the Vue page.
--}}
@php
    $settings = app(\App\Settings\SettingsService::class);
    $real = (bool) $settings->get('engagement.activity_cards');
    $samples = (bool) $settings->get('engagement.activity_samples');
    $first = (bool) $settings->get('engagement.first_card');
    // Where this page belongs, for the "show on" setting.
    $area = match (true) {
        request()->routeIs('home') => 'home',
        request()->routeIs('blog.*') => 'blog',
        request()->routeIs('dashboard') => 'app',
        default => 'website',
    };
    $audience = $settings->get('engagement.activity_audience');
    $shown = in_array($area, (array) $settings->get('engagement.activity_pages'), true)
        && ($audience === 'all' || ($audience === 'members') === auth()->check());
@endphp
@if (($real || $samples || $first) && $shown)
    <div id="activity-card" role="status" aria-live="polite" hidden data-test="activity-card"
         data-source="{{ route('live.activity') }}" data-real="{{ $real ? '1' : '0' }}"
         data-show="{{ (int) $settings->get('engagement.activity_seconds') * 1000 }}"
         data-check="{{ (int) $settings->get('engagement.activity_check_seconds') * 1000 }}"
         data-sample="{{ $samples ? (int) $settings->get('engagement.activity_sample_minutes') * 60000 : 0 }}"
         data-first="{{ $first ? (int) $settings->get('engagement.first_card_minutes') * 60000 : -1 }}"
         class="activity-card fixed bottom-4 start-4 z-30 flex w-80 max-w-[calc(100vw-2rem)] items-center gap-3 rounded-2xl border border-gray-200 bg-white p-3 shadow-[0_10px_28px_-12px_rgb(0_0_0/.2)]">
        <span class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-800 text-accent" aria-hidden="true">
            @foreach (['viewing_booked' => 'calendar-check', 'interest_shown' => 'heart-handshake', 'favorite_added' => 'heart', 'valuation_requested' => 'calculator'] as $type => $icon)
                <span data-icon="{{ $type }}" @if (! $loop->first) hidden @endif>@svg('lucide-'.$icon, 'h-5 w-5')</span>
            @endforeach
            <span class="absolute -end-0.5 -top-0.5 h-2.5 w-2.5 rounded-full bg-accent ring-2 ring-white"></span>
        </span>
        <p class="min-w-0 flex-1 text-sm">
            <span data-text class="block font-medium text-gray-800"></span>
            <span class="block text-xs text-gray-500">{{ __('ui.live.just_now') }}</span>
        </p>
        <button type="button" data-close class="text-gray-400 hover:text-gray-700" aria-label="{{ __('ui.live.close') }}">@svg('lucide-x', 'h-4 w-4', ['aria-hidden' => 'true'])</button>
    </div>
    <script>
        (function () {
            var card = document.getElementById('activity-card');
            try { if (sessionStorage.getItem('activity-cards-off') === '1') { return; } } catch (e) {}
            var showFor = +card.dataset.show, queue = [], busy = false, stopped = false, since = null, sample = null, timers = [];
            // A first visit: when it began (kept across pages), until the first card has shown.
            var firstAt = null;
            if (+card.dataset.first >= 0) {
                try {
                    if (localStorage.getItem('activity-first-shown') !== '1') {
                        firstAt = +localStorage.getItem('activity-first-at') || Date.now();
                        localStorage.setItem('activity-first-at', String(firstAt));
                    }
                } catch (e) {}
            }

            function next() {
                if (busy || stopped || !queue.length) { return; }
                var event = queue.shift();
                busy = true;
                card.querySelector('[data-text]').textContent = event.text;
                card.querySelectorAll('[data-icon]').forEach(function (icon) { icon.hidden = icon.dataset.icon !== event.type; });
                card.classList.remove('is-leaving');
                // The cookie notice sits in the same corner: while it is open, the card goes just above it.
                var notice = document.getElementById('cookie-notice');
                card.style.bottom = notice ? (notice.offsetHeight + 24) + 'px' : '';
                card.hidden = false;
                timers.push(setTimeout(function () {
                    card.classList.add('is-leaving');
                    timers.push(setTimeout(function () { card.hidden = true; busy = false; next(); }, 400));
                }, showFor));
            }
            function check() {
                var url = card.dataset.source + (since ? '?since=' + encodeURIComponent(since) : '');
                fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (body) {
                        if (!body) { return; }
                        // The first answer only sets "now": nothing from before this page opened is shown.
                        if (since) { queue = queue.concat(body.data || []); next(); }
                        since = body.now;
                        if (body.samples && !sample) {
                            sample = body.samples;
                            // A new visitor gets their one card first; the usual samples follow it.
                            if (firstAt !== null) { scheduleFirst(); } else { scheduleSample(); }
                        }
                    })
                    .catch(function () {});
            }
            function sampleCard() {
                var name = sample.names[Math.floor(Math.random() * sample.names.length)];
                var types = Object.keys(sample.texts);
                var type = types[Math.floor(Math.random() * types.length)];
                return { type: type, text: sample.texts[type].replace(':name', name) };
            }
            function scheduleFirst() {
                if (!sample.names.length) { return; }
                timers.push(setTimeout(function () {
                    if (stopped) { return; }
                    queue.push(sampleCard());
                    next();
                    firstAt = null;
                    try { localStorage.setItem('activity-first-shown', '1'); } catch (e) {}
                    scheduleSample();
                }, Math.max(0, firstAt + (+card.dataset.first) - Date.now())));
            }
            function scheduleSample() {
                var every = +card.dataset.sample;
                if (!every || !sample.names.length || stopped) { return; }
                // Somewhere between half and one and a half times the chosen interval.
                timers.push(setTimeout(function () {
                    queue.push(sampleCard());
                    next();
                    scheduleSample();
                }, every * (0.5 + Math.random())));
            }
            card.querySelector('[data-close]').addEventListener('click', function () {
                stopped = true;
                card.hidden = true;
                timers.forEach(clearTimeout);
                try { sessionStorage.setItem('activity-cards-off', '1'); } catch (e) {}
            });
            // Starts ten seconds after the page has loaded, so it never competes with what the page needs first.
            function start() {
                check();
                if (card.dataset.real === '1') {
                    timers.push(setInterval(function () { if (!document.hidden && !stopped) { check(); } }, +card.dataset.check));
                }
            }
            if (document.readyState === 'complete') { timers.push(setTimeout(start, 10000)); }
            else { window.addEventListener('load', function () { timers.push(setTimeout(start, 10000)); }, { once: true }); }
        })();
    </script>
@endif
