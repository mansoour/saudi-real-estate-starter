@php
    $search = app(\App\Branding\SearchAppearance::class);
@endphp
<x-layouts.public :title="$search->homeTitle()">
    {{-- What search engines show for the site: its name, the home page's description, the organisation's logo. --}}
    @push('head')
        <meta name="description" content="{{ $search->homeDescription() }}">
        <meta property="og:description" content="{{ $search->homeDescription() }}">
        @foreach ($search->structuredData() as $data)
            <script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
        @endforeach
    @endpush
    @php
        $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
    @endphp

    @if ($homepage->enabled('hero'))
    @if ($hero)
        @include('public._hero')
    @else
    {{-- Hero (shown when the animated hero is switched off in Admin / Homepage) --}}
    <section class="relative overflow-hidden border-b border-gray-100" data-logo-hero data-floating-after data-test="home-intro">
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-brand-50/70 to-transparent" aria-hidden="true"></div>
        <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-24">
            <div class="hero-enter text-center lg:text-start">
                @include('public._hero-logo')
                <p class="inline-flex items-center gap-2 rounded-full bg-brand-50 px-3 py-1 text-sm font-medium text-brand-700 ring-1 ring-brand-100">
                    @svg('lucide-sparkles', 'h-4 w-4', ['aria-hidden' => 'true'])
                    {{ $homepage->text('public.home.eyebrow') }}
                </p>
                <h1 class="mt-5 font-display text-3xl font-bold leading-tight text-gray-900 sm:text-5xl">
                    {{ $homepage->text('public.home.headline') }}
                </h1>
                <p class="mt-6 text-lg text-gray-600">{{ $homepage->text('public.home.intro') }}</p>

                <div class="mt-8 flex flex-wrap items-center justify-center gap-3 lg:justify-start">
                    <a href="{{ route('dashboard', ['path' => 'start']) }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-5 py-3 font-medium text-on-primary shadow-sm hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                        {{ $homepage->text('public.home.cta_start') }}
                        @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
                    </a>
                    @if (! auth()->check() && ($registrationOpen ?? true))
                        <a href="{{ route('register') }}" class="rounded-md bg-accent px-5 py-3 font-medium text-on-accent ring-1 ring-brand-200 hover:bg-accent/90">
                            {{ $homepage->text('public.home.cta_register') }}
                        </a>
                    @endif
                </div>
            </div>

            {{-- A sample of what the app looks like (illustration only). --}}
            <div class="hero-enter hero-enter-late relative mx-auto w-full max-w-md" aria-hidden="true">
                <div class="absolute -inset-4 rounded-3xl bg-brand-100/60 blur-2xl"></div>
                <div class="relative rounded-2xl border border-gray-200 bg-white p-6 shadow-xl">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $homepage->text('public.home.preview.label') }}</p>
                    <p class="mt-1 font-display text-lg font-semibold text-gray-900">{{ $homepage->text('public.home.preview.title') }}</p>
                    <ol class="mt-5 space-y-3">
                        @foreach (['done' => 'circle-check', 'done2' => 'circle-check', 'now' => 'circle-dot', 'next' => 'circle'] as $step => $icon)
                            <li @class([
                                'flex items-center gap-3 rounded-lg px-3 py-2 text-sm',
                                'bg-brand-50 font-medium text-brand-800' => $step === 'now',
                                'text-gray-700' => $step !== 'now',
                            ])>
                                @svg('lucide-'.$icon, ['class' => 'h-5 w-5 shrink-0 '.(str_starts_with($step, 'done') ? 'text-green-600' : 'text-brand-600')])
                                {{ $homepage->text("public.home.preview.steps.{$step}") }}
                            </li>
                        @endforeach
                    </ol>
                    <div class="mt-5 flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        @svg('lucide-calendar-clock', 'h-4 w-4 shrink-0')
                        {{ $homepage->text('public.home.preview.deadline') }}
                    </div>
                </div>
            </div>
        </div>
    </section>
    @endif

    @endif

    {{-- The shop: its categories and featured products (Admin, Homepage; shown while the shop is open). --}}
    @if ($storeCategories->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8" aria-labelledby="home-categories-title" data-test="home-categories">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="home-categories-title" class="font-display text-2xl font-bold text-gray-900">{{ __('store.home.categories') }}</h2>
            <a href="{{ route('shop.index') }}" class="text-sm font-semibold text-brand-700 hover:underline">{{ __('store.home.shop_all') }}</a>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
            @foreach ($storeCategories as $category)
                <a href="{{ route('shop.category', $category->slug) }}" class="group relative flex aspect-[4/3] items-end overflow-hidden rounded-2xl border border-gray-200 bg-brand-50 p-4">
                    @if ($category->image_path)<img src="{{ route('media.store-category', $category) }}?w=480" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition group-hover:scale-105"><span class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent" aria-hidden="true"></span>@endif
                    <span @class(['relative font-semibold', 'text-white' => $category->image_path, 'text-brand-900' => ! $category->image_path])>{{ $category->localized('name') }}</span>
                </a>
            @endforeach
        </div>
    </section>
    @endif

    @if ($featuredProducts->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8" aria-labelledby="home-products-title" data-test="home-products">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="home-products-title" class="font-display text-2xl font-bold text-gray-900">{{ __('store.home.products') }}</h2>
            <a href="{{ route('shop.index') }}" class="text-sm font-semibold text-brand-700 hover:underline">{{ __('store.home.shop_all') }}</a>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($featuredProducts as $product)
                @include('store._product-card', ['product' => $product])
            @endforeach
        </div>
    </section>
    @endif

    @if ($homepage->enabled('stats'))
    {{--
        Live counts. Opaque and one layer above the hero, so the hero's
        figure can sink behind it. Only the counts fade in: the section's own surface stays solid,
        or the figure would show through it during that fade on the first scroll.
    --}}
    <section aria-labelledby="stats-title" class="relative z-10 border-b border-gray-100 bg-white">
        <h2 id="stats-title" class="sr-only">{{ $homepage->text('public.home.stats.title') }}</h2>
        <ul data-reveal class="mx-auto grid max-w-6xl grid-cols-2 gap-6 px-4 py-10 sm:px-6 md:grid-cols-4 lg:px-8" data-test="home-stats">
            @foreach (array_intersect_key(['members' => 'users', 'threads' => 'messages-square', 'posts' => 'newspaper', 'plans' => 'badge-dollar-sign'], array_flip(array_diff($homepage->section('stats')['metrics'], app(\App\Support\SitePages::class)->url('community') ? [] : ['threads'], app(\App\Support\SitePages::class)->url('blog') ? [] : ['posts']))) as $stat => $icon)
                <li class="flex items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">@svg('lucide-'.$icon, 'h-5 w-5', ['aria-hidden' => 'true'])</span>
                    <div>
                        <p class="font-display text-2xl font-bold text-gray-900 tabular-nums">@php($shown = $homepage->statValue($stat, (int) $stats[$stat]))<span class="sr-only">{{ $number($shown) }}</span><span aria-hidden="true" @if ($homepage->section('stats')['animate']) data-count="{{ $shown }}" @endif>{{ $number($shown) }}</span></p>
                        <p class="text-sm text-gray-600">{{ $homepage->text("public.home.stats.{$stat}") }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    @endif

    @if ($homepage->enabled('features'))
        @include('public._how-we-help')
    @endif

    @if ($homepage->enabled('steps'))
        @include('public._journey-tools')
    @endif

    @if ($homepage->enabled('pricing') && $plans->isNotEmpty())
        @include('public._plans')
    @endif

    @if ($banner)
        <div class="home-section-soft">
        <div data-reveal class="home-section-inner mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8" data-test="home-banner">
            @if ($banner['link'])<a href="{{ $banner['link'] }}" class="block rounded-3xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-600" aria-label="{{ __('public.home.banner_link') }}">@endif
            <img src="{{ $banner['url'] }}" alt="{{ __('public.home.banner_alt') }}" width="{{ $banner['width'] }}" height="{{ $banner['height'] }}" loading="lazy" decoding="async" class="block h-auto w-full rounded-3xl">
            @if ($banner['link'])</a>@endif
        </div>
        </div>
    @endif
    @if ($homepage->enabled('testimonials'))
    @include('public._testimonials')

    @endif

    @if ($homepage->enabled('community') && app(\App\Support\SitePages::class)->url('community'))
    {{-- Community --}}
    <section data-reveal class="home-section-soft" aria-labelledby="community-title">
        <div class="home-section-inner mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-8 rounded-2xl border border-gray-200 bg-white p-8 md:grid-cols-[1fr_auto]">
                <div class="flex items-center gap-5">
                    <span class="hidden h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-brand-600 text-on-primary sm:flex">@svg('lucide-messages-square', 'h-7 w-7', ['aria-hidden' => 'true'])</span>
                    <div>
                        <h2 id="community-title" class="font-display text-2xl font-bold text-gray-900">{{ $homepage->text('public.home.community_title') }}</h2>
                        <p class="mt-2 max-w-2xl text-gray-600">{{ $homepage->text('public.home.community_body') }}</p>
                    </div>
                </div>
                @if (app(\App\Support\SitePages::class)->url('community'))
                <a href="{{ route('community.index') }}" class="inline-flex items-center justify-center gap-2 rounded-md bg-primary px-5 py-3 font-medium text-on-primary hover:bg-primary/90">
                    {{ $homepage->text('public.home.community_cta') }} @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
                </a>
                @endif
            </div>
        </div>
    </section>

    @endif

    @if ($homepage->enabled('faq'))
    {{-- Questions (Admin → Questions, those marked for the home page) --}}
    @php($faqs = \App\Models\Faq::query()->shown()->where('on_home', true)->get())
    @if ($faqs->isNotEmpty())
    <section data-reveal class="home-section-surface border-t border-gray-200" aria-labelledby="faq-title">
        <div class="home-section-inner mx-auto grid max-w-6xl items-start gap-8 px-4 sm:px-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-16 lg:px-8">
            <div class="max-w-md">
                <h2 id="faq-title" class="font-display text-3xl font-bold text-gray-900 sm:text-4xl">{{ $homepage->text('public.home.faq_title') }}</h2>
                <p class="mt-4 leading-relaxed text-gray-600">{{ $homepage->text('public.home.faq_intro') }}</p>
                @if (app(\App\Support\SitePages::class)->url('help'))
                <div class="mt-6 flex flex-wrap items-center gap-3 text-sm">
                    <span class="text-gray-600">{{ $homepage->text('public.home.faq_more') }}</span>
                    <a href="{{ route('help') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-brand-600 px-4 py-2 font-medium text-brand-700 hover:bg-brand-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        {{ $homepage->text('public.home.faq_help') }} @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
                    </a>
                </div>
                @endif
            </div>
            <div class="min-w-0" data-test="home-faq-list" data-accordion>
                @foreach ($faqs as $faq)
                    <details class="home-faq-row group" name="home-faq" data-test="faq" data-animate>
                        <summary class="home-faq-summary flex cursor-pointer list-none items-start justify-between gap-5 p-5 font-semibold leading-relaxed text-gray-900 sm:p-6">
                            <span class="min-w-0">{{ $faq->localized('question') }}</span>
                            <span class="home-faq-toggle mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-gray-400 text-gray-600" aria-hidden="true">
                                @svg('lucide-plus', 'h-4 w-4 group-open:hidden', ['aria-hidden' => 'true'])
                                @svg('lucide-minus', 'hidden h-4 w-4 group-open:block', ['aria-hidden' => 'true'])
                            </span>
                        </summary>
                        <div><p class="whitespace-pre-line px-5 pb-6 pe-[4.5rem] text-sm leading-loose text-gray-600 sm:px-6 sm:pe-20">{{ $faq->localized('answer') }}</p></div>
                    </details>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    @endif

    @if ($homepage->enabled('final'))
    {{-- Closing call to action --}}
    @php($finalBackground = $homepage->finalBackground())
    <section class="final-cta-section" aria-labelledby="final-title" data-test="home-final-cta">
        @if ($finalBackground)
            {{-- The picture staff chose (Homepage → Closing), darkened so the words stay readable. --}}
            <img src="{{ $finalBackground['url'] }}" alt="" width="{{ $finalBackground['width'] }}" height="{{ $finalBackground['height'] }}" loading="lazy" decoding="async" class="final-cta-background" data-test="final-background-image">
            <div class="final-cta-shade" style="opacity: {{ $finalBackground['overlay'] / 100 }}" aria-hidden="true"></div>
        @endif
        <div class="final-cta-glow" aria-hidden="true"></div>
        <div class="final-cta-inner mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div data-reveal class="final-cta-copy text-center">
                <span class="final-cta-badge mx-auto mb-7 flex h-14 w-14 items-center justify-center rounded-full bg-accent text-on-accent" aria-hidden="true">
                    @svg('lucide-rocket', 'h-6 w-6', ['aria-hidden' => 'true'])
                </span>
                <h2 id="final-title" class="font-display text-2xl font-bold sm:text-3xl">{{ $homepage->text('public.home.final_title') }}</h2>
                <p class="mx-auto mt-4 max-w-xl leading-relaxed opacity-80">{{ $homepage->text('public.home.final_body') }}</p>
                <a href="{{ route('dashboard', ['path' => 'start']) }}" class="mt-8 inline-flex items-center gap-2 rounded-md bg-accent px-5 py-3 font-medium text-on-accent hover:bg-accent/90">
                    {{ $homepage->text('public.home.final_cta') }}
                    <span class="final-cta-arrow" aria-hidden="true">@svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
                </a>
                <p class="mx-auto mt-6 max-w-xl text-xs leading-relaxed opacity-75">{{ $homepage->text('public.home.notice') }}</p>
            </div>
        </div>
    </section>
    @endif

</x-layouts.public>
