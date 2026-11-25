{{-- One opening of the start journey: the steps taken (with their time) and the answers given. Expects $journey, $length and $answerValue. --}}
<div>
    <h3 class="text-xs font-semibold text-gray-700">{{ __('admin.visits.steps_taken') }}</h3>
    <ol class="mt-2 flex flex-wrap items-center gap-1.5 text-xs">
        @foreach ($journey->steps ?? [] as $step)
            <li class="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 ring-1 ring-gray-200">{{ __('admin.visits.steps.'.$step['step']) }}@if ($step['seconds'])<span class="text-gray-500" dir="ltr">{{ $length($step['seconds']) }}</span>@endif</li>
            @unless ($loop->last)<li aria-hidden="true" class="text-gray-400">@svg('lucide-chevron-right', 'h-3.5 w-3.5 rtl:rotate-180')</li>@endunless
        @endforeach
    </ol>
</div>
<div>
    <h3 class="text-xs font-semibold text-gray-700">{{ __('admin.visits.answers_given') }}</h3>
    @php($answers = array_filter($journey->answers ?? [], fn ($value) => $value !== null && $value !== '' && $value !== []))
    @if ($answers === [])
        <p class="mt-2 text-xs text-gray-500">—</p>
    @else
        <dl class="mt-2 grid gap-x-4 gap-y-1 text-xs sm:grid-cols-2">
            @foreach ($answers as $key => $value)
                <div class="flex gap-1.5"><dt class="shrink-0 text-gray-500">{{ \Illuminate\Support\Facades\Lang::has('admin.visits.answers.'.$key) ? __('admin.visits.answers.'.$key) : $key }}:</dt><dd class="font-medium text-gray-900" dir="auto">{{ $answerValue($key, $value) }}</dd></div>
            @endforeach
        </dl>
    @endif
</div>
