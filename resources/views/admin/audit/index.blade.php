<x-layouts.admin :title="__('admin.audit.title')">
    {{-- Each action in words (in the page's language), with its code as recorded under it. --}}
    @php
        $label = fn (string $action) => Lang::has('admin.audit.actions.'.$action) ? __('admin.audit.actions.'.$action) : null;
        $kindLabel = fn (string $kind) => Lang::has('admin.audit.kinds.'.$kind) ? __('admin.audit.kinds.'.$kind) : $kind;
    @endphp
    <p class="text-sm text-gray-600">{{ __('admin.audit.intro') }}</p>
    <x-admin.stats class="mt-4" data-test="audit-counts" :items="[
        ['label' => __('admin.audit.counts.today'), 'value' => $counts['today'], 'icon' => 'calendar-check', 'tone' => 'brand'],
        ['label' => __('admin.audit.counts.week'), 'value' => $counts['week'], 'icon' => 'scroll-text', 'tone' => 'accent'],
        ['label' => __('admin.audit.counts.failures'), 'value' => $counts['failures'], 'icon' => 'circle-x', 'tone' => 'rose'],
        ['label' => __('admin.audit.counts.staff'), 'value' => $counts['staff'], 'icon' => 'user-cog', 'tone' => 'brand'],
    ]" />

    <form method="GET" action="{{ route('admin.audit.index') }}" class="mt-4 flex flex-wrap items-end gap-3">
        <div>
            <x-input-label for="action" :value="__('admin.audit.filter_action')" />
            {{-- Each kind of task (the part before the dot) can be chosen whole, or one exact task within it. --}}
            <select id="action" name="action" class="mt-1 block w-72 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500" data-test="audit-action">
                <option value="">{{ __('admin.audit.any_action') }}</option>
                @foreach ($actions as $kind => $kindActions)
                    <optgroup label="{{ $kindLabel($kind) }} ({{ $kind }})">
                        <option value="{{ $kind }}." @selected(($filters['action'] ?? '') === $kind.'.')>{{ __('admin.audit.all_of', ['kind' => $kindLabel($kind)]) }}</option>
                        @foreach ($kindActions as $action)
                            <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $label($action) ? $label($action).' · '.$action : $action }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="actor" :value="__('admin.audit.filter_actor')" />
            <x-text-input id="actor" name="actor" type="search" :value="$filters['actor'] ?? ''" dir="ltr" class="mt-1 block w-56" />
        </div>
        <div>
            <x-input-label for="result" :value="__('admin.audit.result')" />
            <select id="result" name="result" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                <option value="">{{ __('admin.audit.any') }}</option>
                @foreach (['success', 'failure'] as $result)
                    <option value="{{ $result }}" @selected(($filters['result'] ?? '') === $result)>{{ __("admin.audit.results.{$result}") }}</option>
                @endforeach
            </select>
        </div>
        <x-primary-button>{{ __('admin.audit.apply') }}</x-primary-button>
    </form>

    @if ($logs->isEmpty())
        <p class="mt-6 text-sm text-gray-500">{{ __('admin.audit.empty') }}</p>
    @else
        <div class="mt-6 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 align-top text-sm">
                <thead class="bg-gray-50 text-start text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.audit.when') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.audit.actor') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.audit.action') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.audit.target') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.audit.result') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.audit.details') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($logs as $log)
                        <tr data-test="audit-row">
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">
                                <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') }}</time>
                            </td>
                            <td class="px-3 py-2">
                                @if ($log->actor)
                                    <span class="block">{{ $log->actor->name }}</span>
                                    <span class="block text-xs text-gray-500" dir="ltr">{{ $log->actor->email }}</span>
                                @else
                                    <span class="text-gray-500">{{ __('admin.audit.system') }}</span>
                                @endif
                            </td>
                            <td class="max-w-[16rem] px-3 py-2">
                                @if ($label($log->action))<span class="block font-medium text-gray-900">{{ $label($log->action) }}</span>@endif
                                <span class="block break-all font-mono text-xs text-gray-500" dir="ltr">{{ $log->action }}</span>
                            </td>
                            <td class="max-w-[12rem] break-all px-3 py-2 text-xs text-gray-600" dir="ltr">{{ $log->target_type ? class_basename($log->target_type).' #'.$log->target_id : '—' }}</td>
                            <td class="px-3 py-2">{{ __("admin.audit.results.{$log->result}") }}</td>
                            <td class="min-w-[16rem] max-w-xl whitespace-pre-wrap break-all px-3 py-2 font-mono text-xs text-gray-600" dir="ltr" data-test="audit-metadata">{{ $log->metadata ? json_encode($log->metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-layouts.admin>
