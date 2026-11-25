{{-- A visited page as staff read it: its title (App\Support\PageTitles), opening the page in a new tab, cut short when long, with its address on hover. --}}
@props(['path'])
@php($title = app(\App\Support\PageTitles::class)->for($path))
<a href="{{ url($path) }}" target="_blank" rel="noopener" title="{{ $path }}" {{ $attributes->class('block min-w-0 truncate text-brand-700 hover:underline') }} data-test="page-link"><span @if ($title === $path) dir="ltr" class="font-mono text-xs" @endif>{{ $title }}</span></a>
