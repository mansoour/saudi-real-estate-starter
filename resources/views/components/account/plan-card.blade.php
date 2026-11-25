@props(['plan', 'subscription' => null])
{{-- The member's plan in the user menu's colours: dark green to lime, a lime crown, the name in a white pill and how it is paid (monthly or yearly). --}}
@php
    // The plan's own icon, large, on the card's lime side.
    $planIcon = match ($plan?->code) { 'team' => 'crown', 'pro' => 'sparkles', default => 'sprout' };
@endphp
<section {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-3xl bg-gradient-to-r rtl:bg-gradient-to-l from-brand-800 via-brand-700 to-brand-500 p-5 text-white shadow-sm sm:p-6 [&_p]:text-white/80']) }}>
    <span class="pointer-events-none absolute end-6 top-1/2 hidden h-28 w-28 -translate-y-1/2 items-center justify-center rounded-full bg-white/20 ring-8 ring-white/10 sm:flex" aria-hidden="true" data-test="plan-icon">@svg('lucide-'.$planIcon, 'h-14 w-14 text-white', ['aria-hidden' => 'true'])</span>
    <div class="relative flex flex-wrap items-center justify-between gap-4 sm:pe-40">
        <div class="min-w-0">
            <p class="flex items-center gap-2 text-sm font-semibold !text-white">@svg('lucide-crown', 'h-5 w-5 text-accent', ['aria-hidden' => 'true']){{ __('billing.index.your_plan') }}</p>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <span class="inline-flex rounded-full bg-white px-3.5 py-1 text-lg font-bold text-brand-900" data-test="plan-name">{{ $plan?->localized('name') ?? '—' }}</span>
                @if ($subscription?->billing_period)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-sm font-semibold text-white ring-1 ring-white/30" data-test="plan-billing-period">@svg('lucide-repeat', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('billing.periods.'.$subscription->billing_period) }}</span>
                @endif
            </div>
            @include('billing._period', ['subscription' => $subscription])
            {{ $details ?? '' }}
        </div>
        <div class="flex flex-wrap gap-2">{{ $actions ?? '' }}</div>
    </div>
</section>
