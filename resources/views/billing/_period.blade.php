{{-- From when to when the member's current plan runs (Riyadh dates). --}}
@php($tz = config('saas.business_timezone'))
@if ($subscription)
    <dl class="mt-3 flex flex-wrap gap-2 text-sm" data-test="plan-period">
        <div class="inline-flex items-center gap-1.5 rounded-full bg-brand-100/50 px-3 py-1 text-brand-900 ring-1 ring-brand-300">
            @svg('lucide-calendar-check', 'h-4 w-4', ['aria-hidden' => 'true'])
            <dt>{{ __('billing.period.starts') }}</dt>
            <dd class="font-semibold" dir="ltr">{{ $subscription->starts_at->timezone($tz)->format('Y-m-d') }}</dd>
        </div>
        <div @class(['inline-flex items-center gap-1.5 rounded-full px-3 py-1 ring-1', 'bg-amber-50 text-amber-900 ring-amber-200' => $subscription->ends_at, 'bg-gray-50 text-gray-700 ring-gray-200' => ! $subscription->ends_at])>
            @svg('lucide-calendar-x', 'h-4 w-4', ['aria-hidden' => 'true'])
            <dt>{{ __('billing.period.ends') }}</dt>
            <dd class="font-semibold" dir="ltr">{{ $subscription->ends_at ? $subscription->ends_at->timezone($tz)->format('Y-m-d') : '' }}</dd>
            @unless ($subscription->ends_at)
                <dd class="font-semibold">{{ __('billing.period.no_end') }}</dd>
            @endunless
        </div>
        @if ($subscription->ends_at && $subscription->ends_at->isFuture())
            <div class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-gray-700 ring-1 ring-gray-200">
                @svg('lucide-hourglass', 'h-4 w-4', ['aria-hidden' => 'true'])
                <dd>{{ trans_choice('billing.period.days_left', $days = max(1, (int) ceil(now()->diffInDays($subscription->ends_at, true))), ['count' => $days]) }}</dd>
            </div>
        @endif
    </dl>
@else
    <p class="mt-1 text-sm text-gray-600">{{ __('billing.index.free') }}</p>
@endif
