{{-- A visits list's title, with "View all (N)" when it has more than the card shows. Expects $key, $icon, $overview, $filters. --}}
<div class="flex items-center justify-between gap-2">
    <h2 id="breakdown-{{ $key }}" class="flex items-center gap-2 text-sm font-semibold">@svg('lucide-'.$icon, 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.visits.breakdowns.'.$key) }}</h2>
    @if (($overview['counts'][$key] ?? 0) > 10)
        <a href="{{ route('admin.visits.breakdown', [$key, ...array_filter($filters)]) }}" class="shrink-0 text-xs font-medium text-brand-700 hover:underline" data-test="view-all-{{ $key }}">{{ __('admin.visits.view_all', ['count' => $overview['counts'][$key]]) }}</a>
    @endif
</div>
