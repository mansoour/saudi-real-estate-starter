@php
    $helpCards = [
        // Illustrations in public/images/features (neutral placeholders: replace them with your own).
        ['key' => 'organize', 'image' => 'organize.svg', 'width' => 800, 'height' => 450],
        ['key' => 'assistant', 'image' => 'assistant.svg', 'width' => 800, 'height' => 450],
        ['key' => 'community', 'image' => 'community.svg', 'width' => 800, 'height' => 450],
        ['key' => 'billing', 'image' => 'billing.svg', 'width' => 800, 'height' => 533],
        ['key' => 'extension', 'image' => 'extension.svg', 'width' => 800, 'height' => 533],
    ];
    // No community card while the community is off (Settings > Community, or hidden under Pages).
    $communityOn = app(\App\Support\SitePages::class)->url('community') !== null;
    $helpCards = array_values(array_filter($helpCards, fn (array $card) => $card['key'] !== 'community' || $communityOn));
@endphp
<section class="help-section relative z-10" aria-labelledby="features-title" data-test="how-we-help">
    <div class="home-section-inner mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="help-heading-row mb-9">
            @if ($heroLogo['enabled'])
                <div class="brand-transfer-slot brand-transfer-target" data-logo-target style="--logo-width: {{ $heroLogo['target_width'] }}px">
                    <x-brand-mark size="h-full" class="brand-transfer-mark" />
                </div>
            @endif
            <div data-reveal class="help-heading max-w-3xl">
            <h2 id="features-title" class="font-display text-2xl font-bold text-primary sm:text-3xl">{{ $homepage->text('public.home.features_title') }}</h2>
            <p class="mt-3 leading-relaxed text-gray-600">{{ $homepage->text('public.home.features_intro') }}</p>
            </div>
        </div>
        <div @class(['help-grid', 'help-grid--no-community' => ! $communityOn])>
            @foreach ($helpCards as $card)
                <article data-reveal data-test="help-card-{{ $card['key'] }}" class="help-tile help-tile--{{ $card['key'] }}" style="--reveal-delay: {{ $loop->index * 100 }}ms">
                    <div class="help-card {{ in_array($card['key'], ['billing', 'extension'], true) ? 'help-card--horizontal' : 'help-card--top' }}">
                        <div class="help-copy" dir="{{ $localeDirection ?? 'ltr' }}">
                            <div class="help-title-row">
                                <span class="help-number" dir="ltr" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                                <h3 class="help-title">{{ $homepage->text('public.home.features.'.$card['key'].'.title') }}</h3>
                            </div>
                            <p class="help-description">{{ $homepage->text('public.home.features.'.$card['key'].'.body') }}</p>
                        </div>
                        <div class="help-art" aria-hidden="true">
                            <span class="help-blob"></span>
                            <img class="help-illustration" src="{{ asset('images/features/'.$card['image']) }}"
                                 alt="{{ $homepage->text('public.home.features.'.$card['key'].'.title') }}" width="{{ $card['width'] }}" height="{{ $card['height'] }}" loading="lazy" decoding="async">
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>
