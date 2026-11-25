<section class="home-pricing-section" aria-labelledby="home-pricing-title" data-test="home-pricing">
    <div class="home-section-inner mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div data-reveal class="max-w-3xl">
            <h2 id="home-pricing-title" class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ $homepage->text('public.home.pricing_title') }}</h2>
            <p class="mt-3 leading-relaxed text-gray-600">{{ $homepage->text('public.home.pricing_intro') }}</p>
        </div>
        <div class="mt-8">
            @include('public._plan-cards', ['plans' => $plans])
        </div>
    </div>
</section>
