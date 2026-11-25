{{-- A thread's prefix before its title: the country's flag and name, or the category's label. --}}
@props(['thread'])

@php
    $prefix = $thread->prefix ? $thread->category?->prefixFor($thread->prefix) : null;
@endphp
@if ($prefix)
    <span {{ $attributes->merge(['class' => 'me-1.5 inline-flex items-center gap-1 rounded-lg bg-accent/30 px-2 py-0.5 align-middle text-xs font-semibold text-brand-800']) }} data-test="thread-prefix-chip">
        @if ($prefix['flag'])<span class="country-code" aria-hidden="true">{{ $prefix['flag'] }}</span>@endif{{ $prefix['text'] }}
    </span>
@endif
