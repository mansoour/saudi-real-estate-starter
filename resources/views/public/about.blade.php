{{--
    About us: a hero with the office's figures and a picture with its licence card, the range of services with the
    office's story, the six services as cards, the promise, how it works as a row of steps, and the common questions.
    Figures follow Admin → Home page → Statistics; questions follow Admin → FAQs.
--}}
@php
    $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
    $brand = app(\App\Branding\Branding::class)->name();
    $pages = app(\App\Support\SitePages::class);
    $falLicence = app(\App\Settings\SettingsService::class)->get('contact.fal_licence');
    $catalog = app(\App\Support\RealEstateCatalog::class);
    $metrics = $homepage->enabled('stats') ? array_slice(array_values(array_diff($homepage->section('stats')['metrics'], $pages->url('blog') ? [] : ['posts'])), 0, 3) : [];
    $listed = $homepage->statValue('properties', (int) $stats['properties']);
    $topCities = array_slice($byCity, 0, 3, true);
    $services = [
        'sale' => ['tag', route('properties.sale')],
        'rent' => ['key-round', route('properties.rent')],
        'viewing' => ['calendar-clock', route('properties.index')],
        'wanted' => ['search', $pages->url('wanted')],
        'listing' => ['house-plus', $pages->url('listing')],
        'valuation' => ['calculator', $pages->url('valuation')],
    ];
    $services = array_filter($services, fn (array $service) => $service[1] !== null);
    $steps = ['search', 'visit', 'offer', 'close'];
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
    {{-- Hero: who we are, two ways in, the figures; the picture with the licence card on it. --}}
    <section class="about-hero" data-test="about-hero">
        <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-14 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-20">
            <div data-reveal>
                <p class="home-pill">{{ __('public.about.kicker', ['brand' => $brand]) }}</p>
                <h1 class="mt-5 font-display text-4xl font-black leading-tight text-gray-900 sm:text-5xl">{{ __('public.about.headline_lead') }}<span class="text-brand-600">{{ __('public.about.headline_accent') }}</span></h1>
                <p class="mt-5 max-w-lg leading-relaxed text-gray-600">{{ __('public.about.intro', ['brand' => $brand]) }}</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('properties.index') }}" class="home-btn">{{ __('public.about.cta_start') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
                    <a href="{{ route('contact') }}" class="about-btn-outline">{{ __('public.about.cta_contact') }}</a>
                </div>
                @if ($metrics !== [])
                    <dl class="mt-10 flex flex-wrap gap-y-4" data-test="about-stats">
                        @foreach ($metrics as $stat)
                            @php($shown = $homepage->statValue($stat, (int) ($stats[$stat] ?? 0)))
                            <div @class(['pe-6 sm:pe-8', 'border-s border-gray-300 ps-6 sm:ps-8' => ! $loop->first])>
                                <dd class="font-display text-3xl font-bold tabular-nums text-gray-900"><span class="sr-only">{{ $number($shown) }}</span><span aria-hidden="true" data-count="{{ $shown }}">{{ $number($shown) }}</span>+</dd>
                                <dt class="mt-1 text-sm text-gray-600">{{ __("public.home.stats.{$stat}") }}</dt>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>
            <div data-reveal style="--reveal-delay: 120ms" class="about-photo about-photo--hero">
                <span class="about-photo__outline" aria-hidden="true"></span>
                <img src="{{ asset('images/home/about.webp') }}" alt="" width="1200" height="900" decoding="async" class="about-photo__image">
                <div class="about-float about-float--start" data-test="about-licence">
                    <p class="flex items-center justify-between gap-6 text-sm font-semibold text-gray-900">{{ __('public.about.licence_title') }} @svg('lucide-arrow-right', 'h-4 w-4 text-brand-600 rtl:rotate-180', ['aria-hidden' => 'true'])</p>
                    <div class="mt-3 flex items-center gap-3 border-t border-gray-100 pt-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-badge-check', 'h-4 w-4')</span>
                        <span class="min-w-0 text-xs leading-snug">
                            <span class="block font-semibold text-gray-900">{{ $falLicence ? __('public.about.licence_number', ['number' => $falLicence]) : $brand }}</span>
                            <span class="block text-gray-500">{{ __('public.about.licence_authority') }}</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="mx-auto max-w-6xl space-y-24 px-4 py-20 sm:px-6 lg:px-8">
        {{-- The range: a heading with the number listed now, then the story beside a picture with listings by city. --}}
        <section aria-labelledby="about-story-title" data-test="about-story">
            <div data-reveal class="flex flex-wrap items-end justify-between gap-6">
                <h2 class="max-w-xl font-display text-3xl font-bold leading-tight text-gray-900 sm:text-4xl">{{ __('public.about.range_title') }}</h2>
                <p class="ms-auto text-end">
                    <span class="block font-display text-4xl font-bold tabular-nums text-brand-600">{{ $number($listed) }}+</span>
                    <span class="mt-1 block text-sm text-gray-600">{{ __('public.about.range_figure') }}</span>
                </p>
            </div>
            <div class="mt-14 grid items-center gap-12 lg:grid-cols-2">
                <div data-reveal class="about-photo">
                    <span class="about-photo__outline about-photo__outline--top" aria-hidden="true"></span>
                    <img src="{{ asset('images/services/valuation.webp') }}" alt="" width="720" height="960" loading="lazy" decoding="async" class="about-photo__image aspect-[5/4]">
                    @if ($topCities !== [])
                        <div class="about-float about-float--bottom-start w-60">
                            <p class="text-sm font-semibold text-gray-900">{{ __('public.about.cities_card') }}</p>
                            <ul class="mt-3 space-y-2.5">
                                @foreach ($topCities as $city => $total)
                                    <li>
                                        <div class="flex items-center justify-between text-xs"><span class="text-gray-700">{{ $catalog->cityName($city) }}</span><span class="font-semibold tabular-nums text-gray-900">{{ $number($total) }}</span></div>
                                        <div class="mt-1 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-gradient-to-r from-brand-700 to-brand-500 rtl:bg-gradient-to-l" style="width: {{ max(8, round($total / max($topCities) * 100)) }}%"></div></div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                <div data-reveal style="--reveal-delay: 100ms">
                    <p class="home-pill">{{ __('public.about.story_kicker') }}</p>
                    <h2 id="about-story-title" class="mt-5 font-display text-3xl font-bold leading-tight text-gray-900 sm:text-4xl">{{ __('public.about.story_title', ['brand' => $brand]) }}</h2>
                    <p class="mt-5 leading-relaxed text-gray-600">{{ __('public.about.story_body') }}</p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ route('properties.index') }}" class="home-btn">{{ __('public.about.cta_start') }}</a>
                        <a href="#how-it-works" class="about-btn-outline">{{ __('public.about.cta_how') }}</a>
                    </div>
                </div>
            </div>
        </section>

        {{-- The services: six cards, the first on the brand green; the icon beside the title. --}}
        <section aria-labelledby="about-services-title" data-test="about-services">
            <div data-reveal class="mx-auto max-w-2xl text-center">
                <h2 id="about-services-title" class="font-display text-3xl font-bold text-gray-900 sm:text-4xl">{{ __('public.about.services_title') }}</h2>
                <p class="mt-3 leading-relaxed text-gray-600">{{ __('public.about.services_intro') }}</p>
            </div>
            <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($services as $service => [$icon, $url])
                    <li data-reveal style="--reveal-delay: {{ ($loop->index % 3) * 80 }}ms">
                        <a href="{{ $url }}" @class(['about-service group', 'about-service--featured' => $loop->first])>
                            <span class="flex items-center gap-3">
                                <span class="about-service__icon" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                                <span class="text-lg font-bold leading-snug">{{ __("public.about.services.{$service}.title") }}</span>
                            </span>
                            <span class="about-service__body mt-3 block text-sm leading-relaxed">{{ __("public.about.services.{$service}.body") }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- The promise, beside a picture with a request's progress. --}}
        <section aria-labelledby="about-promise-title" class="grid items-center gap-12 lg:grid-cols-2" data-test="about-promise">
            <div data-reveal>
                <p class="home-pill">{{ __('public.about.promise_kicker') }}</p>
                <h2 id="about-promise-title" class="mt-5 font-display text-3xl font-bold leading-tight text-gray-900 sm:text-4xl">{{ __('public.about.promise_title') }}</h2>
                <p class="mt-5 leading-relaxed text-gray-600">{{ __('public.about.promise_body') }}</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('properties.index') }}" class="home-btn">{{ __('public.about.cta_start') }}</a>
                    <a href="{{ route('contact') }}" class="about-btn-outline">{{ __('public.about.cta_contact') }}</a>
                </div>
            </div>
            <div data-reveal style="--reveal-delay: 100ms" class="about-photo">
                <span class="about-photo__outline about-photo__outline--top" aria-hidden="true"></span>
                <img src="{{ asset('images/services/sale.webp') }}" alt="" loading="lazy" decoding="async" class="about-photo__image aspect-[5/4]">
                <div class="about-float about-float--bottom-end w-64" aria-hidden="true">
                    <p class="text-sm font-semibold text-gray-900">{{ __('public.about.progress_title') }}</p>
                    <div class="mt-3 flex items-center gap-3 border-t border-gray-100 pt-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-800 to-brand-600 text-accent">@svg('lucide-calendar-check', 'h-4 w-4')</span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-xs font-semibold text-gray-900">{{ __('public.about.progress_step') }}</span>
                            <span class="mt-1.5 block h-1.5 rounded-full bg-gray-100"><span class="block h-1.5 w-2/3 rounded-full bg-gradient-to-r from-brand-700 to-accent rtl:bg-gradient-to-l"></span></span>
                        </span>
                    </div>
                </div>
            </div>
        </section>
    </div>

    {{-- How it works: the steps in a row that scrolls, the first on the brand green. --}}
    <section id="how-it-works" aria-labelledby="how-title" class="about-steps-band scroll-mt-24"
             x-data="{ move(direction) { const track = this.$refs.track; const step = track.firstElementChild.offsetWidth + 20; track.scrollBy({ left: direction * step * (document.dir === 'rtl' ? -1 : 1), behavior: 'smooth' }); } }">
        <div class="mx-auto max-w-6xl px-4 py-20 sm:px-6 lg:px-8">
            <div data-reveal class="flex flex-wrap items-end justify-between gap-6">
                <div class="max-w-xl">
                    <h2 id="how-title" class="font-display text-3xl font-bold leading-tight text-gray-900 sm:text-4xl">{{ __('public.about.how_title') }}</h2>
                    <p class="mt-3 leading-relaxed text-gray-600">{{ __('public.about.how_intro') }}</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" class="about-arrow" @click="move(-1)" aria-label="{{ __('ui.scroll_row.previous') }}">@svg('lucide-chevron-left', 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                    <button type="button" class="about-arrow" @click="move(1)" aria-label="{{ __('ui.scroll_row.next') }}">@svg('lucide-chevron-right', 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                </div>
            </div>
            <ol x-ref="track" class="no-scrollbar mt-10 flex snap-x snap-mandatory gap-5 overflow-x-auto scroll-smooth pb-2" data-test="about-steps">
                @foreach ($steps as $step)
                    <li @class(['about-step snap-start', 'about-step--featured' => $loop->first])>
                        <p class="about-step__label text-sm font-semibold">{{ __('public.about.step_label', ['number' => $number($loop->iteration)]) }}</p>
                        <h3 class="mt-1 text-lg font-bold">{{ __("public.about.steps.{$step}.title") }}</h3>
                        <p class="about-step__body mt-3 text-sm leading-relaxed">{{ __("public.about.steps.{$step}.body", ['brand' => $brand]) }}</p>
                        <span class="about-step__line" aria-hidden="true"></span>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- The common questions (Admin → FAQs), numbered, the first open. --}}
    @if ($faqs->isNotEmpty())
        <section aria-labelledby="about-faq-title" class="mx-auto grid max-w-6xl gap-10 px-4 py-20 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:px-8" data-test="about-faq">
            <div data-reveal>
                <p class="home-pill">{{ __('public.about.faq_kicker') }}</p>
                <h2 id="about-faq-title" class="mt-5 font-display text-3xl font-bold leading-tight text-gray-900 sm:text-4xl">{{ __('public.about.faq_title') }}</h2>
                <p class="mt-4 text-sm text-gray-600">{{ __('public.about.faq_body') }} <a href="{{ route('contact') }}" class="font-semibold text-brand-700 underline underline-offset-4">{{ __('public.about.cta_contact') }}</a></p>
            </div>
            <div data-reveal style="--reveal-delay: 80ms" data-accordion>
                @foreach ($faqs as $faq)
                    <details class="about-faq group" name="about-faq" data-animate data-test="faq" @if ($loop->first) open @endif>
                        <summary class="about-faq__summary">
                            <span class="w-10 shrink-0 font-semibold tabular-nums text-brand-600" dir="ltr">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}.</span>
                            <span class="flex-1 font-semibold text-gray-900">{{ $faq->localized('question') }}</span>
                            @svg('lucide-chevron-down', 'faq-chevron h-5 w-5 shrink-0 text-gray-500', ['aria-hidden' => 'true'])
                        </summary>
                        <div><p class="whitespace-pre-line pb-5 ps-10 text-sm leading-relaxed text-gray-600">{{ $faq->localized('answer') }}</p></div>
                    </details>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.public>
