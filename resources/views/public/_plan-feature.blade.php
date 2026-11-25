<li class="flex items-start gap-2.5 text-sm leading-relaxed text-gray-800">
    <span class="plan-check" aria-hidden="true">@svg('lucide-check', 'h-3 w-3')</span>
    <span class="min-w-0">
        {{ $feature->localized('name') }}
        @if ($feature->pivot->allowance !== null)
            @php($trialLabel = isset($plan) && $plan->is_free && \App\Billing\FeatureCatalog::meter($feature->code) !== 'count')
            <span class="block text-xs text-gray-500">{{ trans_choice($trialLabel ? (\App\Billing\FeatureCatalog::meter($feature->code) === 'daily' ? 'public.pricing.allowance.trial_daily' : 'public.pricing.allowance.trial') : \App\Billing\FeatureCatalog::allowanceLabel($feature->code), $feature->pivot->allowance, ['count' => $feature->pivot->allowance]) }}</span>
        @elseif (in_array($feature->code, $unlimited ?? [], true))
            <span class="block text-xs text-gray-500">{{ __('public.pricing.unlimited') }}</span>
        @endif
        @if (\App\Billing\FeatureCatalog::isPlanned($feature->code))
            <span class="ms-1 text-xs text-gray-500">{{ __('public.pricing.coming_soon') }}</span>
        @endif
    </span>
</li>
