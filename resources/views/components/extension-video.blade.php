{{-- The Chrome extension's video (Admin → Chrome extension → Settings → Extension video), on the extension's pages and About. Nothing when it is not set. --}}
@props(['id' => 'extension-video-title', 'test' => 'extension-video', 'size' => 'text-2xl sm:text-3xl'])
@php
    $url = (string) app(\App\Settings\SettingsService::class)->get('extension.video_url');
    $videoId = $url !== '' ? \App\Branding\Hero::youtubeId($url) : null;
@endphp
@if ($videoId)
    <section aria-labelledby="{{ $id }}" data-test="{{ $test }}" {{ $attributes }}>
        <x-public-section-title :id="$id" icon="circle-play" :class="$size">{{ __('public.extension.video_title') }}</x-public-section-title>
        <div class="mt-4 aspect-video overflow-hidden rounded-3xl bg-black shadow-sm sm:mt-6">
            <iframe class="h-full w-full" src="https://www.youtube-nocookie.com/embed/{{ $videoId }}?rel=0" title="{{ __('public.extension.video_title') }}" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
        </div>
    </section>
@endif
