<x-layouts.admin :title="__('store.admin.nav.brands')">
    <x-admin.section-tabs section="catalog" />
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('store.admin.brands.intro') }}</p>
        <a href="{{ route('admin.store.brands.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900">@svg('lucide-plus', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('store.admin.brands.create') }}</a>
    </div>
    @if (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.common.'.session('status')) }}</p>@endif
    @if ($brands->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('store.admin.brands.empty') }}</p>
    @else
        <ul class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($brands as $brand)
                <li class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 text-sm">
                    @if ($brand->logo_path)<img src="{{ route('media.store-brand', $brand) }}" alt="" class="h-10 w-10 rounded-lg object-contain">@endif
                    <span class="flex-1"><a href="{{ route('admin.store.brands.edit', $brand) }}" class="font-medium text-brand-700 underline">{{ $brand->localized('name') }}</a><span class="block text-xs text-gray-500">{{ trans_choice('store.admin.categories.products', $brand->products_count, ['count' => $brand->products_count]) }}</span></span>
                    @unless ($brand->is_active)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ __('store.admin.common.hidden') }}</span>@endunless
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
