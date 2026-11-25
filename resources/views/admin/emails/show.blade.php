<x-layouts.admin :title="__('admin.emails.detail_title')">
    <p><a href="{{ route('admin.emails.index') }}" class="text-sm text-brand-700 underline">{{ __('admin.emails.back') }}</a></p>

    <dl class="mt-4 grid gap-x-6 gap-y-3 rounded-lg border border-gray-200 bg-white p-4 text-sm sm:grid-cols-[12rem_1fr]">
        <dt class="text-gray-500">{{ __('admin.emails.status') }}</dt>
        <dd><x-admin.email-status :status="$log->status" /></dd>
        <dt class="text-gray-500">{{ __('admin.emails.to') }}</dt>
        <dd class="break-all" dir="ltr">{{ $log->to }}</dd>
        @if ($log->user)
            <dt class="text-gray-500">{{ __('admin.emails.member') }}</dt>
            <dd><a href="{{ route('admin.members.show', $log->user) }}" class="text-brand-700 underline">{{ $log->user->name }}</a></dd>
        @endif
        <dt class="text-gray-500">{{ __('admin.emails.subject') }}</dt>
        <dd class="break-words">{{ $log->subject ?? '—' }}</dd>
        <dt class="text-gray-500">{{ __('admin.emails.kind') }}</dt>
        <dd class="font-mono text-xs" dir="ltr">{{ $log->kind ?? '—' }}</dd>
        <dt class="text-gray-500">{{ __('admin.emails.mailer') }}</dt>
        <dd class="font-mono text-xs" dir="ltr">{{ $log->mailer }}</dd>
        <dt class="text-gray-500">{{ __('admin.emails.provider_id') }}</dt>
        <dd class="break-all font-mono text-xs" dir="ltr">{{ $log->provider_id ?? '—' }}</dd>
        <dt class="text-gray-500">{{ __('admin.emails.sent_at') }}</dt>
        <dd><time datetime="{{ $log->sent_at->toIso8601String() }}">{{ $log->sent_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i:s') }}</time></dd>
        @if ($log->error)
            <dt class="text-gray-500">{{ __('admin.emails.error') }}</dt>
            <dd class="whitespace-pre-wrap break-words text-red-700" dir="ltr">{{ $log->error }}</dd>
        @endif
    </dl>

    <h2 class="mt-6 font-semibold text-gray-900">{{ __('admin.emails.events') }}</h2>
    @if (empty($log->events))
        <p class="mt-2 text-sm text-gray-500">{{ __('admin.emails.no_events') }}</p>
    @else
        <ol class="mt-2 space-y-2 border-s-2 border-gray-200 ps-4 text-sm">
            @foreach ($log->events as $event)
                <li data-test="email-event">
                    <x-admin.email-status :status="$event['status']" />
                    <time class="ms-2 text-gray-600" datetime="{{ $event['at'] }}">{{ \Illuminate\Support\Carbon::parse($event['at'])->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i:s') }}</time>
                    @isset($event['reason'])<p class="mt-1 break-words text-red-700" dir="ltr">{{ $event['reason'] }}</p>@endisset
                    @isset($event['link'])<p class="mt-1 break-all text-xs text-gray-600" dir="ltr">{{ $event['link'] }}</p>@endisset
                </li>
            @endforeach
        </ol>
    @endif
</x-layouts.admin>
