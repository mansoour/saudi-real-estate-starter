{{-- A member's plan beside their review: each plan has its own icon and colour. --}}
@php
    [$icon, $tone] = match ($code) {
        'team' => ['lucide-crown', 'bg-primary text-accent ring-primary'],
        'pro' => ['lucide-sparkles', 'bg-accent/30 text-brand-900 ring-accent'],
        default => ['lucide-sprout', 'bg-brand-50 text-brand-700 ring-brand-100'],
    };
@endphp
<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 {{ $tone }}" data-test="plan-badge">@svg($icon, 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ $name }}</span>
