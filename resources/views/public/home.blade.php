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
        @include('public._property-search')
    @endif

    @endif

    @if ($homepage->enabled('about'))
        @include('public._home-about')
    @endif

    @if ($homepage->enabled('services'))
        @include('public._home-services')
    @endif

    @if ($featuredProperties->isNotEmpty())
        @include('public._home-properties')
    @endif

    @if ($homeCities !== [])
        @include('public._home-cities')
    @endif

    @if ($homepage->enabled('testimonials'))
        @include('public._testimonials')
    @endif

    {{-- The shop: its categories and featured products (Admin, Homepage; shown while the shop is open). --}}
    @if ($storeCategories->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8" aria-labelledby="home-categories-title" data-test="home-categories">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="home-categories-title" class="font-display text-2xl font-black text-gray-900">{{ __('store.home.categories') }}</h2>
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
            <h2 id="home-products-title" class="font-display text-2xl font-black text-gray-900">{{ __('store.home.products') }}</h2>
            <a href="{{ route('shop.index') }}" class="text-sm font-semibold text-brand-700 hover:underline">{{ __('store.home.shop_all') }}</a>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($featuredProducts as $product)
                @include('store._product-card', ['product' => $product])
            @endforeach
        </div>
    </section>
    @endif


    @if ($homepage->enabled('features'))
        @include('public._how-we-help')
    @endif

    @if ($homepage->enabled('steps'))
        @include('public._journey-tools')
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


    @if ($homepage->enabled('faq'))
    {{-- Questions (Admin → Questions, those marked for the home page) --}}
    @php($faqs = \App\Models\Faq::query()->shown()->where('on_home', true)->get())
    @if ($faqs->isNotEmpty())
    <section data-reveal class="home-section-surface border-t border-gray-200" aria-labelledby="faq-title">
        <div class="home-section-inner mx-auto grid max-w-6xl items-start gap-8 px-4 sm:px-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-16 lg:px-8">
            <div class="max-w-md">
                <h2 id="faq-title" class="font-display text-3xl font-black text-gray-900 sm:text-4xl">{{ $homepage->text('public.home.faq_title') }}</h2>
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
                <div class="flex items-center justify-center gap-4">
                    <span class="final-cta-badge flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent text-on-accent" aria-hidden="true">
                        @svg('lucide-key-round', 'h-6 w-6', ['aria-hidden' => 'true'])
                    </span>
                    <h2 id="final-title" class="font-display text-2xl font-black sm:text-3xl">{{ $homepage->text('public.home.final_title') }}</h2>
                </div>
                <p class="mx-auto mt-4 max-w-xl leading-relaxed opacity-80">{{ $homepage->text('public.home.final_body') }}</p>
                <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                    <a href="{{ route('properties.index') }}" class="inline-flex items-center gap-2 rounded-md bg-accent px-5 py-3 font-medium text-on-accent hover:bg-accent/90">
                        {{ $homepage->text('public.home.final_cta') }}
                        <span class="final-cta-arrow" aria-hidden="true">@svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
                    </a>
                    @if (app(\App\Support\SitePages::class)->url('listing'))
                        <a href="{{ route('requests.listing') }}" class="inline-flex items-center gap-2 rounded-md px-5 py-3 font-medium ring-1 ring-current hover:bg-white/10">{{ $homepage->text('public.home.final_cta_listing') }}</a>
                    @endif
                </div>
                <p class="mx-auto mt-6 max-w-xl text-xs leading-relaxed opacity-75">{{ $homepage->text('public.home.notice') }}</p>
            </div>
        </div>
    </section>
    @endif

</x-layouts.public>
