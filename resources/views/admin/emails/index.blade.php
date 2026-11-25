<x-layouts.admin :title="__('admin.emails.title')">
    <p class="text-sm text-gray-600">{{ __('admin.emails.intro') }}</p>

    @unless ($webhookConfigured)
        <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800" data-test="webhook-missing">{{ __('admin.emails.webhook_missing', ['url' => route('webhooks.resend')]) }}</p>
    @endunless

    <dl class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('admin.emails.last_30_days') }}">
        @foreach (\App\Models\EmailLog::STATUSES as $status)
            @continue(! isset($counts[$status]))
            <div class="rounded-md border border-gray-200 bg-white px-3 py-1.5">
                <dt class="inline text-gray-600">{{ __("admin.emails.statuses.{$status}") }}</dt>
                <dd class="inline font-semibold">{{ number_format($counts[$status]) }}</dd>
            </div>
        @endforeach
    </dl>

    <form method="GET" action="{{ route('admin.emails.index') }}" class="mt-4 flex flex-wrap items-end gap-3">
        <div>
            <x-input-label for="q" :value="__('admin.emails.search')" />
            <x-text-input id="q" name="q" type="search" :value="$filters['q'] ?? ''" dir="ltr" class="mt-1 block w-64" />
        </div>
        <div>
            <x-input-label for="status" :value="__('admin.emails.status')" />
            <select id="status" name="status" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                <option value="">{{ __('admin.emails.any') }}</option>
                <option value="problems" @selected(($filters['status'] ?? '') === 'problems')>{{ __('admin.emails.problems') }}</option>
                @foreach (\App\Models\EmailLog::STATUSES as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __("admin.emails.statuses.{$status}") }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="kind" :value="__('admin.emails.kind')" />
            <select id="kind" name="kind" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500" dir="ltr">
                <option value="">{{ __('admin.emails.any') }}</option>
                @foreach ($kinds as $kind)
                    <option value="{{ $kind }}" @selected(($filters['kind'] ?? '') === $kind)>{{ $kind }}</option>
                @endforeach
            </select>
        </div>
        <x-primary-button>{{ __('admin.audit.apply') }}</x-primary-button>
    </form>

    @if ($logs->isEmpty())
        <p class="mt-6 text-sm text-gray-500">{{ __('admin.emails.empty') }}</p>
    @else
        <div class="mt-6 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 align-top text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.emails.sent_at') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.emails.to') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.emails.subject') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.emails.kind') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.emails.status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($logs as $log)
                        <tr data-test="email-row">
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">
                                <a href="{{ route('admin.emails.show', $log) }}" class="text-brand-700 underline">
                                    <time datetime="{{ $log->sent_at->toIso8601String() }}">{{ $log->sent_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') }}</time>
                                </a>
                            </td>
                            <td class="max-w-[16rem] break-all px-3 py-2" dir="ltr">{{ $log->to }}</td>
                            <td class="max-w-md break-words px-3 py-2">{{ $log->subject }}</td>
                            <td class="max-w-[12rem] break-all px-3 py-2 font-mono text-xs text-gray-600" dir="ltr">{{ $log->kind ?? '—' }}</td>
                            <td class="whitespace-nowrap px-3 py-2"><x-admin.email-status :status="$log->status" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-layouts.admin>
