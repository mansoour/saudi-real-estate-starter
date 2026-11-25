{{-- The start journey: how many opened it, how far they got, where they stopped, and each visitor's way through it with their answers. --}}
@php
    $stats = $journeyStats;
    $rate = fn (int $part, int $of) => $of ? (int) round($part * 100 / $of) : 0;
    $tiles = [
        ['opened', 'mouse-pointer-click', $number($stats['opened']), null],
        ['started', 'footprints', $number($stats['started']), null],
        ['answered', 'pencil-line', $number($stats['answered']), $rate($stats['answered'], $stats['started']).'%'],
        ['completed', 'circle-check', $number($stats['completed']), $rate($stats['completed'], $stats['started']).'%'],
        ['accounts', 'user-plus', $number($stats['accounts']), $rate($stats['accounts'], $stats['started']).'%'],
        ['in_progress', 'loader', $number($stats['in_progress']), null],
        ['repeated', 'repeat', $number($stats['repeated']), trans_choice('admin.visits.openings_count', $stats['openings'], ['count' => $number($stats['openings'])])],
        ['duration', 'timer', $length($stats['duration']), null],
    ];
    $answerValue = function (string $key, mixed $value) {
        if (is_bool($value)) {
            return $value ? __('admin.visits.yes') : __('admin.visits.no');
        }
        if (is_array($value)) {
            return collect($value)->map(fn ($item) => (string) $item)->implode(app()->getLocale() === 'ar' ? '، ' : ', ');
        }
        // A choice from the onboarding steps, in the staff member's language when it has a label.
        $label = 'app.onboarding.choices.'.$key.'.'.$value;

        return is_string($value) && \Illuminate\Support\Facades\Lang::has($label) ? __($label) : (string) $value;
    };
@endphp

{{-- Eight cards: two rows of four on wide screens, two columns on phones. --}}
<dl class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4" data-test="journey-totals">
    @foreach ($tiles as [$key, $icon, $value, $note])
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <dt class="flex items-center gap-1.5 text-xs font-medium text-gray-500">@svg('lucide-'.$icon, 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.visits.journey_totals.'.$key) }}</dt>
            <dd class="mt-1 flex flex-wrap items-baseline gap-x-2"><span class="text-2xl font-semibold tabular-nums" dir="ltr">{{ $value }}</span>@if ($note)<span class="text-xs text-gray-500">{{ $note }}</span>@endif</dd>
        </div>
    @endforeach
</dl>

{{-- How far visitors got: each step reached, its time, and how many stopped there. --}}
<section class="mt-6 rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="journey-funnel-title" data-test="journey-funnel">
    <h2 id="journey-funnel-title" class="text-sm font-semibold">{{ __('admin.visits.funnel') }}</h2>
    <p class="mt-1 text-xs text-gray-500">{{ __('admin.visits.funnel_hint') }}</p>
    <ol class="mt-4 space-y-2.5">
        @foreach ($stats['funnel'] as $index => $row)
            <li class="grid items-center gap-x-3 gap-y-1 sm:grid-cols-[10rem_minmax(0,1fr)_14rem]" data-test="funnel-step">
                <span class="flex items-center gap-2 text-sm font-medium"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">{{ $index + 1 }}</span>{{ __('admin.visits.steps.'.$row['step']) }}</span>
                <div class="h-6 overflow-hidden rounded-lg bg-gray-100" dir="ltr">
                    <div class="flex h-full items-center rounded-lg bg-gradient-to-r from-brand-700 to-brand-500 px-2 text-xs font-semibold text-white" style="width: {{ max($row['share'], 2) }}%">@if ($row['share'] >= 8){{ $row['share'] }}%@endif</div>
                </div>
                <span class="flex flex-wrap items-center gap-x-3 text-xs text-gray-600">
                    <span class="tabular-nums">{{ trans_choice('admin.visits.reached', $row['reached'], ['count' => $number($row['reached'])]) }}</span>
                    @if ($row['seconds'])<span class="inline-flex items-center gap-0.5 tabular-nums" dir="ltr">@svg('lucide-timer', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ $length($row['seconds']) }}</span>@endif
                    @if ($row['stopped'])<span class="rounded-full bg-rose-50 px-2 py-0.5 font-medium text-rose-700">{{ trans_choice('admin.visits.stopped_here', $row['stopped'], ['count' => $number($row['stopped'])]) }}</span>@endif
                </span>
            </li>
        @endforeach
    </ol>
</section>

{{-- Each visitor's way through the journey. --}}
<section class="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white" aria-labelledby="journey-list-title" data-test="journey-list">
    <h2 id="journey-list-title" class="border-b border-gray-100 px-4 py-3 text-sm font-semibold">{{ __('admin.visits.journeys_list') }}</h2>
    @if ($journeys->isEmpty())
        <p class="px-4 py-6 text-sm text-gray-500">{{ __('admin.visits.no_journeys') }}</p>
    @else
        <ul class="divide-y divide-gray-100">
            @foreach ($journeys as $person)
                @php($journey = $person['journey'])
                @php($status = $journey->completed_at ? 'completed' : ($journey->last_seen_at->gte(now()->subMinutes(30)) ? 'in_progress' : 'left'))
                <li data-test="journey">
                    <details>
                        <summary class="flex cursor-pointer flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm hover:bg-gray-50">
                            <span class="w-28 shrink-0 text-xs text-gray-500" dir="ltr">{{ $journey->started_at->timezone(config('saas.business_timezone'))->format('Y-m-d H:i') }}</span>
                            <span class="inline-flex min-w-[8rem] items-center gap-1.5"><span class="country-code" aria-hidden="true">{{ $flag($journey->country) }}</span>{{ $countryName($journey->country) }}</span>
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-brand-100 text-brand-800' => $status === 'completed', 'bg-accent/10 text-brand-800' => $status === 'in_progress', 'bg-rose-50 text-rose-700' => $status === 'left']) data-test="journey-status">
                                {{ __('admin.visits.journey_status.'.$status, ['step' => __('admin.visits.steps.'.$journey->last_step)]) }}
                            </span>
                            <span class="text-xs text-gray-600">{{ trans_choice('admin.visits.steps_count', count($journey->steps ?? []), ['count' => count($journey->steps ?? [])]) }} · <span dir="ltr">{{ $length($journey->duration()) }}</span></span>
                            <span class="text-xs text-gray-500">{{ $journey->device ? __('admin.visits.devices.'.$journey->device) : '' }} {{ strtoupper((string) $journey->locale) }}</span>
                            @if ($person['earlier']->isNotEmpty())
                                <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800" data-test="journey-times">@svg('lucide-repeat', 'h-3 w-3', ['aria-hidden' => 'true']){{ trans_choice('admin.visits.opened_times', $person['earlier']->count() + 1, ['count' => $person['earlier']->count() + 1]) }}</span>
                            @endif
                            @if ($journey->user)
                                <a href="{{ route('admin.members.show', $journey->user) }}" class="inline-flex items-center gap-1 text-xs font-medium text-brand-700 underline">@svg('lucide-user-check', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ $journey->user->name }}</a>
                            @endif
                        </summary>
                        <div class="grid gap-4 border-t border-gray-100 bg-gray-50/60 px-6 py-4 lg:grid-cols-2">
                            @include('admin.visits._journey-detail', ['journey' => $journey])
                            @if ($person['earlier']->isNotEmpty())
                                <div class="lg:col-span-2" data-test="journey-earlier">
                                    <h3 class="text-xs font-semibold text-gray-700">{{ __('admin.visits.earlier_openings') }}</h3>
                                    <ul class="mt-2 space-y-1 text-xs">
                                        @foreach ($person['earlier'] as $earlier)
                                            @php($earlierStatus = $earlier->completed_at ? 'completed' : ($earlier->last_seen_at->gte(now()->subMinutes(30)) ? 'in_progress' : 'left'))
                                            {{-- Each earlier opening opens to its own steps and answers. --}}
                                            <li class="rounded-lg bg-white ring-1 ring-gray-200">
                                                <details>
                                                    <summary class="flex cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 hover:bg-gray-50" data-test="journey-earlier-opening">
                                                        <span class="w-28 shrink-0 text-gray-500" dir="ltr">{{ $earlier->started_at->timezone(config('saas.business_timezone'))->format('Y-m-d H:i') }}</span>
                                                        <span @class(['rounded-full px-2 py-0.5 font-semibold', 'bg-brand-100 text-brand-800' => $earlierStatus === 'completed', 'bg-accent/10 text-brand-800' => $earlierStatus === 'in_progress', 'bg-rose-50 text-rose-700' => $earlierStatus === 'left'])>{{ __('admin.visits.journey_status.'.$earlierStatus, ['step' => __('admin.visits.steps.'.$earlier->last_step)]) }}</span>
                                                        <span class="text-gray-600">{{ trans_choice('admin.visits.steps_count', count($earlier->steps ?? []), ['count' => count($earlier->steps ?? [])]) }} · <span dir="ltr">{{ $length($earlier->duration()) }}</span></span>
                                                    </summary>
                                                    <div class="grid gap-4 border-t border-gray-100 px-3 py-3 lg:grid-cols-2">
                                                        @include('admin.visits._journey-detail', ['journey' => $earlier])
                                                    </div>
                                                </details>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    </details>
                </li>
            @endforeach
        </ul>
        <div class="border-t border-gray-100 px-4 py-3">{{ $journeys->links() }}</div>
    @endif
</section>
