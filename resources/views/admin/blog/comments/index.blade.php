<x-layouts.admin :title="__('admin.blog.comments.title')">
    @include('admin.blog._tabs')

    <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.blog.comments.intro') }} <a href="{{ route('admin.settings.edit') }}#settings-blog" class="text-brand-700 underline">{{ __('admin.blog.comments.settings_link') }}</a></p>

    @if (session('status') && Lang::has('admin.blog.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.blog.status.'.session('status'), ['count' => session('count', 0)]) }}</p>
    @endif

    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('admin.blog.comments.filter') }}">
        @foreach (\App\Models\BlogComment::STATUSES as $option)
            <a href="{{ route('admin.blog.comments.index', ['status' => $option]) }}" @class(['rounded-full px-3 py-1 font-medium ring-1', 'bg-primary text-on-primary ring-gray-900' => $status === $option, 'text-gray-700 ring-gray-200 hover:bg-gray-50' => $status !== $option]) @if ($status === $option) aria-current="page" @endif>
                {{ __("admin.blog.comments.statuses.{$option}") }} ({{ $counts[$option] ?? 0 }})
            </a>
        @endforeach
    </nav>

    @if ($comments->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.blog.comments.empty') }}</p>
    @else
        <form method="POST" action="{{ route('admin.blog.comments.bulk') }}" class="mt-6" x-data="{ selected: [], all: @js($comments->pluck('id')->all()) }"
              @submit="if ($event.submitter?.value === 'delete' && ! confirm(@js(__('admin.blog.comments.delete_confirm')))) { $event.preventDefault(); }">
            @csrf
            <div class="flex flex-wrap items-center gap-3 rounded-t-lg border border-b-0 border-gray-200 bg-gray-50 px-4 py-2 text-sm">
                <label class="flex items-center gap-2 font-medium text-gray-700">
                    <input type="checkbox" class="rounded border-gray-300" :checked="selected.length === all.length" @change="selected = $event.target.checked ? [...all] : []">
                    {{ __('admin.blog.bulk.select_all') }}
                </label>
                <div class="ms-auto flex flex-wrap gap-2" x-show="selected.length" x-cloak>
                    @if ($status !== 'approved')
                        <button type="submit" name="action" value="approved" class="rounded-md bg-green-600 px-3 py-1.5 font-medium text-white hover:bg-green-700">{{ __('admin.blog.comments.approve') }}</button>
                    @endif
                    @if ($status !== 'hidden')
                        <button type="submit" name="action" value="hidden" class="rounded-md bg-white px-3 py-1.5 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('admin.blog.comments.hide') }}</button>
                    @endif
                    <button type="submit" name="action" value="delete" class="rounded-md bg-white px-3 py-1.5 font-medium text-red-700 ring-1 ring-gray-300 hover:bg-red-50">{{ __('admin.blog.bulk.delete') }}</button>
                </div>
            </div>
            <ul class="divide-y divide-gray-100 overflow-hidden rounded-b-lg border border-gray-200 bg-white">
                @foreach ($comments as $comment)
                    <li class="flex gap-3 px-4 py-3" data-test="comment-row">
                        <input type="checkbox" name="ids[]" value="{{ $comment->id }}" x-model.number="selected" class="mt-1 rounded border-gray-300" aria-label="{{ __('admin.blog.comments.select') }}">
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="text-xs text-gray-500">
                                <span class="font-medium text-gray-900">{{ $comment->authorName() }}</span>
                                · {{ $comment->user ? __('admin.blog.comments.member') : ($comment->author_email ?? __('admin.blog.comments.visitor')) }}
                                · {{ $comment->created_at->timezone(config('saas.business_timezone'))->format('Y-m-d H:i') }}
                                @if ($comment->post)
                                    · <a href="{{ $comment->post->url() }}#comments" target="_blank" rel="noopener" class="text-brand-700 underline" dir="auto">{{ $comment->post->title }}</a>
                                @endif
                            </p>
                            <p class="mt-1 whitespace-pre-line text-gray-800" dir="auto">{{ $comment->body }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </form>
        <div class="mt-4">{{ $comments->links() }}</div>
    @endif
</x-layouts.admin>
