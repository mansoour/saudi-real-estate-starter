@php
    $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
    $brand = app(\App\Branding\Branding::class)->name();
    $steps = ['signup' => 'user-plus', 'setup' => 'settings-2', 'grow' => 'trending-up'];
@endphp
@push('head')
    <meta name="description" content="{{ __('public.about.meta_description', ['brand' => $brand]) }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ __('public.about.title', ['brand' => $brand]) }}">
    <meta property="og:description" content="{{ __('public.about.meta_description', ['brand' => $brand]) }}">
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'AboutPage',
        'name' => __('public.about.title', ['brand' => $brand]),
        'url' => route('about'),
        'description' => __('public.about.meta_description', ['brand' => $brand]),
        'mainEntity' => ['@type' => 'Organization', 'name' => $brand, 'url' => url('/')],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush

<x-layouts.public :title="__('public.about.title', ['brand' => $brand])">
    <div class="public-canvas">
    <div class="mx-auto max-w-6xl space-y-12 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <x-public-page-heading :title="__('public.about.headline')" :intro="__('public.about.intro', ['brand' => $brand])" icon="compass" illustration="about" data-test="about-hero">
            <div class="public-heading-actions">
                <a href="{{ route('dashboard', ['path' => 'start']) }}" class="public-heading-button public-heading-button--primary">
                    {{ __('public.about.cta_start') }} @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
                </a>
                <a href="#how-it-works" class="public-heading-button public-heading-button--secondary">
                    {{ __('public.about.cta_how') }} @svg('lucide-arrow-down', 'button-arrow button-arrow--down h-4 w-4', ['aria-hidden' => 'true'])
                </a>
            </div>
        </x-public-page-heading>

        {{-- Our story: the promise on a dark band, then the problem, the gap and the answer. --}}
        <section data-reveal aria-labelledby="about-story-title" class="relative overflow-hidden rounded-[2rem] bg-gradient-to-br from-brand-900 via-brand-800 to-brand-700 p-6 text-white sm:p-10" data-test="about-story">
            <div class="pointer-events-none absolute -end-24 -top-24 h-72 w-72 rounded-full bg-accent/20 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-32 -start-20 h-72 w-72 rounded-full bg-accent/10 blur-3xl" aria-hidden="true"></div>
            <div class="relative grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:items-end">
                <div>
                    <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-accent ring-1 ring-white/15">@svg('lucide-sprout', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('public.about.story_kicker') }}</span>
                    <h2 id="about-story-title" class="mt-4 font-display text-3xl font-bold leading-tight sm:text-4xl">{{ __('public.about.story_title', ['brand' => $brand]) }}</h2>
                </div>
                <blockquote class="text-lg font-semibold leading-relaxed text-white/90 sm:text-xl">
                    <span class="font-display text-5xl leading-none text-accent" aria-hidden="true">“</span>{{ __('public.about.story_quote') }}
                </blockquote>
            </div>
            <ol class="relative mt-8 grid gap-4 md:grid-cols-3">
                @foreach (['problem' => 'map', 'withheld' => 'triangle-alert', 'answer' => 'bell-ring'] as $part => $icon)
                    <li data-reveal style="--reveal-delay: {{ $loop->index * 90 }}ms" @class([
                        'flex flex-col rounded-3xl p-5 ring-1 backdrop-blur-sm',
                        'bg-white/[.06] ring-white/10' => $part !== 'answer',
                        'bg-accent text-brand-900 ring-accent' => $part === 'answer',
                    ])>
                        <div class="flex items-center justify-between gap-3">
                            <span @class(['text-xs font-bold uppercase tracking-wide', 'text-accent' => $part !== 'answer', 'text-brand-800' => $part === 'answer'])>{{ __("public.about.story_labels.{$part}") }}</span>
                            <span @class(['flex h-10 w-10 items-center justify-center rounded-2xl', 'bg-white/10 text-accent' => $part !== 'answer', 'bg-brand-900 text-accent' => $part === 'answer']) aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                        </div>
                        <p @class(['mt-4 text-sm leading-relaxed', 'text-white/80' => $part !== 'answer', 'font-medium text-brand-900' => $part === 'answer'])>{{ __("public.about.story.{$part}", ['brand' => $brand]) }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        <section aria-labelledby="about-stats-title">
            <h2 id="about-stats-title" class="sr-only">{{ __('public.home.stats.title') }}</h2>
            <dl class="grid grid-cols-2 gap-4 md:grid-cols-4" data-test="about-stats">
                @foreach (['members' => ['users', 'from-brand-700 to-brand-500'], 'threads' => ['messages-square', 'from-brand-600 to-accent'], 'posts' => ['newspaper', 'from-brand-600 to-accent'], 'plans' => ['badge-dollar-sign', 'from-brand-800 to-brand-500']] as $stat => [$icon, $tone])
                    {{-- The icon beside the number and its label, as on the cards below; the number counts up when it comes into view. --}}
                    <div data-reveal style="--reveal-delay: {{ $loop->index * 70 }}ms" class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 rounded-3xl border border-gray-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md sm:p-5 dark:bg-surface">
                        <span class="row-span-2 flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br {{ $tone }} text-white shadow-sm" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                        <dt class="col-start-2 row-start-2 text-sm leading-snug text-gray-600">{{ __("public.home.stats.{$stat}") }}</dt>
                        <dd class="col-start-2 row-start-1 font-display text-2xl font-bold leading-tight tabular-nums text-brand-700 sm:text-3xl"><span class="sr-only">{{ $number($stats[$stat]) }}</span><span aria-hidden="true" data-count="{{ $stats[$stat] }}">{{ $number($stats[$stat]) }}</span></dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section aria-labelledby="about-offers-title" data-test="about-offers">
            <div data-reveal class="max-w-2xl">
                <x-public-section-title id="about-offers-title" icon="layout-grid" class="text-2xl sm:text-3xl">{{ __('public.about.offers_title', ['brand' => $brand]) }}</x-public-section-title>
                <p class="mt-3 leading-relaxed text-gray-600">{{ __('public.about.offers_kicker') }}</p>
            </div>
            <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (array_filter(['tasks' => 'list-checks', 'onboarding' => 'route', 'assistant' => 'sparkles', 'billing' => 'credit-card', 'notifications' => 'bell-ring', 'extension' => 'puzzle', 'community' => 'users', 'languages' => 'languages'], fn (string $icon, string $offer) => $offer !== 'community' || app(\App\Support\SitePages::class)->url('community'), ARRAY_FILTER_USE_BOTH) as $offer => $icon)
                    @php
                        $tone = ['from-brand-700 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500', 'from-brand-800 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500'][$loop->index % 8];
                    @endphp
                    {{-- The icon beside the title, the description underneath at full width. --}}
                    <li data-reveal style="--reveal-delay: {{ ($loop->index % 4) * 70 }}ms" class="flex flex-col rounded-3xl border border-gray-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:bg-surface">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br {{ $tone }} text-white shadow-sm" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                            <h3 class="font-bold leading-snug text-brand-700">{{ __("public.about.offers.{$offer}.title") }}</h3>
                        </div>
                        <p class="mt-3 text-sm leading-relaxed text-gray-600">{{ __("public.about.offers.{$offer}.body") }}</p>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- How it works: dark steps with accent numbers, as on the Chrome extension page. --}}
        <section id="how-it-works" aria-labelledby="how-title" class="scroll-mt-24">
            <div data-reveal class="max-w-2xl">
                <x-public-section-title id="how-title" icon="footprints" class="text-2xl sm:text-3xl">{{ __('public.how.title') }}</x-public-section-title>
                <p class="mt-3 leading-relaxed text-gray-600">{{ __('public.about.offers_intro') }}</p>
            </div>
            <ol class="mt-6 grid gap-4 md:grid-cols-3" data-test="about-steps">
                @foreach (array_keys($steps) as $step)
                    <li data-reveal style="--reveal-delay: {{ $loop->index * 90 }}ms" class="relative flex flex-col overflow-hidden rounded-3xl bg-gradient-to-br from-brand-800 to-brand-600 p-6 text-white shadow-sm">
                        <div class="pointer-events-none absolute -end-10 -top-10 h-32 w-32 rounded-full bg-accent/15 blur-2xl" aria-hidden="true"></div>
                        <div class="relative flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-accent font-display text-lg font-bold text-brand-900" aria-hidden="true">{{ $number($loop->iteration) }}</span>
                            <h3 class="text-lg font-bold">{{ __("public.about.steps.{$step}.title") }}</h3>
                        </div>
                        <p class="relative mt-3 text-sm leading-relaxed text-white/85">{{ __("public.about.steps.{$step}.body", ['brand' => $brand]) }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- The Chrome extension's video, when one is set (Admin → Chrome extension → Settings). --}}
        <x-extension-video id="about-video-title" test="about-video" data-reveal />

        {{-- Principles in one card, beside a dark note on what the service is not, as on the Chrome extension page. --}}
        <section aria-labelledby="about-principles-title" class="grid gap-6 lg:grid-cols-3" data-test="about-principles">
            <div class="public-surface-card rounded-3xl p-6 sm:p-8 lg:col-span-2">
                <h2 id="about-principles-title" class="text-sm font-semibold text-brand-700">{{ __('public.about.principles_kicker') }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ __('public.about.principles_intro', ['brand' => $brand]) }}</p>
                <dl class="card-text divide-y divide-gray-100 !py-1">
                    @foreach (['simple' => 'sparkles', 'privacy' => 'lock-keyhole', 'bilingual' => 'languages', 'support' => 'heart-handshake'] as $principle => $icon)
                        <div class="flex items-center gap-3 py-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-accent/25 text-brand-700" aria-hidden="true">@svg('lucide-'.$icon, 'h-4 w-4')</span>
                            <div class="grid flex-1 gap-1 sm:grid-cols-3 sm:gap-4">
                                <dt class="font-semibold text-gray-900">{{ __("public.about.principles.{$principle}.title") }}</dt>
                                <dd class="text-sm leading-relaxed text-gray-600 sm:col-span-2">{{ __("public.about.principles.{$principle}.body") }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>
            <div class="relative flex flex-col self-start overflow-hidden rounded-3xl bg-primary p-6 text-on-primary sm:p-8" role="note">
                <div class="pointer-events-none absolute -end-16 -top-16 h-48 w-48 rounded-full bg-accent/25 blur-2xl" aria-hidden="true"></div>
                <x-public-section-title icon="info" dark class="relative text-xl">{{ __('public.how.limits_title') }}</x-public-section-title>
                <p class="relative mt-4 text-sm leading-relaxed text-on-primary/90">{{ __('public.how.intro') }}</p>
                <a href="{{ route('terms') }}" class="relative mt-6 inline-flex items-center gap-1 text-sm font-semibold text-accent underline-offset-4 hover:underline">{{ __('legal.terms.title') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            </div>
        </section>

        <section data-reveal aria-labelledby="about-cta-title" class="flex flex-col gap-6 rounded-3xl bg-primary p-6 text-on-primary sm:p-8 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <x-public-section-title id="about-cta-title" icon="rocket" dark class="text-2xl">{{ __('public.about.final_title') }}</x-public-section-title>
                <p class="mt-2 max-w-xl leading-relaxed text-on-primary/80">{{ __('public.about.final_body') }}</p>
            </div>
            <div class="flex shrink-0 flex-wrap gap-3">
                <a href="{{ route('dashboard', ['path' => 'start']) }}" class="rounded-xl bg-accent px-5 py-3 font-semibold text-on-accent transition hover:bg-accent/90">{{ __('public.about.cta_start') }}</a>
                <a href="{{ route('contact') }}" class="rounded-xl border border-white/30 px-5 py-3 font-semibold transition hover:bg-white/10">{{ __('public.about.cta_contact') }}</a>
            </div>
        </section>
    </div>
    </div>
</x-layouts.public>
