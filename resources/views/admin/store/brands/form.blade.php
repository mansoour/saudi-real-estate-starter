<x-layouts.admin :title="$brand->exists ? $brand->localized('name') : __('store.admin.brands.create')">
    <x-admin.section-tabs section="catalog" />
    <a href="{{ route('admin.store.brands.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>
    <form method="POST" action="{{ $brand->exists ? route('admin.store.brands.update', $brand) : route('admin.store.brands.store') }}" enctype="multipart/form-data" class="mt-4 max-w-2xl space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="brand-form">
        @csrf
        @if ($brand->exists) @method('PUT') @endif
        <x-admin.localized-field name="name" :label="__('store.admin.brands.name')" :value="$brand->name ?? []" required />
        <div><x-input-label for="slug" :value="__('store.admin.products.fields.slug')" /><x-text-input id="slug" name="slug" :value="old('slug', $brand->slug)" maxlength="120" dir="ltr" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('slug')" class="mt-1" /></div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><x-input-label for="sort_order" :value="__('store.admin.products.fields.sort_order')" /><x-text-input id="sort_order" name="sort_order" type="number" min="0" :value="old('sort_order', $brand->sort_order ?? 0)" class="mt-1 block w-full" /></div>
            <div><x-input-label for="logo" :value="__('store.admin.brands.logo')" /><input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp" class="mt-1 block text-sm"></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $brand->is_active)) class="rounded border-gray-300"> {{ __('store.admin.common.shown') }}</label>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
    @if ($brand->exists)
        <form method="POST" action="{{ route('admin.store.brands.destroy', $brand) }}" class="mt-4" onsubmit="return confirm(@js(__('store.admin.brands.delete_confirm')))">@csrf @method('DELETE')<button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('store.admin.common.delete') }}</button></form>
    @endif
</x-layouts.admin>
