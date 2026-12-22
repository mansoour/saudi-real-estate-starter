{{-- A section of an account page: an icon, a title and what it is for, then its content. --}}
@props(['icon', 'title', 'intro' => null, 'tone' => 'accent'])
<section {{ $attributes->merge(['class' => 'rounded-3xl border border-gray-200/80 bg-white p-6 shadow-sm']) }}>
    <header class="mb-5 flex items-start gap-3">
        <span @class([
            'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl',
            'bg-gradient-to-br from-brand-800 to-brand-600 text-accent' => $tone !== 'danger',
            'bg-red-50 text-red-600 ring-1 ring-red-100' => $tone === 'danger',
        ])>
            @svg('lucide-'.$icon, 'h-5 w-5', ['aria-hidden' => 'true'])
        </span>
        <div class="min-w-0">
            <h2 class="font-display text-lg font-semibold leading-snug text-gray-900">{{ $title }}</h2>
            @if ($intro)
                <p class="mt-0.5 text-sm text-gray-600">{{ $intro }}</p>
            @endif
        </div>
    </header>
    {{ $slot }}
</section>
