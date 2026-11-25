{{-- A section's title with its icon tile beside it. `dark` for titles on the dark green panels. --}}
@props(['icon', 'dark' => false])

<h2 {{ $attributes->merge(['class' => 'flex items-center gap-3 font-display font-bold '.($dark ? 'text-on-primary' : 'text-brand-700')]) }}>
    <span @class([
        'flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl shadow-sm sm:h-11 sm:w-11',
        'bg-accent text-brand-900' => $dark,
        'bg-gradient-to-br from-brand-800 to-brand-600 text-accent' => ! $dark,
    ]) aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
    <span>{{ $slot }}</span>
</h2>
