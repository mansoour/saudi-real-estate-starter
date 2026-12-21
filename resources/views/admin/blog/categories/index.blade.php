<x-layouts.admin :title="__('admin.blog.sections.title')">
    @include('admin.blog._tabs')

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.blog.sections.intro') }}</p>
        <a href="{{ route('admin.blog.categories.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.blog.sections.new') }}</a>
    </div>

    @if (session('status') && Lang::has('admin.blog.status.'.session('status')))
        <p role="status" @class(['mt-4 rounded-md px-3 py-2 text-sm', 'bg-amber-50 text-amber-900' => session('status') === 'category-in-use', 'bg-green-50 text-green-800' => session('status') !== 'category-in-use'])>{{ __('admin.blog.status.'.session('status')) }}</p>
    @endif

    <ul class="mt-6 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white">
        @foreach ($categories as $category)
            <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3" data-test="category-row">
                <div class="min-w-0 flex-1">
                    <p class="font-medium text-gray-900"><span class="me-2 text-xs tabular-nums text-gray-400">{{ $category->sort_order }}</span>{{ $category->localized('name') }}</p>
                    <p class="mt-0.5 text-xs text-gray-500" dir="ltr">/blog/category/{{ $category->slug }} · {{ trans_choice('admin.blog.sections.posts', $category->posts_count, ['count' => $category->posts_count]) }}</p>
                    @if ($category->localized('description'))
                        <p class="mt-1 line-clamp-2 text-sm text-gray-600">{{ $category->localized('description') }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $category->is_visible, 'bg-gray-100 text-gray-600' => ! $category->is_visible])>{{ $category->is_visible ? __('admin.blog.sections.shown') : __('admin.blog.sections.hidden') }}</span>
                    <a href="{{ route('admin.blog.categories.edit', $category) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.common.edit') }}</a>
                    @if ($category->posts_count === 0)
                        <form method="POST" action="{{ route('admin.blog.categories.destroy', $category) }}" onsubmit="return confirm(@js(__('admin.blog.sections.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-md px-2 py-1 text-red-700 ring-1 ring-gray-200 hover:bg-red-50">{{ __('admin.common.delete') }}</button>
                        </form>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</x-layouts.admin>
