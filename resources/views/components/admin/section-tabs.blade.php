{{-- Tabs linking the pages of one admin section (see App\Support\AdminSections). $current names the open tab when one page has several. --}}
@props(['section', 'current' => null])

@php
    $tabs = \App\Support\AdminSections::tabs($section, auth()->user(), $current);
    // What is new on a page since this staff member last opened it.
    $badges = auth()->user() ? \App\Support\AdminBadges::tabs(auth()->user()) : [];
@endphp
@if (count($tabs) > 1)
    <nav aria-label="{{ __(\App\Support\AdminSections::all()[$section]['label']) }}" class="admin-tabs mb-6 flex gap-1 overflow-x-auto border-b border-gray-200" data-test="section-tabs">
        @foreach ($tabs as $tab)
            <a href="{{ $tab['url'] }}" @class([
                '-mb-px inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-t-lg border-b-2 px-3 py-2 text-sm font-medium',
                'border-brand-600 bg-brand-50 text-brand-800' => $tab['current'],
                'border-transparent text-gray-600 hover:bg-gray-50 hover:text-gray-900' => ! $tab['current'],
            ]) @if ($tab['current']) aria-current="page" @endif>
                @svg('lucide-'.$tab['icon'], 'h-4 w-4', ['aria-hidden' => 'true']) {{ $tab['label'] }}
                @if (($badges[$tab['route']] ?? 0) > 0)
                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800" data-test="tab-badge">{{ $badges[$tab['route']] > 99 ? '99+' : $badges[$tab['route']] }}</span>
                @endif
            </a>
        @endforeach
    </nav>
@endif
