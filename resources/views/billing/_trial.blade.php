{{-- The free plan's one-month trial: when it ends, or that it has ended, with the way to a paid plan. Expects $trial (FeatureUsage::trial()). --}}
@if ($trial && $trial['ends'])
    <div @class(['flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4 text-sm', 'border-amber-200 bg-amber-50 text-amber-900' => $trial['ended'], 'border-brand-300 bg-brand-100/50 text-gray-800' => ! $trial['ended']]) data-test="trial-{{ $trial['ended'] ? 'ended' : 'active' }}">
        <p class="flex items-center gap-2">
            @svg($trial['ended'] ? 'lucide-hourglass' : 'lucide-gift', 'h-5 w-5 shrink-0', ['aria-hidden' => 'true'])
            {{ __('billing.trial.'.(($trial['plan'] ?? null) ? 'plan_active' : ($trial['ended'] ? 'ended' : 'active')), ['plan' => $trial['plan'] ?? '', 'date' => $trial['ends']->timezone(config('saas.business_timezone'))->format('Y-m-d')]) }}
        </p>
        <a href="{{ route('pricing') }}" class="font-semibold underline">{{ __('billing.trial.choose') }}</a>
    </div>
@endif
