{{-- Admin → Usage → AI costs (AiCostController): totals, cost by feature, day and member, every call, and the prices. --}}
@php
    $usd = fn ($value): string => '$'.number_format((float) $value, 4);
    $zone = config('saas.business_timezone');
    $feature = fn (string $code): string => __('admin.ai_costs.features.'.$code);
@endphp
<x-layouts.admin :title="__('admin.ai_costs.title')">
    <x-admin.section-tabs section="insights" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.ai_costs.intro') }}
        <a href="https://console.cloud.google.com/billing" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-700 underline">{{ __('admin.ai_costs.billing_link') }}</a></p>

    @if (session('status') === 'ai-prices-saved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.ai_costs.prices.saved') }}</p>
    @endif

    {{-- The model in use: the setting, and the model Google says it answered with. --}}
    <dl class="mt-6 grid gap-3 rounded-xl border border-gray-200 bg-white p-4 text-sm sm:grid-cols-3" data-test="ai-model">
        <div><dt class="text-xs text-gray-500">{{ __('admin.ai_costs.model.setting') }}</dt><dd class="mt-1 font-mono font-semibold" dir="ltr">{{ $model['setting'] }}</dd></div>
        <div><dt class="text-xs text-gray-500">{{ __('admin.ai_costs.model.latest') }}</dt><dd class="mt-1 font-mono font-semibold" dir="ltr">{{ $model['latest'] ?? __('admin.ai_costs.model.none') }}</dd></div>
        <div><dt class="text-xs text-gray-500">{{ __('admin.ai_costs.model.embedding') }}</dt><dd class="mt-1 font-mono font-semibold" dir="ltr">{{ $model['embedding'] }}</dd></div>
    </dl>

    <x-admin.stats class="mt-4" :items="collect(['today' => ['calendar-clock', $totals['today']], 'month' => ['calendar-range', $totals['month']], 'all' => ['coins', $totals['all']], 'selected' => ['filter', $selected]])
        ->map(fn ($item, $key) => ['label' => __('admin.ai_costs.totals.'.$key), 'value' => $usd($item[1]['cost']), 'icon' => $item[0], 'hint' => __('admin.ai_costs.totals.calls', ['calls' => number_format($item[1]['calls']), 'failed' => number_format($item[1]['failed'])])])->values()->all()" />

    @if ($unpriced->isNotEmpty())
        <p role="note" class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('admin.ai_costs.prices.unpriced', ['models' => $unpriced->implode(', ')]) }}</p>
    @endif

    <form method="GET" class="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 text-sm" data-test="ai-filters">
        <div>
            <x-input-label for="ai-from" :value="__('admin.ai_costs.filters.from')" />
            <input id="ai-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1 block rounded-md border-gray-300 text-sm">
        </div>
        <div>
            <x-input-label for="ai-to" :value="__('admin.ai_costs.filters.to')" />
            <input id="ai-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1 block rounded-md border-gray-300 text-sm">
        </div>
        <div>
            <x-input-label for="ai-feature" :value="__('admin.ai_costs.filters.feature')" />
            <select id="ai-feature" name="feature" class="mt-1 block rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.ai_costs.filters.all') }}</option>
                @foreach (\App\Models\AiCall::FEATURES as $code)
                    <option value="{{ $code }}" @selected(($filters['feature'] ?? '') === $code)>{{ $feature($code) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="ai-status" :value="__('admin.ai_costs.filters.status')" />
            <select id="ai-status" name="status" class="mt-1 block rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.ai_costs.filters.all') }}</option>
                @foreach (['ok', 'failed'] as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('admin.ai_costs.statuses.'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="ai-model" :value="__('admin.ai_costs.filters.model')" />
            <select id="ai-model" name="model" class="mt-1 block rounded-md border-gray-300 text-sm" dir="ltr">
                <option value="">{{ __('admin.ai_costs.filters.all') }}</option>
                @foreach ($models as $name)
                    <option value="{{ $name }}" @selected(($filters['model'] ?? '') === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="ai-member" :value="__('admin.ai_costs.filters.member')" />
            <x-text-input id="ai-member" name="member" type="search" :value="$filters['member'] ?? ''" :placeholder="__('admin.ai_costs.filters.member_hint')" class="mt-1 block w-60" />
        </div>
        <x-secondary-button type="submit">{{ __('admin.ai_costs.filters.apply') }}</x-secondary-button>
        @if (array_filter($filters))
            <a href="{{ route('admin.ai-costs.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.ai_costs.filters.reset') }}</a>
        @endif
    </form>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- By feature. --}}
        <section class="overflow-x-auto rounded-xl border border-gray-200 bg-white xl:col-span-2" aria-labelledby="ai-by-feature" data-test="ai-by-feature">
            <h2 id="ai-by-feature" class="px-4 pt-4 text-sm font-semibold">{{ __('admin.ai_costs.by_feature') }}</h2>
            <table class="mt-2 min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        @foreach (['feature', 'calls', 'failed', 'input', 'output', 'cost'] as $column)
                            <th scope="col" class="px-3 py-2 text-start">{{ __('admin.ai_costs.columns.'.$column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 tabular-nums">
                    @forelse ($byFeature as $row)
                        <tr>
                            <td class="px-3 py-2">{{ $feature($row->feature) }}</td>
                            <td class="px-3 py-2">{{ number_format($row->calls) }}</td>
                            <td class="px-3 py-2 @if ($row->failed) text-red-700 @endif">{{ number_format($row->failed) }}</td>
                            <td class="px-3 py-2">{{ number_format($row->input_tokens) }}</td>
                            <td class="px-3 py-2">{{ number_format($row->output_tokens) }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $usd($row->cost) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-4 text-gray-500">{{ __('admin.ai_costs.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- By member. --}}
        <section class="overflow-x-auto rounded-xl border border-gray-200 bg-white" aria-labelledby="ai-by-member" data-test="ai-by-member">
            <h2 id="ai-by-member" class="px-4 pt-4 text-sm font-semibold">{{ __('admin.ai_costs.by_member') }}</h2>
            <table class="mt-2 min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        @foreach (['member', 'calls', 'cost'] as $column)
                            <th scope="col" class="px-3 py-2 text-start">{{ __('admin.ai_costs.columns.'.$column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 tabular-nums">
                    @forelse ($byMember as $row)
                        <tr>
                            <td class="px-3 py-2">@if ($row->user)@include('admin.partials.member', ['user' => $row->user])@else #{{ $row->user_id }}@endif</td>
                            <td class="px-3 py-2">{{ number_format($row->calls) }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $usd($row->cost) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-3 py-4 text-gray-500">{{ __('admin.ai_costs.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    {{-- By day, newest first. --}}
    <section class="mt-6 overflow-x-auto rounded-xl border border-gray-200 bg-white" aria-labelledby="ai-by-day" data-test="ai-by-day">
        <h2 id="ai-by-day" class="px-4 pt-4 text-sm font-semibold">{{ __('admin.ai_costs.by_day') }}</h2>
        <table class="mt-2 min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    @foreach (['day', 'calls', 'cost'] as $column)
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.ai_costs.columns.'.$column) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 tabular-nums">
                @forelse ($byDay as $row)
                    <tr>
                        <td class="px-3 py-2" dir="ltr">{{ $row->day }}</td>
                        <td class="px-3 py-2">{{ number_format($row->calls) }}</td>
                        <td class="px-3 py-2 font-semibold">{{ $usd($row->cost) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-3 py-4 text-gray-500">{{ __('admin.ai_costs.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- Every call, newest first. --}}
    <section class="mt-6 overflow-x-auto rounded-xl border border-gray-200 bg-white" aria-labelledby="ai-log" data-test="ai-log">
        <h2 id="ai-log" class="px-4 pt-4 text-sm font-semibold">{{ __('admin.ai_costs.log') }}</h2>
        <table class="mt-2 min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    @foreach (['time', 'feature', 'member', 'model', 'tokens', 'cost', 'duration', 'result'] as $column)
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.ai_costs.columns.'.$column) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($calls as $call)
                    <tr data-test="ai-call">
                        <td class="whitespace-nowrap px-3 py-2 tabular-nums" dir="ltr">{{ $call->created_at->timezone($zone)->format('Y-m-d H:i:s') }}</td>
                        <td class="px-3 py-2">
                            {{ $feature($call->feature) }}
                            @if ($url = $call->resultUrl())
                                <a href="{{ $url }}" class="mt-0.5 flex items-center gap-1 text-xs text-brand-700 underline" data-test="ai-result">@svg('lucide-external-link', 'h-3 w-3', ['aria-hidden' => 'true']){{ __('admin.ai_costs.result') }}</a>
                            @endif
                        </td>
                        <td class="px-3 py-2">@if ($call->user)@include('admin.partials.member', ['user' => $call->user])@else<span class="text-gray-500">{{ __('admin.ai_costs.staff_system') }}</span>@endif</td>
                        <td class="px-3 py-2 font-mono text-xs" dir="ltr">{{ $call->model_version ?? $call->model }}</td>
                        <td class="whitespace-nowrap px-3 py-2 tabular-nums">
                            <span dir="ltr">{{ number_format($call->input_tokens) }} / {{ number_format($call->output_tokens + $call->thinking_tokens) }}</span>
                            @if ($call->thinking_tokens)<span class="block text-xs text-gray-500">{{ __('admin.ai_costs.thinking', ['count' => number_format($call->thinking_tokens)]) }}</span>@endif
                            @if ($call->tokens_estimated)<span class="block text-xs text-gray-500">{{ __('admin.ai_costs.estimated') }}</span>@endif
                            @if ($call->searches)<span class="block text-xs text-gray-500">{{ __('admin.ai_costs.searches', ['count' => $call->searches]) }}</span>@endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-2 tabular-nums">{{ $call->cost_usd === null ? __('admin.ai_costs.no_price') : $usd($call->cost_usd) }}</td>
                        <td class="whitespace-nowrap px-3 py-2 tabular-nums">{{ __('admin.ai_costs.seconds', ['seconds' => number_format($call->duration_ms / 1000, 1)]) }}</td>
                        <td class="px-3 py-2">
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-brand-100 text-brand-900' => $call->status === 'ok', 'bg-red-100 text-red-800' => $call->status !== 'ok'])>{{ __('admin.ai_costs.statuses.'.$call->status) }}</span>
                            @if ($call->error)<span class="mt-1 block font-mono text-xs text-gray-500" dir="ltr">{{ $call->error }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-4 text-gray-500">{{ __('admin.ai_costs.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-4">{{ $calls->links() }}</div>

    {{-- The prices costs are worked out with. --}}
    <form method="POST" action="{{ route('admin.ai-costs.prices') }}" class="mt-8 rounded-xl border border-gray-200 bg-white p-4" data-test="ai-prices">
        @csrf
        @method('PUT')
        <h2 class="text-sm font-semibold">{{ __('admin.ai_costs.prices.title') }}</h2>
        <p class="mt-1 max-w-3xl text-xs text-gray-600">{{ __('admin.ai_costs.prices.intro') }}
            <a href="https://ai.google.dev/gemini-api/docs/pricing" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-700 underline" data-test="ai-pricing-link">{{ __('admin.ai_costs.prices.source_link') }}</a></p>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-xs text-gray-500">
                    <tr>
                        @foreach (['model', 'input', 'output', 'search'] as $column)
                            <th scope="col" class="px-2 py-1 text-start">{{ __('admin.ai_costs.prices.'.$column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ([...collect($prices)->map(fn ($price, $name) => ['model' => $name] + $price)->values()->all(), ['model' => '', 'input' => '', 'output' => '', 'search' => ''], ['model' => '', 'input' => '', 'output' => '', 'search' => '']] as $index => $row)
                        <tr>
                            <td class="px-2 py-1"><input name="prices[{{ $index }}][model]" value="{{ $row['model'] }}" @if ($row['model'] === '') placeholder="{{ __('admin.ai_costs.prices.add') }}" @endif aria-label="{{ __('admin.ai_costs.prices.model') }}" dir="ltr" class="w-56 rounded-md border-gray-300 font-mono text-xs"></td>
                            @foreach (['input', 'output', 'search'] as $field)
                                <td class="px-2 py-1"><input name="prices[{{ $index }}][{{ $field }}]" value="{{ $row[$field] }}" type="number" step="0.0001" min="0" aria-label="{{ __('admin.ai_costs.prices.'.$field) }}" dir="ltr" class="w-28 rounded-md border-gray-300 text-sm"></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-primary-button class="mt-3">{{ __('admin.ai_costs.prices.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
