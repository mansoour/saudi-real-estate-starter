<x-layouts.admin :title="__('store.admin.nav.categories')">
    <x-admin.section-tabs section="catalog" />
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('store.admin.categories.intro') }}</p>
        <a href="{{ route('admin.store.categories.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900">@svg('lucide-plus', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('store.admin.categories.create') }}</a>
    </div>
    @if (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.common.'.session('status')) }}</p>@endif

    @if ($categories->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('store.admin.categories.empty') }}</p>
    @else
        <ul class="mt-6 divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white text-sm" data-test="categories-list">
            @foreach ($categories as $category)
                @foreach ([$category, ...$category->children] as $item)
                    <li @class(['flex items-center justify-between gap-3 p-4', 'ps-10' => $item->parent_id])>
                        <span class="flex items-center gap-3">
                            @if ($item->image_path)<img src="{{ route('media.store-category', $item) }}?w=480" alt="" class="h-10 w-10 rounded-lg object-cover">@endif
                            <span><a href="{{ route('admin.store.categories.edit', $item) }}" class="font-medium text-brand-700 underline">{{ $item->localized('name') }}</a>
                            <span class="block text-xs text-gray-500">{{ trans_choice('store.admin.categories.products', $item->products_count, ['count' => $item->products_count]) }} · <span dir="ltr">/shop/category/{{ $item->slug }}</span></span></span>
                        </span>
                        @unless ($item->is_active)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ __('store.admin.common.hidden') }}</span>@endunless
                    </li>
                @endforeach
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
