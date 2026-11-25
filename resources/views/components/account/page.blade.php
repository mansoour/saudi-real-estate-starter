{{-- The body of an account page: the same width and spacing on every one. --}}
@props(['width' => 'max-w-5xl'])
<div class="py-8">
    <div {{ $attributes->merge(['class' => "mx-auto {$width} space-y-6 px-4 sm:px-6 lg:px-8"]) }}>
        {{ $slot }}
    </div>
</div>
