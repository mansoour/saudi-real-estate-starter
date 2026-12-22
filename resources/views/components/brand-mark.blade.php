{{-- The site's logo (Branding), with the name for screen readers; without an uploaded logo, the Teezaar logo shipped with the site. --}}
@props(['size' => 'h-8', 'inverse' => false])
@php($branding = app(\App\Branding\Branding::class))
<span {{ $attributes->merge(['class' => 'inline-flex items-center']) }}>
    @if ($logo = $branding->logoUrl())
        @php($dimensions = $branding->logoSize())
        @php($shownWidth = $dimensions && preg_match('/^h-(\d+)$/', $size, $height) ? (int) ceil($height[1] * 4 * $dimensions[0] / max(1, $dimensions[1])) : null)
        <img src="{{ $logo }}" @if ($shownWidth) srcset="{{ $logo }}&w=320 320w, {{ $logo }} 480w" sizes="{{ $shownWidth }}px" @endif alt="{{ $branding->name() }}" @if ($dimensions) width="{{ $dimensions[0] }}" height="{{ $dimensions[1] }}" @endif class="{{ $size }} w-auto {{ $inverse ? 'brightness-0 invert' : '' }}" data-test="brand-logo">
    @else
        {{-- The Teezaar logo shipped with the site (the English one on English pages); the reversed version on dark backgrounds. --}}
        @php($logoLanguage = str_starts_with(app()->getLocale(), 'en') ? '-en' : '')
        <img src="{{ asset('images/brand/full-'.($inverse ? 'reverse' : 'color').$logoLanguage.'.svg') }}" alt="{{ $branding->name() }}" width="1517" height="562" class="{{ $size }} w-auto" data-test="brand-logo-default">
    @endif
</span>
