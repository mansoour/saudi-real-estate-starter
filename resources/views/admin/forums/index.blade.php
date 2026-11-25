<x-layouts.admin :title="__('admin.forums.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.forums.intro') }}</p>
        <div class="flex gap-2">
            <a href="{{ route('community.index') }}" class="inline-flex items-center gap-1 rounded-md px-3 py-2 text-sm text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">@svg('lucide-external-link', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.forums.view_site') }}</a>
            <a href="{{ route('admin.forums.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.forums.new_main') }}</a>
        </div>
    </div>

    @if (session('status') && Lang::has('admin.forums.status.'.session('status')))
        <p role="status" @class(['mt-4 rounded-md px-3 py-2 text-sm', 'bg-amber-50 text-amber-800' => session('status') === 'not-empty', 'bg-green-50 text-green-800' => session('status') !== 'not-empty'])>{{ __('admin.forums.status.'.session('status')) }}</p>
    @endif

    <div class="mt-6 space-y-4">
        @foreach ($categories as $main)
            <section class="rounded-lg border border-gray-200 bg-white" data-test="admin-category-{{ $main->slug }}">
                @foreach ([$main, ...$main->children] as $category)
                    <div @class(['flex flex-wrap items-center gap-3 px-4 py-3', 'border-t border-gray-100 ps-10' => $category->parent_id, 'bg-gray-50' => ! $category->parent_id])>
                        <x-community.category-icon :category="$category" size="h-9 w-9" />
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900">{{ $category->localized('title') }} <span class="font-mono text-xs text-gray-500" dir="ltr">/{{ $category->slug }}</span></p>
                            <p class="text-xs text-gray-500">
                                {{ __('admin.forums.view_access.'.$category->view_access) }}{{ $category->view_access === 'roles' ? ': '.implode(', ', $category->view_roles ?? []) : '' }}
                                · {{ __('admin.forums.post_access.'.$category->post_access) }}{{ $category->post_access === 'roles' ? ': '.implode(', ', $category->post_roles ?? []) : '' }}
                                @if ($category->is_locked) · {{ __('admin.forums.locked') }} @endif
                                · {{ trans_choice('community.count.threads', $category->threads_count, ['count' => $category->threads_count]) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-3 text-sm">
                            @unless ($category->parent_id)
                                <a href="{{ route('admin.forums.create', ['parent' => $category->id]) }}" class="text-brand-700 hover:underline">{{ __('admin.forums.add_sub') }}</a>
                            @endunless
                            <a href="{{ route('admin.forums.edit', $category) }}" class="text-brand-700 hover:underline">{{ __('admin.forums.edit') }}</a>
                            <form method="POST" action="{{ route('admin.forums.destroy', $category) }}" onsubmit="return confirm(@js(__('admin.forums.delete_confirm')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-700 hover:underline">{{ __('admin.forums.delete') }}</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </section>
        @endforeach
    </div>
</x-layouts.admin>
