{{-- The title of an account page: its icon, name and what it is for. --}}
@props(['icon', 'title', 'intro' => null])
<div class="flex items-center gap-4" data-test="account-header">
    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-800 text-accent shadow-sm">
        @svg('lucide-'.$icon, 'h-6 w-6', ['aria-hidden' => 'true'])
    </span>
    <div class="min-w-0">
        <h1 class="font-display text-2xl font-bold leading-tight text-gray-900">{{ $title }}</h1>
        @if ($intro)
            <p class="mt-0.5 text-sm text-gray-600">{{ $intro }}</p>
        @endif
    </div>
</div>
