<x-layouts.admin :title="__('admin.forums.reports.title')">
    <p class="text-sm text-gray-600">{{ __('admin.forums.reports.intro') }}</p>

    <nav class="mt-4 flex gap-2 text-sm" aria-label="{{ __('admin.forums.reports.title') }}">
        <a href="{{ route('admin.forums.reports') }}" @class(['rounded-full px-3 py-1', 'bg-brand-600 text-on-primary' => ! $resolved, 'text-gray-600 hover:bg-gray-100' => $resolved])>{{ __('admin.forums.reports.open') }}</a>
        <a href="{{ route('admin.forums.reports', ['show' => 'resolved']) }}" @class(['rounded-full px-3 py-1', 'bg-brand-600 text-on-primary' => $resolved, 'text-gray-600 hover:bg-gray-100' => ! $resolved])>{{ __('admin.forums.reports.resolved') }}</a>
    </nav>

    @if (session('status') === 'resolved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.forums.reports.done') }}</p>
    @endif

    @if ($reports->isEmpty())
        <p class="mt-6 text-sm text-gray-500">{{ __('admin.forums.reports.empty') }}</p>
    @else
        <ul class="mt-6 space-y-4">
            @foreach ($reports as $report)
                <li class="rounded-lg border border-gray-200 bg-white p-4" data-test="report">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span>
                            <span class="font-medium text-gray-900">{{ __('community.report.reasons.'.$report->reason) }}</span>
                            <span class="text-gray-500">· {{ $report->reporter?->publicName() }} · {{ $report->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') }}</span>
                        </span>
                        @if ($report->resolved_at)
                            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('admin.forums.reports.resolutions.'.$report->resolution) }}</span>
                        @endif
                    </div>
                    @if ($report->note)
                        <p class="mt-1 text-sm text-gray-600">{{ $report->note }}</p>
                    @endif

                    @if ($report->comment)
                        <blockquote class="mt-3 rounded-md border-s-4 border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700">
                            <p class="text-xs text-gray-500">{{ __('admin.forums.reports.profile_comment', ['author' => $report->comment->author?->publicName(), 'profile' => $report->comment->profile?->username]) }}</p>
                            <p class="mt-1 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($report->comment->body, 600) }}</p>
                        </blockquote>
                        <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                            @if (! $report->comment->trashed() && $report->comment->profile)
                                <a href="{{ route('community.members.show', $report->comment->profile->username) }}#comments" class="text-brand-700 underline" target="_blank" rel="noopener">{{ __('admin.forums.reports.view_post') }}</a>
                            @endif
                            @unless ($report->resolved_at)
                                @foreach (\App\Models\ForumReport::RESOLUTIONS as $resolution)
                                    <form method="POST" action="{{ route('admin.forums.reports.resolve', $report) }}">
                                        @csrf
                                        <input type="hidden" name="resolution" value="{{ $resolution }}">
                                        <button type="submit" @class(['rounded-md px-3 py-1 font-medium', 'bg-red-600 text-white hover:bg-red-700' => $resolution === 'removed', 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50' => $resolution !== 'removed'])>{{ __('admin.forums.reports.actions.'.$resolution) }}</button>
                                    </form>
                                @endforeach
                            @endunless
                        </div>
                    @endif

                    @if ($report->post)
                        <blockquote class="mt-3 rounded-md border-s-4 border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700">
                            <p class="text-xs text-gray-500">{{ $report->post->author?->publicName() }} · {{ $report->post->thread?->title }}</p>
                            <p class="mt-1 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($report->post->body, 600) }}</p>
                        </blockquote>
                        <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                            @if (! $report->post->trashed() && $report->post->thread)
                                <a href="{{ app(\App\Services\Community\ForumService::class)->postUrl($report->post) }}" class="text-brand-700 underline" target="_blank" rel="noopener">{{ __('admin.forums.reports.view_post') }}</a>
                            @endif
                            @unless ($report->resolved_at)
                                @foreach (\App\Models\ForumReport::RESOLUTIONS as $resolution)
                                    <form method="POST" action="{{ route('admin.forums.reports.resolve', $report) }}" @if ($resolution === 'removed') onsubmit="return confirm(@js(__('admin.forums.reports.remove_confirm')))" @endif>
                                        @csrf
                                        <input type="hidden" name="resolution" value="{{ $resolution }}">
                                        <button type="submit" @class(['rounded-md px-3 py-1 font-medium', 'bg-red-600 text-white hover:bg-red-700' => $resolution === 'removed', 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50' => $resolution !== 'removed'])>{{ __('admin.forums.reports.actions.'.$resolution) }}</button>
                                    </form>
                                @endforeach
                            @endunless
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $reports->links() }}</div>
    @endif
</x-layouts.admin>
