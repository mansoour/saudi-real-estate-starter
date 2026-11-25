@if ($heroLogo['enabled'])
    <div class="brand-transfer-slot brand-transfer-source" data-logo-source
         data-scroll="{{ $heroLogo['scroll'] ? '1' : '0' }}" data-trigger="{{ $heroLogo['trigger'] }}" data-blur="{{ $heroLogo['blur'] }}"
         style="--logo-width: {{ $heroLogo['width'] }}px">
        @php($heroLogoImage = app(\App\Branding\Hero::class)->resolve($heroLogo['image'] ?? null))
        @if ($heroLogoImage)
            <span class="brand-transfer-mark inline-flex items-center"><img src="{{ $heroLogoImage['url'] }}" alt="{{ app(\App\Branding\Branding::class)->name() }}" class="h-full w-auto" data-test="hero-logo-image"></span>
        @else
            <x-brand-mark size="h-full" class="brand-transfer-mark" />
        @endif
    </div>
@endif
